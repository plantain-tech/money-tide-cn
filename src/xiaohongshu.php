<?php

declare(strict_types=1);

/**
 * 小红书: one ready-made file per approved article (/admin/articles/{id}/xiaohongshu).
 *
 * 小红书 has no way for a site to post for its owner, and bans accounts run by bots. Its
 * creator page does import Word, Markdown and text files (写长文 → 从文件导入), so the
 * site prepares the file and a person imports, checks and publishes it.
 *
 * No web addresses: 小红书社区规范 3.2.2 counts them as 导流.
 */

const XHS_TITLE_MAX = 20;

/**
 * The only subjects that go to 小红书 (the owner's decision, 2026-12-29): practical life in the
 * US and Canada. Market news stays off it: their 金融生态公约 bans stock picks and market calls.
 * 'find' suggests a subject from the title and 导语; an editor can always choose another.
 */
const XHS_TOPICS = [
    'tax' => ['label' => '报税', 'tags' => ['美国报税', '北美生活'], 'find' => '报税|税表|退税|个税|所得税|税务局|扣缴|抵税|W-?2|1040|1099|8843|IRS'],
    'immigration' => ['label' => '移民生活', 'tags' => ['新移民', '北美生活'], 'find' => '绿卡|签证|移民局|新移民|入籍|工卡|社安号|枫叶卡|H-?1B|OPT|USCIS'],
    'home' => ['label' => '买房租房', 'tags' => ['北美买房', '北美生活'], 'find' => '买房|租房|首付|房贷|过户|房东|租约|租客|房屋保险|自住房|地税|房产税'],
    'saving' => ['label' => '省钱', 'tags' => ['省钱攻略', '北美生活'], 'find' => '省钱|存钱|储蓄|储蓄账户|折扣|优惠券|返现|会员日|账单|手续费'],
    'money' => ['label' => '理财常识', 'tags' => ['理财常识', '北美生活'], 'find' => '信用分|信用卡|信用记录|401\\(?k|IRA|退休账户|应急金|银行账户|开户|医疗保险|医保|车险|助学贷款|汇款|诈骗'],
    'life' => ['label' => '日常生活', 'tags' => ['北美生活', '华人生活'], 'find' => '超市|买菜|杂货|日用品|物价|水电|驾照|看病|搬家|小费|快递|保质期|食品召回'],
];
/** Market, crypto, politics and mainland business: never suggested. */
const XHS_NOT = '股|(?<![A-Za-z])(?:IPO|ETF)(?![A-Za-z])|标普|纳斯达克|道琼斯|华尔街|大盘|指数|牛市|熊市|抛售|回撤|估值|目标价|资本|上市|期货|大宗商品|比特币|以太坊|加密|稳定币|代币|虚拟货币|高净值|海外资产|资产配置|抄底|军事|战争|制裁|地缘|总统|国会|特朗普|选举|财报|营收';
const XHS_PLACE = '美国|加拿大|北美|美加|美元|加元|留学生|华人|新移民|绿卡|枫叶卡|纽约|加州|德州|多伦多|温哥华|(?<![A-Za-z])(?:IRS|USCIS|CRA|401k|FDIC|Costco|OPT|H-?1B)(?![A-Za-z])';

/** The suggested subject for an article, or '' when it should stay off 小红书. */
function xhs_topic_guess(array $article): string
{
    $title = (string) ($article['title'] ?? '');
    $all = $title . ' ' . (string) ($article['dek'] ?? '');
    if (preg_match('/' . XHS_NOT . '/u', $all)) {
        return '';
    }
    $channel = (string) ($article['category'] ?? '');
    if (is_life_channel($channel)) {
        return LIFE_CHANNELS[$channel]['xhs'];
    }
    if (!preg_match('/' . XHS_PLACE . '/iu', $all)) {
        return '';
    }
    foreach ([$title, $all] as $text) { // the title decides if it can
        foreach (XHS_TOPICS as $key => $topic) {
            if (preg_match('/' . $topic['find'] . '/u', $text)) {
                return $key;
            }
        }
    }
    return '';
}

function ensure_xhs_topics_schema(): void
{
    static $done = false;
    if (!$done && ($pdo = db()) instanceof PDO) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS article_xhs_topics (
            article_id INT UNSIGNED PRIMARY KEY,
            topic VARCHAR(20) NOT NULL DEFAULT '',
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $done = true;
    }
}

