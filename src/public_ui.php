<?php

declare(strict_types=1);

/** Building blocks shared by the public pages (never used by the admin). */

function ui_icon(string $name): string
{
    $paths = [
        'save' => '<path d="M6 3h12v18l-6-5-6 5z"/>',
        'go' => '<path d="M7 17 17 7M8 7h9v9"/>',
        'down' => '<path d="m6 9 6 6 6-6"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'lock' => '<path d="M6 11h12v9H6zM9 11V8a3 3 0 0 1 6 0v3"/>',
        'up' => '<path d="M12 19V5M5 12l7-7 7 7"/>',
        'tax' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6"/>',
        'immigration' => '<path d="M5 3h14v18H5z"/><circle cx="12" cy="10" r="3.5"/><path d="M9 17h6"/>',
        'housing' => '<path d="m3 11 9-8 9 8M6 9v12h12V9M10 21v-6h4v6"/>',
        'saving' => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="8" cy="9" r="1.3"/>',
        'living' => '<path d="M3 4h3l3 12h9l3-9H7"/><circle cx="10" cy="20" r="1.3"/><circle cx="17" cy="20" r="1.3"/>',
        'wealth' => '<path d="M3 7h18v13H3zM3 7l13-4v4M21 11h-5v5h5"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-5 4-7 8-7s7 2 8 7"/>',
    ];
    return '<svg class="i" viewBox="0 0 24 24" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

function ui_read_time(string $value): string
{
    return preg_match('/\d+/', $value, $m) ? '约 ' . $m[0] . ' 分钟读完' : '';
}

/** Section title with the double rule. $link = [text, path]. */
function ui_head(string $title, string $sub = '', array $link = [], string $tag = 'h2'): string
{
    return '<div class="head"><div><' . $tag . '>' . e($title) . '</' . $tag . '>' . ($sub !== '' ? '<p>' . e($sub) . '</p>' : '') . '</div>'
        . ($link ? '<a class="more" href="' . e(url($link[1])) . '">' . e($link[0]) . '</a>' : '') . '</div>';
}

/** Slugs the signed-in reader has saved. */
function ui_saved_slugs(): array
{
    static $slugs = null;
    if ($slugs === null) {
        $reader = function_exists('reader_session') ? reader_session() : null;
        $slugs = is_array($reader) ? array_fill_keys(array_column(reader_saved_articles((int) $reader['id']), 'slug'), true) : [];
    }
    return $slugs;
}

function ui_save_button(array $article): string
{
    $saved = isset(ui_saved_slugs()[$article['slug']]);
    return '<button class="save" type="button" data-save="' . e($article['slug']) . '" aria-pressed="' . ($saved ? 'true' : 'false')
        . '" aria-label="收藏：' . e($article['title']) . '">' . ui_icon('save') . '</button>';
}

/** Three-part scale: the lit part shows 利空, 中性 or 利好. */
function ui_signal_bar(?int $mood): string
{
    return $mood === null ? '' : '<div class="bar s' . $mood . '" aria-hidden="true"><i></i><i></i><i></i></div>';
}

function ui_picture(string $image, ?int $mood = null, string $caption = '', bool $eager = false, string $mark = ''): string
{
    page_pictures($image);
    return '<figure class="pic' . ($mood === null ? '' : ' m' . $mood) . '"><img src="' . e(image_thumb($image)) . '" alt="" width="640" height="360"'
        . ($eager ? '' : ' loading="lazy"') . ' decoding="async">'
        . ($caption !== '' || $mood !== null ? '<figcaption><span>' . $caption . '</span><b>' . e($mark !== '' ? $mark : article_mood_label($mood)) . '</b></figcaption>' : '')
        . '</figure>';
}

function ui_card(array $article, int $index = 0, bool $withDek = false): string
{
    $mood = article_mood((int) ($article['id'] ?? 0));
    $time = time_ago_html($article['published_at_full'] ?? $article['published_at'] ?? '');
    $guide = article_guide((int) ($article['id'] ?? 0));
    return '<article class="card rv" style="--d:' . number_format($index % 3 * 0.08, 2) . 's">'
        . '<div class="meta"><span>' . e((string) $article['category_name']) . (!empty($article['is_premium']) ? '，会员内容' : '') . '</span>' . ui_save_button($article) . '</div>'
        . '<h3><a href="' . e(url('article/' . $article['slug'])) . '">' . e($article['title']) . '</a></h3>'
        . ($withDek && trim((string) ($article['dek'] ?? '')) !== '' ? '<p class="dek">' . e((string) $article['dek']) . '</p>' : '')
        . ui_signal_bar($mood['mood'])
        . ui_picture((string) $article['hero_image'], $mood['mood'], $time, false, $guide ? guide_mark($guide) : '')
        . '</article>';
}

/** Card grid; anything past $show waits behind a "more" button. */
function ui_grid(array $articles, int $show = 0, bool $withDek = false, string $class = ''): string
{
    $html = '<div class="grid ' . e($class) . '">';
    foreach (array_values($articles) as $i => $article) {
        if ($show > 0 && $i === $show) {
            $html .= '</div><div class="grid ' . e($class) . '" data-more hidden>';
        }
        $html .= ui_card($article, $i, $withDek);
    }
    $html .= '</div>';
    if ($show > 0 && count($articles) > $show) {
        $html .= '<p class="center"><button class="btn line" type="button" data-more-button>再看 ' . (count($articles) - $show) . ' 篇' . ui_icon('down') . '</button></p>';
    }
    return $html;
}

function ui_empty(string $title, string $text): string
{
    return '<div class="empty"><strong>' . e($title) . '</strong><p>' . e($text) . '</p></div>';
}

/** Page title block for the simple pages. */
function ui_page_head(string $title, string $text = ''): string
{
    return '<header class="ptop"><h1>' . e($title) . '</h1>' . ($text !== '' ? '<p>' . e($text) . '</p>' : '') . '</header>';
}

/** The mood score; public.js keeps every copy on the page current. In the header it links to the full panel. */
function ui_mood_chip(bool $link = false): string
{
    $mood = market_mood();
    if ($mood === null) {
        return '';
    }
    $tag = $link ? 'a' : 'span';
    return '<' . $tag . ($link ? ' href="' . e(url()) . '#mood"' : ' role="img"')
        . ' aria-label="今日市场情绪 ' . $mood['score'] . '，' . e($mood['label']) . '" class="mood t-' . $mood['tone'] . ' s-' . $mood['state'] . '" data-mood><b data-mood-score>' . $mood['score'] . '</b><span data-mood-label>' . e($mood['label']) . '</span><i aria-hidden="true"></i></' . $tag . '>';
}

/** 今日市场情绪 on the homepage: dial, score, and what moved it. */
function ui_mood_panel(): string
{
    $mood = market_mood();
    if ($mood === null) {
        return '';
    }
    $rows = '';
    foreach (['index' => '四大股指涨跌', 'vix' => 'VIX 恐慌指数', 'news' => '今日利好利空'] as $key => $name) {
        $part = $mood['parts'][$key] ?? null;
        $fact = $mood['facts'][$key] ?? ['', '', '', ''];
        $rows .= '<li data-mood-part="' . $key . '" class="' . ($part > 0 ? 'is-up' : ($part < 0 ? 'is-down' : '')) . '" style="--p:' . round(($part ?? 0) / 25, 3) . '"' . ($part === null ? ' hidden' : '') . '>'
            . '<span>' . $name . '</span><i aria-hidden="true"></i><b>' . sprintf('%+.1f 分', $part ?? 0) . '</b>'
            . '<small><span>' . e($fact[0]) . '</span><em class="' . $fact[2] . '">' . e($fact[1]) . '</em><span>' . e($fact[3]) . '</span></small></li>';
    }
    return '<div class="rv mm s-' . $mood['state'] . '" id="mood" data-mood-panel style="--s:' . $mood['score'] . '">'
        . '<div class="head s"><h2>今日市场情绪</h2>' . ui_mood_chip() . '</div>'
        . '<p class="mm-state"><i aria-hidden="true"></i><span data-mood-note>' . e($mood['note']) . '</span>'
        . '<time data-mood-time="' . $mood['time'] . '">' . ($mood['time'] ? '数据截至北京时间 ' . e(beijing_time($mood['time'], 'n月j日 H:i')) : '') . '</time></p>'
        . '<div class="gauge"><div><s></s><i></i></div><em data-mood-delta aria-hidden="true"></em></div>'
        . '<div class="scale"><span>悲观</span><span>中性</span><span>乐观</span></div>'
        . '<ul class="mm-parts">' . $rows . '</ul>'
        . '<details class="mm-how"><summary>分数怎么算？</summary><p>从 50 分起，加减上面三项，仅供参考，不是投资建议。</p><dl>'
        . '<dt>四大股指涨跌</dt><dd>标普500、纳斯达克、道指和恒生的平均涨跌。每涨 1% 加 15 分，每跌 1% 减 15 分，最多 25 分。</dd>'
        . '<dt>VIX 恐慌指数</dt><dd>VIX 越高，市场越害怕。以 20 为界，每低 1 点加 1.5 分，每高 1 点减 1.5 分。当天每上涨 1% 再减 0.5 分，下跌则加分。合计最多 15 分。</dd>'
        . '<dt>今日利好利空</dt><dd>过去 24 小时利好多就加分，利空多就减分，最多 10 分。</dd>'
        . '<dt>怎么看总分</dt><dd>0 到 24 悲观，25 到 44 谨慎，45 到 55 中性，56 到 74 偏乐观，75 到 100 乐观。</dd></dl></details></div>';
}

/* ── 北美生活 ─────────────────────────────────────────────────────────────── */

/** Links to the six channels, each with its drawing-line icon. */
function ui_life_tiles(string $current = ''): string
{
    $tiles = LIFE_CHANNELS + [LIFE_MONEY => ['name' => category_name_by_slug(LIFE_MONEY), 'line' => '信用、保险、退休']];
    $html = '';
    foreach ($tiles as $slug => $tile) {
        $html .= '<a href="' . e(url('category/' . $slug)) . '"' . ($slug === $current ? ' aria-current="page"' : '') . '>' . ui_icon($slug)
            . '<b>' . e($tile['name']) . '</b><small>' . e($tile['line']) . '</small></a>';
    }
    return '<nav class="lt" aria-label="北美生活频道">' . $html . '</nav>';
}

/** Coming dates with the days left; public.js keeps the count right on pages left open. */
function ui_deadlines(array $deadlines): string
{
    $html = '';
    foreach ($deadlines as $i => $d) {
        $title = e($d['label']);
        $html .= '<li class="rv' . ($d['days'] <= 14 ? ' soon' : '') . '" data-region="' . e($d['region']) . '" style="--d:' . number_format($i * 0.06, 2) . 's;--p:' . round(max(0.04, 1 - $d['days'] / 150), 3) . '">'
            . '<time datetime="' . e($d['date']) . '">' . e(deadline_text($d['date'])) . '</time>'
            . '<div><b>' . (!empty($d['slug']) ? '<a href="' . e(url('article/' . $d['slug'])) . '">' . $title . '</a>' : $title) . '</b>'
            . '<small>' . e(LIFE_REGIONS[$d['region']] . ($d['note'] !== '' ? '，' . $d['note'] : '')) . '</small></div>'
            . '<span class="left" data-left="' . e($d['date']) . '">' . ui_days_left($d['days']) . '</span><i aria-hidden="true"></i></li>';
    }
    return $html === '' ? '' : '<ol class="dl">' . $html . '</ol>';
}

function ui_days_left(int $days): string
{
    return $days < 0 ? '已截止' : ($days === 0 ? '<b>今天</b>截止' : '还剩 <b>' . $days . '</b> 天');
}

/** On a guide article: who it is for, the date, and steps the reader can tick off (kept in their browser). */
function ui_guide(array $guide, string $slug): string
{
    $steps = '';
    foreach ($guide['steps'] as $i => $step) {
        $steps .= '<li><label><input type="checkbox" data-step="' . $i . '"><span>' . e($step) . '</span></label></li>';
    }
    $days = $guide['deadline'] !== '' ? days_until($guide['deadline']) : null;
    return '<section class="guide rv" data-guide="' . e($slug) . '">'
        . '<div class="g-top"><div><h2>适合谁看</h2><p>' . e($guide['who']) . '</p><span class="g-place">' . e(LIFE_REGIONS[$guide['region']] ?? '') . '</span></div>'
        . ($days !== null ? '<div class="g-due' . ($days >= 0 && $days <= 14 ? ' soon' : '') . '"><small>' . e($guide['label']) . '</small><strong>' . e(deadline_text($guide['deadline'])) . '</strong><span data-left="' . e($guide['deadline']) . '">' . ui_days_left($days) . '</span></div>' : '')
        . '</div>'
        . ($steps !== '' ? '<div class="g-do"><h2>要做什么</h2><span class="g-count" data-guide-count role="status"></span><ol>' . $steps . '</ol><i class="g-bar" aria-hidden="true"></i></div>' : '')
        . '<p class="g-note">每个人的情况不同，办理前以官方网站的最新说明为准。</p></section>';
}

/** First sentence, short enough for a bullet. */
function ui_first_sentence(string $text, int $max = 66): string
{
    $text = trim((string) preg_replace('/\s+/u', ' ', $text));
    if (preg_match('/^.*?[。！？]/u', $text, $m)) {
        $text = $m[0];
    }
    return mb_strlen($text, 'UTF-8') > $max ? preg_replace('/[，、；：\s]+$/u', '', mb_substr($text, 0, $max - 1, 'UTF-8')) . '…' : $text;
}

/** One line per story for today / this week / this month. */
function home_summary(array $articles): array
{
    $today = [];
    foreach ($articles as $article) {
        if (!isset($today[$article['category']])) {
            $today[$article['category']] = $article;
        }
        if (count($today) === 3) {
            break;
        }
    }
    $sets = array_filter([
        '今天' => array_values($today),
        '本周' => most_read_articles(3, 7),
        '本月' => most_read_articles(3, 30),
    ]);
    return array_map(static fn (array $rows): array => array_map(static fn (array $a): array => [
        'slug' => $a['slug'],
        'text' => ui_first_sentence((string) ($a['brief'] ?: $a['dek'])),
    ], $rows), $sets);
}

/** Newest articles per channel (light query: no article bodies). */
function channel_latest_articles(array $categories, int $per = 3): array
{
    $out = [];
    $pdo = db();
    if (!$pdo instanceof PDO) {
        foreach ($categories as $category) {
            $out[$category['slug']] = array_slice(filter_articles_by_category((string) $category['slug']), 0, $per);
        }
        return array_filter($out);
    }
    try {
        $statement = $pdo->prepare("SELECT a.id, a.slug, a.title, a.dek, a.brief, a.published_at, a.hero_image_path, a.is_premium,
                c.slug AS category, c.name AS category_name
            FROM articles a INNER JOIN categories c ON c.id = a.category_id
            WHERE a.status = 'published' AND c.slug = :slug
            ORDER BY a.published_at DESC, a.id DESC LIMIT " . max(1, $per));
        foreach ($categories as $category) {
            $statement->execute(['slug' => $category['slug']]);
            foreach ($statement->fetchAll() ?: [] as $row) {
                $row['published_at_full'] = (string) $row['published_at'];
                $row['hero_image'] = article_media_url($row);
                $out[$category['slug']][] = $row;
            }
        }
    } catch (Throwable $exception) {
    }
    return $out;
}

/** Channel of a daily issue, from its address. */
function newsletter_issue_channel(array $issue): string
{
    return preg_match('/^daily-([a-z-]+)-\d{8}$/', (string) ($issue['slug'] ?? ''), $m) ? $m[1] : 'markets';
}

/** Collect the pictures of each newsletter's articles; the card shows one that is not on the page yet. */
function newsletter_issues_with_covers(array $issues): array
{
    $pdo = db();
    foreach ($issues as $i => $issue) {
        $covers = [];
        if ($pdo instanceof PDO) {
            try {
                $statement = $pdo->prepare("SELECT a.id, a.hero_image_path, c.slug AS category
                    FROM newsletter_issue_articles ia
                    INNER JOIN articles a ON a.id = ia.article_id
                    INNER JOIN categories c ON c.id = a.category_id
                    WHERE ia.issue_id = :id AND a.status = 'published' AND a.hero_image_path <> ''
                    ORDER BY ia.position");
                $statement->execute(['id' => (int) $issue['id']]);
                $covers = array_map('article_media_url', $statement->fetchAll() ?: []);
            } catch (Throwable $exception) {
            }
        }
        $issues[$i]['covers'] = $covers;
        $issues[$i]['path'] = 'newsletter/' . ($issue['slug'] ?: ('issue-' . $issue['id']));
        $issues[$i]['time'] = (int) strtotime((string) ($issue['sent_at'] ?: $issue['created_at']));
    }
    return $issues;
}

function ui_issue_cover(array $issue): string
{
    return unused_picture($issue['covers'], newsletter_issue_channel($issue), intdiv($issue['time'], 86400));
}

/** Issue intro/outro as readers see it: older issues were saved with an "AI" label. */
function ui_issue_text(?string $text): string
{
    return str_replace(['栏目的 AI 精选', '由 AI 协助整理，'], ['栏目精选', ''], (string) $text);
}

/** "钱潮·市场早报 · 2026-12-25" without the date, which is shown next to it. */
function ui_issue_title(array $issue): string
{
    return trim((string) preg_replace('/\s*·\s*\d{4}-\d{2}-\d{2}$/u', '', (string) $issue['subject']));
}

function ui_issue_card(array $issue, int $index = 0): string
{
    $subject = ui_issue_title($issue);
    return '<article class="card news rv" style="--d:' . number_format($index % 4 * 0.07, 2) . 's"><figure class="pic"><img src="' . e(image_thumb(ui_issue_cover($issue)))
        . '" alt="" width="640" height="360" loading="lazy" decoding="async"><strong>' . e(date('n.j', $issue['time'])) . '</strong></figure>'
        . '<h3><a href="' . e(url($issue['path'])) . '">' . e($subject) . '</a></h3>'
        . '<p>' . e(ui_first_sentence(ui_issue_text($issue['intro'] ?? ''), 48)) . '</p></article>';
}

/** Days left until the next US individual tax deadline (15 April). */
function next_tax_day(): DateTimeImmutable
{
    $zone = new DateTimeZone('America/New_York');
    $now = new DateTimeImmutable('now', $zone);
    $day = new DateTimeImmutable($now->format('Y') . '-04-15 23:59:59', $zone);
    return $day < $now ? $day->modify('+1 year') : $day;
}

/** Moving market strip; public.js keeps the numbers current. */
function market_title(string $asOf, string $key = ''): string
{
    return ($key === 'vix' ? 'VIX 上涨代表市场更紧张，所以涨为红、跌为绿。' : '') . ($asOf !== '' ? '数据截至北京时间 ' . $asOf . '，' : '') . '点击查看实时行情（Yahoo Finance）';
}

function ui_market_strip(): string
{
    $market = function_exists('market_snapshot') ? market_snapshot(false) : [];
    $html = '';
    foreach (['sp500', 'nasdaq', 'dow', 'hsi', 'gold', 'btc', 'brent', 'vix'] as $key) {
        $m = is_array($market[$key] ?? null) ? $market[$key] : [];
        $dir = (int) ($m['dir'] ?? 0);
        $good = $key === 'vix' ? -$dir : $dir; // a rising VIX is bad news
        $html .= '<li data-market-item="' . $key . '"><a href="' . e(market_page_url($key)) . '" target="_blank" rel="noopener" title="' . e(market_title((string) ($m['asof'] ?? ''), $key)) . '">'
            . '<b>' . e((string) ($m['label'] ?? strtoupper($key))) . '</b>'
            . '<span data-market-price>' . e((string) ($m['price'] ?? '—')) . '</span>'
            . '<span data-market-change class="' . ($good > 0 ? 'is-up' : ($good < 0 ? 'is-down' : '')) . '">'
            . ($dir !== 0 ? '<span class="ticker-arrow" aria-hidden="true">' . ($dir > 0 ? '▲' : '▼') . '</span>' : '')
            . e(trim((string) ($m['change'] ?? '') . ' ' . (string) ($m['pct'] ?? ''))) . '</span>'
            . '<i data-market-closed' . (empty($m['closed']) ? ' hidden' : '') . '>休市</i></a></li>';
    }
    return '<div class="tick" role="region" aria-label="市场行情"><div class="tick-view"><ul data-market-strip>' . $html . '</ul></div></div>';
}

/** Picture behind text: small for sidebar cards, full size for page headers. */
function ui_poster_picture(string $path, bool $large = false): string
{
    return $large
        ? '<div class="pic"><img src="' . e(url($path)) . '" alt="" width="1024" height="576" fetchpriority="high"></div>'
        : '<div class="pic"><img src="' . e(image_thumb(url($path))) . '" alt="" width="640" height="360" loading="lazy" decoding="async"></div>';
}
