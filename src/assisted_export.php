<?php

declare(strict_types=1);

/**
 * Day 10·4 — One-click assisted distribution packages.
 *
 * Reshapes an article that the AI already wrote into copy-ready text tuned for
 * each manual platform (小红书 / 头条 / 百家号 / 知乎). This is pure formatting —
 * no extra AI calls, instant, free — so the owner just opens a tab and pastes.
 *
 * Each package is platform-idiomatic: 小红书 is punchy + emoji + tags, 头条 /
 * 百家号 read like news, 知乎 reads like an analytical answer.
 */

/**
 * Today's published articles (newest first) with their tags attached, shaped for
 * assisted_export_packages(). Powers the one-screen daily distribution view.
 */
function todays_distribution_articles(): array
{
    $pdo = function_exists('db') ? db() : null;
    if (!$pdo instanceof PDO) {
        return [];
    }
    try {
        $rows = $pdo->query("SELECT a.id, a.slug, a.title, a.dek, a.brief, a.why_it_matters, a.body,
                a.published_at, c.name AS category_name, c.slug AS category
            FROM articles a
            INNER JOIN categories c ON c.id = a.category_id
            WHERE a.status = 'published' AND DATE(a.published_at) = CURDATE()
            ORDER BY a.published_at DESC, a.id DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $exception) {
        return [];
    }
    foreach ($rows as &$r) {
        $r['tags'] = function_exists('article_tags')
            ? array_map(static fn ($t) => (string) $t['name'], article_tags((int) $r['id']))
            : [];
    }
    unset($r);
    return $rows;
}

/** A copy-ready daily 早报 roundup post from today's articles (platform-agnostic). */
function build_daily_digest_text(array $articles, string $platform = 'toutiao'): string
{
    if (!$articles) {
        return '';
    }
    $text = '【钱潮早报】' . date('n月j日') . ' · 今日 ' . count($articles) . " 条要闻\n\n";
    foreach ($articles as $i => $a) {
        $text .= ($i + 1) . '. ' . trim((string) ($a['title'] ?? '')) . "\n";
        $brief = trim((string) (($a['brief'] ?? '') ?: ($a['dek'] ?? '')));
        if ($brief !== '') {
            $text .= '   ' . assisted_clean_sentence($brief, 60) . "\n";
        }
    }
    if ($platform === 'xiaohongshu') { // no web addresses there: 社区规范 3.2.2
        return xhs_clean(str_replace('条要闻', '条', $text)) . "\n\n关注「钱潮 Money Tide」，写给在北美生活的华人。";
    }
    $url = function_exists('canonical_url') ? canonical_url('newsletter') : '/newsletter';
    $text .= "\n📬 完整早报：" . $url . '?utm_source=' . $platform . '&utm_medium=social&utm_campaign=daily';
    $text .= "\n关注「钱潮 Money Tide」，每天 5 分钟看懂全球市场。";
    return $text;
}

/**
 * Trim text to <= $max chars WITHOUT cutting mid-sentence. Prefer ending on the
 * last 。！？ within range; else the last comma (+…); else a hard cut (+…). Fixes
 * the ugly "…是否被市" fragments from blind mb_substr().
 */
function assisted_clean_sentence(string $s, int $max): string
{
    $s = trim(preg_replace('/\s+/u', ' ', $s));
    if ($s === '' || mb_strlen($s, 'UTF-8') <= $max) {
        return $s;
    }
    $cut = mb_substr($s, 0, $max, 'UTF-8');
    if (preg_match('/^(.*[。！？!?])[^。！？!?]*$/u', $cut, $m) && mb_strlen($m[1], 'UTF-8') >= (int) ($max * 0.5)) {
        return $m[1];
    }
    if (preg_match('/^(.*[，、,；;])[^，、,；;]*$/u', $cut, $m) && mb_strlen($m[1], 'UTF-8') >= (int) ($max * 0.5)) {
        return preg_replace('/[，、,；;\s]+$/u', '', $m[1]) . '…';
    }
    return rtrim($cut) . '…';
}

function assisted_export_article_url(array $a, string $platform): string
{
    $slug = (string) ($a['slug'] ?? '');
    $url = function_exists('canonical_url') ? canonical_url('article/' . $slug) : '/article/' . $slug;
    return $url . '?utm_source=' . $platform . '&utm_medium=social&utm_campaign=assisted';
}

/** Split an article body (HTML or text) into clean plain-text paragraphs. */
function assisted_export_paragraphs(string $body): array
{
    $stored = json_decode($body, true); // articles are stored as a JSON list of paragraphs
    if (is_array($stored)) {
        $body = implode("\n\n", array_map('strval', $stored));
    }
    $text = strip_tags(str_replace(['</p>', '<br>', '<br/>', '<br />'], "\n", $body));
    $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
    $parts = preg_split('/\n\s*\n|\n/u', trim($text)) ?: [];
    $out = [];
    foreach ($parts as $p) {
        $p = trim($p);
        if ($p !== '') {
            $out[] = $p;
        }
    }
    return $out;
}

function assisted_export_hashtags(array $tags, array $extra = [], int $max = 6): string
{
    $seen = [];
    $out = [];
    foreach (array_merge($tags, $extra) as $t) {
        $t = trim((string) $t);
        $t = preg_replace('/^[#＃]+/u', '', $t);
        if ($t === '' || isset($seen[mb_strtolower($t)])) {
            continue;
        }
        $seen[mb_strtolower($t)] = true;
        $out[] = '#' . $t;
        if (count($out) >= $max) {
            break;
        }
    }
    return implode(' ', $out);
}

/**
 * Map an article's tags/company names to 雪球 cashtags ($名称(代码)$). Only a
 * curated, verified set is emitted — a wrong ticker code breaks the cashtag, so
 * unknown names are left to fall through as ordinary hashtags.
 */
function assisted_xueqiu_cashtags(array $tags): array
{
    static $map = [
        'nvidia' => '$英伟达(NVDA)$', '英伟达' => '$英伟达(NVDA)$',
        'apple' => '$苹果(AAPL)$', '苹果' => '$苹果(AAPL)$', 'iphone' => '$苹果(AAPL)$',
        'amazon' => '$亚马逊(AMZN)$', '亚马逊' => '$亚马逊(AMZN)$', 'aws' => '$亚马逊(AMZN)$',
        'tesla' => '$特斯拉(TSLA)$', '特斯拉' => '$特斯拉(TSLA)$',
        'intel' => '$英特尔(INTC)$', '英特尔' => '$英特尔(INTC)$',
        'microsoft' => '$微软(MSFT)$', '微软' => '$微软(MSFT)$',
        'google' => '$谷歌(GOOG)$', '谷歌' => '$谷歌(GOOG)$', 'alphabet' => '$谷歌(GOOG)$',
        'meta' => '$Meta(META)$', 'facebook' => '$Meta(META)$',
        'amd' => '$AMD(AMD)$',
        'arm' => '$Arm(ARM)$',
        'netflix' => '$奈飞(NFLX)$', '奈飞' => '$奈飞(NFLX)$',
        'tsmc' => '$台积电(TSM)$', '台积电' => '$台积电(TSM)$',
        'alibaba' => '$阿里巴巴(BABA)$', '阿里巴巴' => '$阿里巴巴(BABA)$', '阿里' => '$阿里巴巴(BABA)$',
        'tencent' => '$腾讯控股(00700)$', '腾讯' => '$腾讯控股(00700)$',
        '台积电(tsm)' => '$台积电(TSM)$',
    ];
    $out = [];
    foreach ($tags as $t) {
        $k = mb_strtolower(trim((string) $t), 'UTF-8');
        if ($k !== '' && isset($map[$k]) && !in_array($map[$k], $out, true)) {
            $out[] = $map[$k];
        }
    }
    return $out;
}

/**
 * Build the platform packages for an article.
 * $article: title, dek, brief, why_it_matters, body, tags (array of names).
 * Returns key => [label, icon, tips, and either 'text' or 'blocks'=>[[label,text]]].
 */
function assisted_export_packages(array $article): array
{
    $title = trim((string) ($article['title'] ?? ''));
    $dek = trim((string) ($article['dek'] ?? ''));
    $brief = trim((string) ($article['brief'] ?? ''));
    $why = trim((string) ($article['why_it_matters'] ?? ''));
    $paras = assisted_export_paragraphs((string) ($article['body'] ?? ''));
    $tags = array_values(array_filter(array_map('strval', (array) ($article['tags'] ?? []))));

    $lead = $brief !== '' ? $brief : ($dek !== '' ? $dek : ($paras[0] ?? ''));
    $first2 = implode("\n\n", array_slice($paras, 0, 2));
    $first3 = implode("\n\n", array_slice($paras, 0, 3));
    // Short bullet points from the opening paragraphs (sentence-level).
    $bullets = [];
    foreach (array_slice($paras, 0, 4) as $p) {
        $s = preg_split('/(?<=[。！？!?])/u', $p) ?: [];
        $s = array_values(array_filter(array_map('trim', $s)));
        if (!empty($s[0])) {
            $bullets[] = mb_substr($s[0], 0, 50, 'UTF-8');
        }
        if (count($bullets) >= 3) {
            break;
        }
    }

    // ---- X / Twitter：one clean, COMPLETE hook (never cut mid-sentence) + tags + link.
    //      CJK counts double on X, so one tight, whole sentence reads best. ----
    $xLead = $dek !== '' ? $dek : ($brief !== '' ? $brief : $title);
    $xText = assisted_clean_sentence($xLead, 110);
    // Add a second complete sentence from brief only if it's distinct and there's room.
    if ($brief !== '' && $brief !== $dek && mb_strlen($xText, 'UTF-8') < 70) {
        $xText .= "\n" . assisted_clean_sentence($brief, 60);
    }
    $xTags = '';
    $xn = 0;
    foreach ($tags as $t) {
        $t = trim((string) $t);
        if ($t !== '' && preg_match('/^[A-Za-z0-9]{2,20}$/', $t)) {
            $xTags .= ' #' . $t;
            if (++$xn >= 3) {
                break;
            }
        }
    }
    if ($xTags !== '') {
        $xText .= "\n" . trim($xTags);
    }
    $xText .= "\n" . assisted_export_article_url($article, 'x');

    // ---- Reddit：self-promo-safe. Self-post has NO link; link goes in the first
    //      comment (the 9:1 rule). Tuned for r/China_irl & Chinese subs. ----
    $rdPost = '[标题建议] ' . ($dek !== '' ? $dek : $title) . "\n\n";
    if ($lead !== '') {
        $rdPost .= $lead . "\n\n";
    }
    if ($bullets) {
        $rdPost .= "要点 / Key points:\n";
        foreach ($bullets as $b) {
            $rdPost .= '- ' . $b . "\n";
        }
        $rdPost .= "\n";
    }
    if ($why !== '') {
        $rdPost .= '为什么重要：' . $why . "\n\n";
    }
    $rdPost .= '大家怎么看？欢迎讨论。';
    $rdComment = '来源 / 全文：' . assisted_export_article_url($article, 'reddit') . "\n"
        . '（整理自「钱潮 Money Tide」，每天 5 分钟看懂全球市场）';
    $rdBlocks = [
        ['label' => '📝 正文（自帖 · 不要放链接）', 'text' => trim($rdPost)],
        ['label' => '💬 首条评论（发完帖再贴链接）', 'text' => trim($rdComment)],
    ];

    // ---- 小红书：emoji, hooky, bullets, tags ----
    //      No web address: 小红书社区规范 3.2.2 counts it as 导流.
    $xhsTitle = xhs_title($title);
    $xhs = $xhsTitle . "\n\n";
    if ($lead !== '') {
        $xhs .= $lead . "\n\n";
    }
    if ($bullets) {
        $xhs .= "✅ 划重点：\n";
        foreach ($bullets as $b) {
            $xhs .= '· ' . $b . "\n";
        }
        $xhs .= "\n";
    }
    if ($why !== '') {
        $xhs .= '💡 为什么重要：' . assisted_clean_sentence($why, 80) . "\n\n";
    }
    $xhs = xhs_clean($xhs) . "\n\n" . assisted_export_hashtags(xhs_tags($tags), ['财经新闻', '钱潮']);

    // ---- 头条：news lead + body excerpt ----
    $toutiao = $title . "\n\n";
    if ($lead !== '') {
        $toutiao .= $lead . "\n\n";
    }
    $toutiao .= $first3 . "\n\n";
    $toutiao .= '（全文：' . assisted_export_article_url($article, 'toutiao') . '）';

    // ---- 百家号：formal news + source ----
    $baijia = $title . "\n\n";
    $baijia .= ($first3 !== '' ? $first3 : $lead) . "\n\n";
    $baijia .= '来源：钱潮 Money Tide　' . assisted_export_article_url($article, 'baijiahao');

    // ---- 知乎：analytical answer ----
    $zhihu = $title . "\n\n";
    if ($why !== '') {
        $zhihu .= '先说结论：' . $why . "\n\n";
    } elseif ($lead !== '') {
        $zhihu .= $lead . "\n\n";
    }
    $zhihu .= ($first2 !== '' ? $first2 : $lead) . "\n\n";
    $zhihu .= '展开分析与数据见全文（来自钱潮 Money Tide）：' . assisted_export_article_url($article, 'zhihu');

    // ---- 雪球：长文（早报体）+ 动态（短帖），自动插入 $现金标签$ ----
    $cashtags = assisted_xueqiu_cashtags($tags);
    $cashStr = $cashtags ? implode(' ', $cashtags) . ' ' : '';
    $xqUrl = assisted_export_article_url($article, 'xueqiu');

    $xqLong = '【钱潮早报】' . $title . "\n\n";
    $xqLong .= '📌 一句话总览' . "\n" . ($lead !== '' ? $lead : ($dek !== '' ? $dek : $title)) . "\n\n";
    if ($bullets) {
        $xqLong .= '📈 要点' . "\n";
        foreach ($bullets as $b) {
            $xqLong .= '· ' . $b . "\n";
        }
        $xqLong .= "\n";
    }
    if ($why !== '') {
        $xqLong .= '🔍 为什么重要' . "\n" . $why . "\n\n";
    }
    $xqLong .= '💡 关注「钱潮 Money Tide」，每天 5 分钟看懂全球市场。' . "\n";
    $xqLong .= '全文 👉 ' . $xqUrl . "\n\n";
    $xqLong .= $cashStr . assisted_export_hashtags($tags, ['财经', '投资', '美股', 'A股'], 5) . "\n";
    $xqLong .= '（仅供参考，不构成投资建议）';

    $xqShort1 = ($dek !== '' ? $dek : $title) . "\n";
    if (!empty($bullets[0])) {
        $xqShort1 .= '· ' . $bullets[0] . "\n";
    }
    if ($why !== '') {
        $xqShort1 .= '一句话：' . assisted_clean_sentence($why, 60) . "\n";
    }
    $xqShort1 .= $cashStr . assisted_export_hashtags($tags, ['财经'], 3);

    $xqBlocks = [
        ['label' => '📄 长文（每日早报）', 'text' => trim($xqLong)],
        ['label' => '⚡ 动态 ①（短帖）', 'text' => trim($xqShort1)],
    ];
    if (!empty($bullets[1])) {
        $xqShort2 = $title . "\n· " . $bullets[1] . "\n" . $cashStr . assisted_export_hashtags($tags, ['投资'], 3);
        $xqBlocks[] = ['label' => '⚡ 动态 ②（短帖）', 'text' => trim($xqShort2)];
    }

    return [
        'x' => ['label' => 'X / Twitter', 'icon' => '𝕏', 'text' => trim($xText), 'tips' => '手动发推（免费，无需 API）：复制后到 X 发布。中文约 140 字内，配图更佳。把 Telegram 频道链接放简介，引流涨粉。'],
        'reddit' => [
            'label' => 'Reddit',
            'icon' => '👽',
            'blocks' => $rdBlocks,
            'tips' => 'Reddit 严禁硬广：正文不要放链接，发完帖后把链接作为「首条评论」贴上（9:1 原则）。最适合 r/China_irl 等中文 sub；英文 sub 请自行精简成英文。先攒够 karma 再发帖，否则会被自动删除。',
        ],
        'xueqiu' => [
            'label' => '雪球',
            'icon' => '❄️',
            'blocks' => $xqBlocks,
            'tips' => '雪球是中文财经第一阵地。长文当「长帖/文章」发；动态当「短帖」单独发。已自动插入 $股票$ 现金标签——它会把帖子带进个股讨论页，曝光最高。新号别每帖都放链接。',
        ],
        'xiaohongshu' => ['label' => '小红书', 'icon' => '📕', 'text' => trim($xhs), 'tips' => '短笔记用这段；长文用「小红书文件」。不要放网址，也不要引导到别的平台，发布时声明内容含 AI 生成。'],
        'toutiao' => ['label' => '今日头条', 'icon' => '🟠', 'text' => trim($toutiao), 'tips' => '信息密度高、客观；标题点明事实。可直接粘贴到头条号编辑器。'],
        'baijiahao' => ['label' => '百家号', 'icon' => '🐾', 'text' => trim($baijia), 'tips' => '正式新闻风、注明来源；适合百家号图文。'],
        'zhihu' => ['label' => '知乎', 'icon' => '🔵', 'text' => trim($zhihu), 'tips' => '先给结论再展开；适合作为回答或想法发布。'],
    ];
}