/** Every published article: id => ['topic' => key or '', 'by' => 'editor'|'auto']. An editor's choice always wins. */
function xhs_topics(bool $fresh = false): array
{
    static $topics = null;
    if ($topics !== null && !$fresh) {
        return $topics;
    }
    $topics = [];
    try {
        ensure_xhs_topics_schema();
        $rows = db()->query("SELECT a.id, a.title, a.dek, c.slug AS category, x.topic FROM articles a
            LEFT JOIN categories c ON c.id = a.category_id
            LEFT JOIN article_xhs_topics x ON x.article_id = a.id WHERE a.status = 'published'")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $chosen = $row['topic'] !== null && ($row['topic'] === '' || isset(XHS_TOPICS[$row['topic']]));
            $topics[(int) $row['id']] = ['topic' => $chosen ? $row['topic'] : xhs_topic_guess($row), 'by' => $chosen ? 'editor' : 'auto'];
        }
    } catch (Throwable $exception) {
        // No marks: nothing is offered for 小红书.
    }
    return $topics;
}

/** The subject this article may go to 小红书 under, or '' when it may not. */
function xhs_topic(int $articleId): string
{
    return (string) (xhs_topics()[$articleId]['topic'] ?? '');
}

/** An editor's choice. '' keeps the article off 小红书. */
function xhs_set_topic(int $articleId, string $topic): bool
{
    if ($topic !== '' && !isset(XHS_TOPICS[$topic])) {
        return false;
    }
    try {
        ensure_xhs_topics_schema();
        db()->prepare('INSERT INTO article_xhs_topics (article_id, topic) VALUES (:id, :topic) ON DUPLICATE KEY UPDATE topic = VALUES(topic)')
            ->execute(['id' => $articleId, 'topic' => $topic]);
        xhs_topics(true);
        return true;
    } catch (Throwable $exception) {
        return false;
    }
}

/** What an editor should look at before posting. The same patterns run in the browser while they type (app.js). */
function xhs_checks(): array
{
    return [
        ['find' => '(?:https?://|www\\.)\\S+|[A-Za-z0-9-]+\\.(?:com|cn|net|org|io|ai|gov)(?![A-Za-z])', 'level' => 'high', 'text' => '像是网址。小红书不允许放网址；如果是公司名，去掉「.com」。'],
        ['find' => '加微信|微信号|加群|进群|私信我|V我|主页有|资料包|[Tt]elegram|订阅早报|邮件订阅', 'level' => 'high', 'text' => '像是把读者引到别的平台，小红书会限流或处罚。'],
        ['find' => '稳赚|保本|保息|零风险|无风险|必涨|必跌|翻倍|内幕', 'level' => 'high', 'text' => '像是承诺收益或内幕消息，小红书禁止。'],
        ['find' => '买入|卖出|抄底|加仓|减仓|建仓|目标价|荐股|跟单', 'level' => 'medium', 'text' => '可能被当成荐股。只写事实，不要写操作建议。'],
        ['find' => '崩盘|股灾|暴跌|大跌|见顶|熊市|潜在震荡|市场下行', 'level' => 'medium', 'text' => '小红书金融公约禁止唱衰市场和猜点位。没有把握就不发这篇。'],
        ['find' => '包过|保证获批|内部渠道|加急办理|代办|办身份|黑工|偷渡|假结婚|政庇|庇护', 'level' => 'high', 'text' => '像是移民中介的说法。没有资质的移民营销账号会被冻结。'],
        ['find' => '房源|看房|带看|出租|出售|租金回报|回报率|升值|学区房|海外置业|换汇|资金出境', 'level' => 'medium', 'text' => '像是卖房、租房或海外投资推广，小红书要求有行业资质。只写自己买房租房的常识。'],
        ['find' => '避税|逃税|不用报税|不用交税|合理省税', 'level' => 'medium', 'text' => '税务说法要准确。写清楚适用谁、哪一年，并建议读者问报税师。'],
        ['find' => '比特币|以太坊|加密货币|虚拟货币|稳定币|炒币', 'level' => 'medium', 'text' => '虚拟货币内容在小红书风险高，建议这篇不发。'],
    ];
}

/** Take out web and email addresses, with the brackets or lead-in that only held them. */
function xhs_clean(string $text): string
{
    $host = preg_quote((string) preg_replace('/^www\./', '', (string) parse_url(canonical_url(), PHP_URL_HOST)), '~');
    $address = '(?:(?:https?://|www\.)[^\s，。；、）)】」]+|[\w.+-]+@[\w-]+(?:\.[\w-]+)+' . ($host !== '' ? '|' . $host . '[^\s，。；、）)】」]*' : '') . ')';
    $text = (string) preg_replace('~[（(【\[]\s*' . $address . '\s*[）)】\]]~iu', '', $text);
    $text = (string) preg_replace('~(?:(?:详情|全文|原文|完整早报|官网|网址|链接|来源)(?:见|请看)?\s*[：:👉]?\s*)?' . $address . '~iu', '', $text);
    $text = (string) preg_replace('/[ \t]+$/mu', '', $text);
    return trim((string) preg_replace('/\n{3,}/', "\n\n", $text));
}

/** The article's title if it fits, otherwise its longest opening part that does. */
function xhs_title(string $title): string
{
    $title = trim((string) preg_replace('/\s+/u', ' ', xhs_clean($title)));
    if (mb_strlen($title, 'UTF-8') <= XHS_TITLE_MAX) {
        return $title;
    }
    $parts = preg_split('/([：:，,；;｜|？?！!。]|——)/u', $title, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
    $best = $so_far = '';
    foreach ($parts as $i => $part) {
        $so_far .= $part;
        if ($i % 2 === 0 && mb_strlen($so_far, 'UTF-8') <= XHS_TITLE_MAX) {
            $best = trim($so_far);
        }
    }
    if (mb_strlen($best, 'UTF-8') >= 6) {
        return $best;
    }
    foreach ($parts as $i => $part) {
        $part = trim($part);
        $length = mb_strlen($part, 'UTF-8');
        if ($i % 2 === 0 && $length >= 6 && $length <= XHS_TITLE_MAX) {
            return $part;
        }
    }
    // Not rtrim(): it works on bytes and would cut a character such as 业 in half.
    return (string) preg_replace('/[，、：；“「（(\s]+$/u', '', mb_substr($title, 0, XHS_TITLE_MAX, 'UTF-8'));
}

/** True when the short title stops in the middle of a sentence, so an editor must rewrite it. */
function xhs_title_is_cut(string $title): bool
{
    $title = trim((string) preg_replace('/\s+/u', ' ', xhs_clean($title)));
    $short = xhs_title($title);
    $at = mb_strpos($title, $short, 0, 'UTF-8');
    return $at !== false && preg_match('/^\s*(?:$|[：:，,；;｜|？?！!。]|——)/u', mb_substr($title, $at + mb_strlen($short, 'UTF-8'), null, 'UTF-8')) !== 1;
}

/** Three short titles from the AI (one call); only ones that fit are returned. */
function xhs_title_ideas(array $article): array
{
    $provider = ai_provider_status();
    if (!$provider['ready'] || !ai_usage_allowed()) {
        return ['ok' => false, 'message' => $provider['ready'] ? '今天的 AI 额度用完了，请自己写一个。' : (string) $provider['message']];
    }
    $prompt = '请为下面这篇文章写 3 个小红书标题。每个标题 10 到 18 个字，必须是意思完整的一句话，只写文章里有的事实。'
        . '不夸张，不预测涨跌，不给买卖建议，不用 emoji、书名号和网址，三个标题角度不同。'
        . "\n\n原标题：" . $article['title'] . "\n摘要：" . $article['dek'] . "\n一句话看懂：" . $article['brief'] . "\n为什么重要：" . $article['why_it_matters']
        . "\n\n公司名和人名只写中文，不加英文括注。"
        . "\n\n严格按 JSON 返回：{\"titles\": [\"…\", \"…\", \"…\"]}。";
    ai_task_tier('light');
    $response = call_simple_json_api($prompt, ['titles']);
    log_ai_usage($provider['provider'], $provider['model'], 'xiaohongshu-title', strlen($prompt), $response['ok'] ? 'ok' : 'error', $response['ok'] ? '' : (string) ($response['message'] ?? ''));
    $titles = [];
    foreach ($response['ok'] ? (array) ($response['payload']['titles'] ?? []) : [] as $title) {
        $title = is_string($title) ? (string) preg_replace('/^[\s"\']+|[\s。"\']+$/u', '', xhs_clean($title)) : '';
        if ($title !== '' && mb_strlen($title, 'UTF-8') <= XHS_TITLE_MAX) {
            $titles[$title] = $title;
        }
    }
    return $titles ? ['ok' => true, 'titles' => array_slice(array_values($titles), 0, 3)] : ['ok' => false, 'message' => 'AI 这次没有写出合适的标题，请再试一次或自己写。'];
}

/** @return list<string> without #; 小红书 topics can't hold spaces or punctuation. */
function xhs_tags(array $names): array
{
    $tags = [];
    foreach ($names as $name) {
        $tag = (string) preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $name);
        if ($tag !== '' && mb_strlen($tag, 'UTF-8') <= 20) {
            $tags[mb_strtolower($tag, 'UTF-8')] ??= $tag;
        }
    }
    return array_slice(array_values($tags), 0, 5);
}

/** Title, text and tags for one article (a row of `articles`). A line starting with "## " is a heading. */
function xhs_note(array $article, array $tagNames, string $topic = ''): array
{
    $guide = article_guide((int) ($article['id'] ?? 0));
    $paragraphs = assisted_export_paragraphs((string) ($article['body'] ?? ''));
    $plain = static fn (string $key): string => trim(html_entity_decode(strip_tags((string) ($article[$key] ?? '')), ENT_QUOTES, 'UTF-8'));
    // The closing line below already says this once.
    $paragraphs = array_values(array_filter($paragraphs, static fn (string $p): bool => mb_strlen($p, 'UTF-8') > 45 || !preg_match('/不构成.{0,12}建议/u', $p)));
    $lead = $plain('brief') !== '' ? $plain('brief') : $plain('dek');
    $lines = $lead !== '' && $lead !== ($paragraphs[0] ?? '') ? [$lead] : [];
    if ($guide !== null) {
        // What a reader saves a guide for comes first: who it is for, the date, the steps.
        if ($guide['who'] !== '') {
            array_push($lines, '## 适合谁看', $guide['who']);
        }
        if ($guide['deadline'] !== '' && $guide['label'] !== '' && days_until($guide['deadline']) >= 0) {
            array_push($lines, '## 重要日期', (int) substr($guide['deadline'], 0, 4) . '年' . deadline_text($guide['deadline']) . '：' . $guide['label']);
        }
        if ($guide['steps']) {
            $lines[] = '## 要做什么';
            foreach (array_values($guide['steps']) as $i => $step) {
                $lines[] = ($i + 1) . '. ' . $step;
            }
        }
        if (count($lines) > 1 && $paragraphs) {
            $lines[] = '## 详细说明';
        }
    }
    $lines = [...$lines, ...$paragraphs];
    if ($plain('why_it_matters') !== '') {
        array_push($lines, '## 为什么重要', $plain('why_it_matters'));
    }
    $lines[] = '内容由智能体协助整理，经人工审核。仅供参考，不构成投资、税务或法律建议。';
    return [
        'title' => xhs_title((string) $article['title']),
        'titleIsCut' => xhs_title_is_cut((string) $article['title']),
        'text' => xhs_clean(implode("\n\n", $lines)),
        'tags' => xhs_tags([...(XHS_TOPICS[$topic]['tags'] ?? []), ...$tagNames, '钱潮']),
    ];
}

/** The article's picture as JPEG (Word can't show WebP): [bytes, width, height], or null. */
function xhs_picture(array $article): ?array
{
    $path = (string) parse_url((string) ($article['hero_image_path'] ?? ''), PHP_URL_PATH);
    $file = preg_match('#^/?media/([\w-]+\.\w+)$#', $path, $m) ? article_media_dir() . '/' . $m[1]
        : (preg_match('#^/?assets/[\w/.-]+$#', $path) && !str_contains($path, '..') ? APP_BASE_PATH . '/public/' . ltrim($path, '/') : '');
    if ($file === '' || !is_file($file) || !function_exists('imagecreatefromstring')) {
        return null;
    }
    $image = @imagecreatefromstring((string) file_get_contents($file));
    if (!$image) {
        return null;
    }
    ob_start();
    imagejpeg($image, null, 88);
    return [(string) ob_get_clean(), imagesx($image), imagesy($image)];
}

/**
 * A Word file with the picture and the text. The title is only the file's name and property:
 * 小红书 shows it above the text by itself, so a heading would repeat it. Topics are added on
 * their publish page; in the text they would be plain words.
 */
function xhs_word_file(string $title, string $text, ?array $picture): string
{
    $xml = static fn (string $s): string => htmlspecialchars((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $line = static fn (string $s, string $style = ''): string => '<w:p>' . ($style !== '' ? '<w:pPr><w:pStyle w:val="' . $style . '"/></w:pPr>' : '')
        . '<w:r><w:t xml:space="preserve">' . $xml($s) . '</w:t></w:r></w:p>';
    $content = '';
    if ($picture !== null) {
        [$w, $h] = [5400000, (int) round(5400000 * $picture[2] / max(1, $picture[1]))]; // 15 cm wide
        $content .= '<w:p><w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="' . $w . '" cy="' . $h . '"/><wp:docPr id="1" name="picture"/>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="1" name="picture.jpg"/><pic:cNvPicPr/></pic:nvPicPr>'
            . '<pic:blipFill><a:blip r:embed="rId2"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $w . '" cy="' . $h . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
    }
    foreach (preg_split('/\R+/u', $text) ?: [] as $row) {
        $row = trim($row);
        if ($row !== '') {
            $content .= str_starts_with($row, '## ') ? $line(substr($row, 3), 'Heading2') : $line($row);
        }
    }
    $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $doc = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $type = 'application/vnd.openxmlformats-officedocument.wordprocessingml.';
    $style = static fn (string $id, string $name, int $level, int $size): string => '<w:style w:type="paragraph" w:styleId="' . $id . '"><w:name w:val="' . $name . '"/><w:basedOn w:val="Normal"/><w:pPr><w:spacing w:before="240"/><w:outlineLvl w:val="' . $level . '"/></w:pPr><w:rPr><w:b/><w:sz w:val="' . $size . '"/></w:rPr></w:style>';
    $files = [
        '[Content_Types].xml' => $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="jpg" ContentType="image/jpeg"/>'
            . '<Override PartName="/word/document.xml" ContentType="' . $type . 'document.main+xml"/><Override PartName="/word/styles.xml" ContentType="' . $type . 'styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>',
        '_rels/.rels' => $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . $doc . '/officeDocument" Target="word/document.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>',
        'docProps/core.xml' => $head . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>' . $xml($title) . '</dc:title></cp:coreProperties>',
        'word/_rels/document.xml.rels' => $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . $doc . '/styles" Target="styles.xml"/>'
            . ($picture !== null ? '<Relationship Id="rId2" Type="' . $doc . '/image" Target="media/picture.jpg"/>' : '') . '</Relationships>',
        'word/styles.xml' => $head . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:pPr><w:spacing w:after="160" w:line="360" w:lineRule="auto"/></w:pPr><w:rPr><w:sz w:val="24"/></w:rPr></w:style>'
            . $style('Heading2', 'heading 2', 1, 28) . '</w:styles>',
        'word/document.xml' => $head . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="' . $doc . '" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><w:body>' . $content . '<w:sectPr/></w:body></w:document>',
    ];
    if ($picture !== null) {
        $files['word/media/picture.jpg'] = $picture[0];
    }
    return xhs_zip($files);
}

/** A plain, uncompressed zip: works whether or not the server has the zip extension. */
function xhs_zip(array $files): string
{
    $data = $list = '';
    foreach ($files as $name => $bytes) {
        $entry = pack('vvvvvVVVvv', 20, 0x0800, 0, 0, 0x21, crc32($bytes), strlen($bytes), strlen($bytes), strlen($name), 0);
        $list .= "PK\x01\x02" . pack('v', 20) . $entry . pack('vvvVV', 0, 0, 0, 0, strlen($data)) . $name;
        $data .= "PK\x03\x04" . $entry . $name . $bytes;
    }
    return $data . $list . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($list), strlen($data), 0);
}

/** Remember that it is on 小红书: shown here, in 社交分发, and as a reminder when the article is withdrawn. */
function xhs_mark_posted(int $articleId, bool $posted): bool
{
    ensure_social_posts_schema();
    try {
        db()->prepare("INSERT INTO social_posts (article_id, channel, status, posted_at) VALUES (:id, 'xiaohongshu', :status, " . ($posted ? 'CURRENT_TIMESTAMP' : 'NULL') . ')
            ON DUPLICATE KEY UPDATE status = VALUES(status), posted_at = VALUES(posted_at)')
            ->execute(['id' => $articleId, 'status' => $posted ? 'posted' : 'draft']);
        return true;
    } catch (Throwable $exception) {
        return false;
    }
}
