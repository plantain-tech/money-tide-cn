<?php

declare(strict_types=1);

/**
 * 英伟达 → 英伟达 (Nvidia, NVDA): the English name and US code next to a company's Chinese name.
 *
 * Done by the site from a checked list, never by the AI. First mention in each part of an article;
 * headlines get the code only: 英伟达 (NVDA). Everything that saves content passes through here,
 * and company_scan() brings older content in line (also after the list changes).
 */

const COMPANY_SUFFIX = '(?:公司|集团)?';
// 谷歌云, 苹果手机, 苹果汁, 迪士尼乐园, 亚马逊河: a product or something else, not the company.
const COMPANY_NOT_BEFORE = '(?!云(?!集)|手机|电脑|平板|手表|耳机|地图|搜索|浏览器|商店|应用|概念|乐园|们|粉|汁|树|派|酱|醋|园|核|肉|河|流域|雨林|森林|系(?!列|统))';

// 美国银行 is mostly "US banks"; the company only in company like these.
const COMPANY_ONLY = ['美国银行' => '(?:(?<=大通、|花旗、|高盛、|士丹利、|大通和|花旗和|大通与|花旗与)美国银行|美国银行(?=公司|集团|证券|美林|分析师|策略师|经济学家|首席|研究|预计|预测|预判|预警|认为|指出|警告|警示|揭示|表示|看好|看空|挺|上调|下调|财报|熊市|最新|将视角|等机构|等头部|等投行|等大行|\s?CEO|\s?[（(]Bank))(?!业|家)'];

// Another company or unit with its own name: 西门子能源 is not 西门子.
const COMPANY_OTHER = ['京东' => '物流|健康|工业|科技', '阿里巴巴' => '健康|影业', '阿里' => '健康|影业', '西门子' => '能源|医疗|歌美飒', '三星' => '生物|人寿|火灾', '比亚迪' => '电子', '网易' => '有道'];

// Names that also mean something else. other = words of the other meaning, own = words of the company.
// The nearest word in the sentence decides, then the whole article. need = an everyday phrase unless the article has an own word.
const COMPANY_SENSE = [
    '苹果' => ['other' => '水果|果农|果园|果树|果汁|种植|采摘|丰收|香蕉|橙子|脐橙|梨|葡萄|草莓|蔬菜|鸡蛋|牛奶|面包|超市|杂货|每磅|每斤|一斤|公斤|农产品|农场|农民|好吃|吃|脆甜|香甜|维生素|红富士|产地|营养', 'own' => 'iPhone|iPad|Mac|iOS|Siri|库克|特努斯|Apple|AAPL|科技|苹果公司|芯片|手机|市值'],
    '亚马逊' => ['other' => '雨林|热带|原住民|砍伐|毁林|丛林|部落|流域|支流|森林|物种|碳汇|大火|生态保护', 'own' => 'AWS|Amazon|AMZN|电商|贝索斯|贾西|Prime|卖家|云|零售|包裹|科技|仓库|配送'],
    '小米' => ['other' => '粥|谷物|杂粮|五谷|小麦|玉米|高粱|大米|主食|养胃|煮', 'own' => 'Xiaomi|雷军|手机|汽车|SU7|科技|入股'],
    '甲骨文' => ['other' => '殷墟|商代|商朝|考古|文物|出土|汉字|古文字|刻辞|博物馆', 'own' => 'Oracle|ORCL|云|数据库|埃里森|数据中心|科技|债'],
    '罗宾汉' => ['other' => '侠盗|舍伍德|传说|劫富济贫|绿林|电影', 'own' => 'Robinhood|HOOD|券商|交易|特内夫|加密'],
    '福特' => ['other' => '杰拉尔德|水门|尼克松|省长|导演|基金会', 'own' => 'Ford|汽车|车型|工厂|皮卡|电动|吉利|通用'],
    '奔驰' => ['other' => '草原|骏马|马群|战马|列车', 'own' => 'Mercedes|汽车|车型|宝马|豪华'],
    '三星' => ['other' => '餐厅|米其林|酒店|晨星|青铜|遗址', 'own' => 'Samsung|芯片|内存|手机|电子|半导体|韩国'],
    '阿里' => ['other' => '拳王|拳击|西藏|哈梅内伊|清真寺|穆罕默德', 'own' => 'Alibaba|BABA|淘宝|天猫|电商|通义|千问|马云|蔡崇信|腾讯|百度'],
    '应用材料' => ['need' => true, 'own' => 'Applied Materials|AMAT|半导体设备|芯片设备|刻蚀|晶圆|泛林|阿斯麦'],
    '安进' => ['need' => true, 'own' => 'Amgen|AMGN|减重|减肥|制药|生物科技|药'],
    '好时' => ['need' => true, 'own' => 'Hershey|HSY|巧克力|糖果|可可'],
    '好未来' => ['need' => true, 'own' => 'TAL|学而思|教培|教育股|新东方'],
    '现代汽车' => ['need' => true, 'own' => 'Hyundai|韩国|起亚|郑义宣'],
    '联想' => ['need' => true, 'own' => 'Lenovo|杨元庆|ThinkPad|摩托罗拉|个人电脑|PC 市场|惠普'],
];
const COMPANY_BUSINESS = '公司|集团|巨头|股|市值|财报|营收|利润|CEO|首席|(?<!农)产品|芯片|AI|人工智能|科技|投资|收购|诉讼|平台|微软|谷歌|英伟达|特斯拉|华为|Meta|OpenAI|标普|纳斯达克';

// Other ways the English name is written in brackets.
const COMPANY_ALIASES = ['taiwan semiconductor' => 'TSM', 'taiwan semiconductor manufacturing' => 'TSM', 'exxon' => 'XOM', 'tiger brokers' => 'TIGR', 'space exploration technologies' => 'SPCX',
    'the bank of nova scotia' => 'BNS', 'bank of nova scotia' => 'BNS', 'schwab' => 'SCHW', 'bofa' => 'BAC', 'bofa securities' => 'BAC', 'u.s. bank' => 'USB', 'us bank' => 'USB', 'alphabet' => 'GOOGL', 'lilly' => 'LLY'];

// English names that are also words: 签证 (Visa) is not the card company.
const COMPANY_WORDS = ['Visa', 'Target', 'Gap', 'Flex', 'Charter', 'Progressive', 'Shell', 'Arm', 'Strategy', 'Block', 'Dow', 'Vale', 'Vertex', 'Cadence', 'Coherent', 'Snap', 'Unity', 'Ford', 'Circle', 'Snowflake', 'Workday', 'Chime', 'Carnival', 'Meta', 'Futu', 'Grab', 'Zoom'];

function ensure_company_schema(): void
{
    static $done = false;
    if ($done || !db() instanceof PDO) {
        return;
    }
    db()->exec("CREATE TABLE IF NOT EXISTS company_names (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        zh VARCHAR(40) NOT NULL UNIQUE,
        en VARCHAR(60) NOT NULL,
        code VARCHAR(10) NOT NULL DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin");
    db()->exec("CREATE TABLE IF NOT EXISTS company_name_undo (
        tbl VARCHAR(40) NOT NULL,
        row_key VARCHAR(40) NOT NULL,
        field VARCHAR(40) NOT NULL,
        old_value MEDIUMTEXT NOT NULL,
        new_hash CHAR(32) NOT NULL,
        PRIMARY KEY (tbl, row_key, field)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS person_names (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        zh VARCHAR(40) NOT NULL UNIQUE,
        en VARCHAR(60) NOT NULL DEFAULT '',
        kind ENUM('editor','source','missing') NOT NULL DEFAULT 'editor',
        article_id INT UNSIGNED NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin");
    $done = true;
}

/** Companies an editor added. */
function company_custom_rows(): array
{
    try {
        ensure_company_schema();
        return db() instanceof PDO ? db()->query('SELECT id, zh, en, code FROM company_names ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $exception) {
        return [];
    }
}

/** ['list' => [[codes, en, zh[], latin[]]], 'zh' => name => list index, 'latin' => …, 'pattern' => regex, 'version' => hash] */
function company_index(bool $fresh = false): array
{
    static $index = null;
    if ($index !== null && !$fresh) {
        return $index;
    }
    $list = $zh = $latin = [];
    $raw = (string) require __DIR__ . '/company_list.php';
    $custom = company_custom_rows();
    $rows = array_map(static fn (array $c): array => [$c['code'], $c['en'], $c['zh'], ''], $custom); // the editor's own come first
    foreach (explode("\n", $raw) as $line) {
        $rows[] = array_pad(explode('|', $line), 4, '');
    }
    $codes = [];
    $rules = [];
    foreach ($rows as [$code, $en, $names, $english]) {
        // An editor's extra name for a listed company is the same company.
        $i = $code !== '' && isset($codes[$code]) ? $codes[$code] : count($list);
        $list[$i] ??= ['codes' => array_values(array_filter(explode('/', $code))), 'en' => $en, 'zh' => [], 'latin' => []];
        if ($code !== '') {
            $codes[explode('/', $code)[0]] = $i;
        }
        foreach (array_filter(explode(',', $names)) as $name) {
            $strict = $name[0] === '~';
            [$name, $after, $before] = array_pad(explode('/', ltrim($name, '~')), 3, '');
            if (isset($zh[$name])) {
                continue;
            }
            $zh[$name] = $i;
            $list[$i]['zh'][] = $name;
            $q = preg_quote($name, '/');
            $rules[mb_substr($name, 0, 1, 'UTF-8')][$name] = COMPANY_ONLY[$name] ?? ($before !== '' ? '(?<![' . $before . '])' : '') . $q
                . ($after !== '' ? '(?![' . $after . '])' : '')
                . (isset(COMPANY_OTHER[$name]) ? '(?!' . COMPANY_OTHER[$name] . ')' : '')
                . ($strict ? '(?=公司|集团|\s?[（(]' . preg_quote($en, '/') . ')' : '');
        }
        foreach (array_filter(explode(',', $english)) as $name) {
            $latin[$name] = $i;
            $list[$i]['latin'][] = $name;
        }
    }
    // One branch per first character keeps a 500-name pattern fast; the longest name wins.
    $branches = [];
    foreach ($rules as $group) {
        uksort($group, static fn (string $a, string $b): int => mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8'));
        $branches[] = implode('|', $group);
    }
    uksort($latin, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
    $pattern = '/(?<skip>https?:\/\/[^\s）)]+|\$[^$\n]{1,30}\$|【你[^】]*】)'
        . '|(?<zh>' . implode('|', $branches) . ')(?<tail>' . COMPANY_SUFFIX . ')' . COMPANY_NOT_BEFORE . '(?<gap>\s?)(?<note>[（(][^()（）\n]{1,60}[)）])?'
        . '|(?<paren>(?<=[\x{4e00}-\x{9fff}])\s?[（(][A-Za-z][^()（）\n]*[)）]|[（(][^()（）\n]*[)）])'
        . '|(?<![A-Za-z0-9.@\/_$#&’\'-])(?<latin>' . implode('|', array_map(static fn (string $n): string => preg_quote($n, '/'), array_keys($latin))) . ')'
        . '(?![A-Za-z0-9_@\/&’\'-]|\.[A-Za-z]|\s[A-Z][a-z])(?<lgap>\s?)(?<lnote>[（(][^()（）\n]{1,60}[)）])?/u';
    $names = [];
    foreach ($list as $i => $c) {
        foreach (array_merge([$c['en']], $c['latin']) as $name) {
            if (!in_array($name, COMPANY_WORDS, true)) {
                $names[mb_strtolower($name, 'UTF-8')] = $i;
            }
        }
    }
    foreach (COMPANY_ALIASES as $alias => $code) {
        if (isset($codes[$code])) {
            $names[$alias] ??= $codes[$code];
        }
    }
    return $index = ['list' => $list, 'en' => $names, 'zh' => $zh, 'latin' => $latin, 'pattern' => $pattern,
        'version' => substr(md5($raw . json_encode($custom) . 'v2' . person_index($fresh)['version']), 0, 10)];
}

function company_names_on(): bool
{
    return pipeline_setting('company_names_off', '') !== '1';
}

/** Is this English text the company's name? Apple Inc. and J.P. Morgan are; apples and Michael Dell are not. */
function company_is_name(array $company, string $inner): bool
{
    if (!preg_match('/^[\x20-\x7Eéèü’]+$/u', $inner)) {
        return false;
    }
    $plain = static fn (string $s): string => (string) preg_replace('/[^a-z0-9éèü]/u', '', mb_strtolower($s, 'UTF-8'));
    if (in_array(COMPANY_ALIASES[mb_strtolower($inner, 'UTF-8')] ?? '-', $company['codes'], true)) {
        return true;
    }
    $known = array_map($plain, array_merge([explode(' ', $company['en'])[0], $company['en']], $company['latin']));
    $start = '';
    foreach (array_slice(explode(' ', $inner), 0, 4) as $word) {
        $start .= $plain($word);
        if (in_array($start, $known, true)) {
            return true;
        }
    }
    return false;
}

/** The article a text belongs to, so a headline about 苹果 can be judged by its body. */
function company_about(?string $text = null): string
{
    static $about = '';
    if ($text !== null) {
        $about = $text;
    }
    return $about;
}

/** Does this mention mean the company? $left and $right are the text around it. */
function company_meant(string $name, string $left, string $right, string $text): bool
{
    $sense = COMPANY_SENSE[$name] ?? null;
    if ($sense === null) {
        return true;
    }
    $count = static fn (string $words, string $in): int => (int) preg_match_all('/' . $words . '/u', $in);
    $all = $text . "\n" . company_about();
    if ($sense['need'] ?? false) {
        return $count($sense['own'], $all) > 0;
    }
    // Same sentence: the nearest telling word decides.
    $left = (string) preg_replace('/^.*[。！？；\n]/us', '', $left);
    $right = (string) preg_replace('/[。！？；\n].*$/us', '', $right);
    $near = static function (string $words) use ($left, $right): int {
        $far = 999;
        if (preg_match('/^(.*?)(?:' . $words . ')/us', $right, $m)) {
            $far = mb_strlen($m[1], 'UTF-8');
        }
        if (preg_match('/.*(?:' . $words . ')(.*)$/us', $left, $m)) {
            $far = min($far, mb_strlen($m[1], 'UTF-8'));
        }
        return $far;
    };
    $other = $near($sense['other']);
    $own = $near($sense['own'] . '|' . COMPANY_BUSINESS);
    if ($other !== $own) {
        return $own < $other;
    }
    return $count($sense['other'], $all) <= $count($sense['own'], $all);
}

/** What goes inside the brackets, or null to leave the text as it is. */
function company_note(array $company, string $note, bool $head, bool $english): ?string
{
    $code = $company['codes'][0] ?? '';
    $inner = trim((string) preg_replace('/^\s?[（(]|[)）]$/u', '', $note));
    $name = $head || $english ? '' : $company['en'];
    if ($name === $code) {
        $name = ''; // AMD (AMD) says nothing twice
    }
    $label = implode(', ', array_filter([$name, $code]));
    if ($inner === '') {
        return $label !== '' ? $label : null;
    }
    foreach ($company['codes'] as $known) {
        if (preg_match('/(?<![A-Za-z])' . preg_quote($known, '/') . '(?![A-Za-z])/', $inner)) {
            $alone = preg_match('/^(?:(?:NASDAQ|NYSE|纳斯达克|纽交所|美股)(?:代码)?\s*[:：]\s*)?' . preg_quote($known, '/') . '$/iu', $inner) === 1;
            return $alone && $label !== '' ? $label : ($head && !$alone && preg_match('/^[A-Za-z]/', $inner) ? $code : null);
        }
    }
    return company_is_name($company, $inner) && $code !== '' ? ($head ? $code : $inner . ', ' . $code) : null;
}

/**
 * Add names and codes to one text. $seen carries over, so paragraphs of one body count as one part.
 * $limit: the text is returned unchanged when it would not fit.
 */
function company_names(string $text, bool $head = false, array &$seen = [], int $limit = 0): string
{
    if ($text === '' || !company_names_on()) {
        return $text;
    }
    $index = company_index();
    $before = $seen;
    $new = preg_replace_callback($index['pattern'], static function (array $m) use ($index, $head, $text, &$seen): string {
        $at = (int) $m[0][1];
        $m = array_map(static fn (array $g): string => (string) $g[0], $m);
        $left = substr($text, 0, $at);
        $zh = ($m['zh'] ?? '') !== '';
        if (!$zh && ($m['latin'] ?? '') === '') {
            // Another Chinese spelling, but the English name says who it is: 好事多 (Costco)
            $inner = mb_strtolower(trim((string) preg_replace('/^\s?[（(]|[)）]$/u', '', $m['paren'] ?? '')), 'UTF-8');
            $i = $index['en'][$inner] ?? null;
            // 查理·施瓦布 (Charles Schwab) is the founder.
            $person = preg_match('/·[\x{4e00}-\x{9fff}]{1,6}$/u', $left) && in_array($index['list'][$i]['en'] ?? '', ['Charles Schwab', 'Eli Lilly', 'JPMorgan Chase', 'Dell', 'Ford', 'Deere'], true);
            if ($i === null || $person || isset($seen[$i]) || $index['list'][$i]['codes'] === []) {
                return $m[0];
            }
            $seen[$i] = true;
            return ' (' . company_note($index['list'][$i], $m['paren'], $head, false) . ")\x01";
        }
        $i = $zh ? $index['zh'][$m['zh']] : $index['latin'][$m['latin']];
        if (isset($seen[$i])) {
            return $m[0];
        }
        $right = substr($text, $at + strlen($m[0]));
        if ($zh) {
            $listed = static function (string $word, bool $end) use ($index): bool {
                for ($n = min(8, mb_strlen($word, 'UTF-8')); $n > 1; $n--) {
                    if (isset($index['zh'][$end ? mb_substr($word, -$n, null, 'UTF-8') : mb_substr($word, 0, $n, 'UTF-8')])) {
                        return true;
                    }
                }
                return false;
            };
            // 迈克尔·戴尔 and 戴尔·卡内基 are people; 英伟达·博通 is a list of companies.
            if (preg_match('/([\x{4e00}-\x{9fff}A-Za-z]+)·$/u', $left, $p) && !$listed($p[1], true)) {
                return $m[0];
            }
            if (($m['note'] ?? '') === '' && preg_match('/^·([\x{4e00}-\x{9fff}]{1,8})/u', $right, $p) && !$listed($p[1], false)) {
                return $m[0];
            }
            $sure = $m['tail'] !== '' || (($m['note'] ?? '') !== '' && company_note($index['list'][$i], $m['note'], true, false) !== null);
            if (!$sure && !company_meant($m['zh'], $left, $right, $text)) {
                return $m[0];
            }
        }
        $word = $zh ? $m['zh'] . $m['tail'] : $m['latin'];
        $gap = $zh ? ($m['gap'] ?? '') : ($m['lgap'] ?? '');
        $note = $zh ? ($m['note'] ?? '') : ($m['lnote'] ?? '');
        $add = company_note($index['list'][$i], $note, $head, !$zh);
        $seen[$i] = true;
        if ($note !== '' && $add === null) {
            $code = $index['list'][$i]['codes'][0] ?? '';
            $has = $code === '' || array_filter($index['list'][$i]['codes'], static fn (string $c): bool => str_contains($note, $c));
            if ($has) {
                return $m[0]; // already complete
            }
            if (preg_match('/^[（(]\s*[A-Za-z]/u', $note)) {
                unset($seen[$i]); // 美国银行 (US banks), 沃尔玛 (China): not this company's name, the next mention gets it
                return $m[0];
            }
            // Some other remark in brackets: it stays, the name goes before it.
            $add = company_note($index['list'][$i], '', $head, !$zh);
            return $add === null ? $m[0] : $word . ' (' . $add . ')' . $note;
        }
        return $add === null ? $m[0] : $word . ' (' . $add . ')' . "\x01" . ($note === '' ? $gap : '');
    }, $text, -1, $count, PREG_OFFSET_CAPTURE);
    if (!is_string($new)) {
        $seen = $before;
        return $text;
    }
    // A space after the bracket, except before punctuation or at the end.
    $new = (string) preg_replace(['/\x01\s?(?=[\x{4e00}-\x{9fff}A-Za-z0-9])/u', '/\x01/'], [' ', ''], $new);
    // People, unless the text would become too long for its field.
    $companiesSeen = $seen;
    $people = person_names($new, $head, $seen);
    if ($limit > 0 && mb_strlen($people, 'UTF-8') > $limit) {
        $seen = $companiesSeen;
    } else {
        $new = $people;
    }
    if ($limit > 0 && mb_strlen($new, 'UTF-8') > $limit) {
        $seen = $before;
        return $text;
    }
    return $new;
}

/** Paragraphs of one article count as one part. */
function company_names_list(array $paragraphs): array
{
    $seen = [];
    foreach ($paragraphs as $key => $paragraph) {
        if (is_string($paragraph)) {
            $paragraphs[$key] = company_names($paragraph, false, $seen);
        }
    }
    return $paragraphs;
}

/** Take the codes out again: 小红书 reads stock codes as stock tips. */
function company_codes_out(string $text): string
{
    static $codes = null;
    $codes ??= implode('|', array_map(static fn (string $c): string => preg_quote($c, '/'), array_merge(...array_column(company_index()['list'], 'codes'))));
    return (string) preg_replace(['/,\s(?:' . $codes . ')(?=\))/u', '/\s\((?:' . $codes . ')\)\s?/u'], '', $text);
}

/* ── The kinds of content ───────────────────────────────── */

/** An AI draft. */
function company_names_draft(array $payload): array
{
    if (!company_names_on()) {
        return $payload;
    }
    company_about((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    foreach (['title' => 120, 'social_headline' => 200, 'signal_reason' => 120] as $key => $limit) {
        if (is_string($payload[$key] ?? null)) {
            $seen = [];
            $payload[$key] = company_names($payload[$key], true, $seen, $limit);
        }
    }
    foreach (['dek' => 300, 'brief' => 400, 'why_it_matters' => 1000, 'newsletter_blurb' => 500, 'guide_who' => 160] as $key => $limit) {
        if (is_string($payload[$key] ?? null)) {
            $seen = [];
            $payload[$key] = company_names($payload[$key], false, $seen, $limit);
        }
    }
    foreach (['body', 'guide_steps'] as $key) {
        if (isset($payload[$key])) {
            $payload[$key] = is_array($payload[$key]) ? company_names_list($payload[$key]) : company_names((string) $payload[$key]);
        }
    }
    company_about('');
    return $payload;
}

/** A post: short on X, and never a stock code on 小红书. */
function company_names_post(string $text, string $channel): string
{
    $seen = [];
    return match ($channel) {
        'xiaohongshu' => company_codes_out($text),
        'twitter' => company_names($text, true, $seen, 130),
        default => company_names($text),
    };
}

/** field => [headline style, longest text that fits]; 'list' = JSON paragraphs. */
const COMPANY_ARTICLE_FIELDS = ['title' => [true, 255], 'dek' => [false, 500], 'brief' => [false, 500], 'why_it_matters' => [false, 0],
    'body' => 'list', 'seo_title' => [true, 255], 'seo_description' => [true, 500], 'premium_excerpt' => [false, 0]];

function company_names_fields(array $row, array $fields): array
{
    $about = '';
    foreach (array_filter(array_intersect_key($row, $fields), 'is_string') as $field => $value) {
        $data = in_array($fields[$field], ['draft', 'list'], true) ? json_decode($value, true) : null;
        if (is_array($data)) {
            array_walk_recursive($data, static function ($v) use (&$about): void {
                $about .= is_string($v) ? $v . "\n" : '';
            });
            continue;
        }
        $about .= $value . "\n";
    }
    foreach ($fields as $field => $how) {
        company_about($about);
        $value = $row[$field] ?? null;
        if (!is_string($value) || $value === '') {
            continue;
        }
        if ($how === 'draft' || $how === 'list') {
            $data = json_decode($value, true);
            if (is_array($data)) {
                $named = $how === 'draft' ? company_names_draft($data) : company_names_list($data);
                if ($named !== $data) {
                    $row[$field] = (string) json_encode($named, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                }
                continue;
            }
            $how = [false, 0];
        }
        $seen = [];
        $row[$field] = company_names($value, $how[0], $seen, $how[1]);
    }
    company_about('');
    return $row;
}

/* ── Everything that was saved before ───────────────────── */

/** table => [key columns, fields, extra condition] */
function company_scan_tables(): array
{
    return [
        'articles' => ['id', COMPANY_ARTICLE_FIELDS, '1 = 1'],
        'newsletter_issues' => ['id', ['subject' => [true, 255], 'intro' => [false, 0], 'outro' => [false, 0]], '1 = 1'],
        'newsletter_issue_articles' => ['issue_id,article_id', ['blurb' => [false, 500]], '1 = 1'],
        'ai_drafts' => ['id', ['draft_payload' => 'draft'], "status <> 'converted' AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)"],
        'social_posts' => ['id', ['content' => [false, 0]], "status <> 'posted' AND channel NOT IN ('xiaohongshu', 'twitter')"],
        'article_short_format' => ['article_id', ['summary' => [false, 280], 'bullets' => 'list', 'why_it_matters' => [false, 500], 'risk_note' => [false, 500]], '1 = 1'],
        'story_clusters' => ['id', ['headline' => [true, 255], 'angle' => [false, 500], 'why_it_matters' => [false, 500]], "status IN ('candidate', 'selected')"],
    ];
}

/** ['version' => list version, 'table' => n, 'after' => last key, 'looked' => n, 'changed' => n, 'done' => time or ''] */
function company_scan_state(): array
{
    $state = json_decode((string) pipeline_setting('company_scan', ''), true);
    $version = company_index()['version'];
    return is_array($state) && ($state['version'] ?? '') === $version ? $state
        : ['version' => $version, 'table' => 0, 'after' => '', 'looked' => 0, 'changed' => 0, 'done' => ''];
}

/** Works through older content for at most $seconds; the next call carries on. */
function company_scan(int $seconds = 20): array
{
    $state = company_scan_state();
    if ($state['done'] !== '' || !company_names_on() || !db() instanceof PDO) {
        return $state;
    }
    ensure_company_schema();
    if ($state['looked'] === 0 && $state['table'] === 0) {
        person_scan_starts();
    }
    $pdo = db();
    $until = microtime(true) + $seconds;
    $tables = company_scan_tables();
    $names = array_keys($tables);
    while (isset($names[$state['table']]) && microtime(true) < $until) {
        $table = $names[$state['table']];
        [$keys, $fields, $where] = $tables[$table];
        $keys = explode(',', $keys);
        $after = $state['after'] === '' ? [] : explode('-', $state['after']);
        $from = match (count($after)) {
            0 => '1 = 1',
            1 => $keys[0] . ' > ' . (int) $after[0],
            default => '(' . $keys[0] . ', ' . $keys[1] . ') > (' . (int) $after[0] . ', ' . (int) $after[1] . ')',
        };
        try {
            $rows = $pdo->query('SELECT ' . implode(', ', array_merge($keys, array_keys($fields))) . " FROM {$table} WHERE {$where} AND {$from} ORDER BY " . implode(', ', $keys) . ' LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $exception) {
            $rows = []; // a table this site never needed
        }
        // Texts this site named before, and nobody edited since, are done again from the original: better rules also take out old mistakes.
        $keyOf = static fn (array $row): string => implode('-', array_map(static fn (string $k): string => (string) $row[$k], $keys));
        $first = [];
        if ($rows) {
            $st = $pdo->prepare('SELECT row_key, field, old_value, new_hash FROM company_name_undo WHERE tbl = ? AND row_key IN (' . implode(',', array_fill(0, count($rows), '?')) . ')');
            $st->execute(array_merge([$table], array_map($keyOf, $rows)));
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $u) {
                $first[$u['row_key']][$u['field']] = $u;
            }
        }
        $sources = in_array($table, ['articles', 'ai_drafts'], true) ? person_sources($table, array_column($rows, 'id')) : [];
        foreach ($rows as $row) {
            $key = implode('-', array_map(static fn (string $k): string => (string) $row[$k], $keys));
            $from0 = $row;
            person_source($sources[(int) $key] ?? '');
            foreach ($first[$key] ?? [] as $field => $u) {
                if (isset($fields[$field]) && md5((string) $row[$field]) === $u['new_hash']) {
                    $from0[$field] = $u['old_value'];
                }
            }
            $state['changed'] += (int) company_scan_row($table, $keys, $key, $row, company_names_fields($from0, $fields));
            if ($table === 'articles') {
                person_note_gaps($from0, (int) $key, person_source());
            }
            person_source('');
            $state['looked']++;
            $state['after'] = $key;
            if (microtime(true) >= $until) {
                break;
            }
        }
        if (count($rows) < 100 && ($rows === [] || $state['after'] === implode('-', array_map(static fn (string $k): string => (string) end($rows)[$k], $keys)))) {
            $state['table']++;
            $state['after'] = '';
        }
        set_pipeline_setting('company_scan', (string) json_encode($state));
    }
    if (!isset($names[$state['table']])) {
        $state['done'] = date('Y-m-d H:i:s');
        set_pipeline_setting('company_scan', (string) json_encode($state));
    }
    return $state;
}

/** Saves one changed row and keeps the old text, so it can be put back. */
function company_scan_row(string $table, array $keys, string $key, array $old, array $new): bool
{
    $changed = array_filter($new, static fn ($value, string $field): bool => $value !== $old[$field], ARRAY_FILTER_USE_BOTH);
    if (!$changed) {
        return false;
    }
    $pdo = db();
    $where = implode(' AND ', array_map(static fn (string $k): string => $k . ' = ' . (int) $old[$k], $keys));
    $pdo->beginTransaction();
    try {
        $keep = $pdo->prepare('INSERT INTO company_name_undo (tbl, row_key, field, old_value, new_hash) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE old_value = IF(new_hash = ?, old_value, VALUES(old_value)), new_hash = VALUES(new_hash)');
        $ok = true;
        foreach ($changed as $field => $value) {
            $keep->execute([$table, $key, $field, $old[$field], md5($value), md5($old[$field])]);
            // Only if nobody saved it in the meantime. updated_at stays: readers see no "updated" mark.
            $same = in_array($table, ['newsletter_issue_articles', 'ai_drafts', 'story_clusters'], true) ? '' : ', updated_at = updated_at';
            $save = $pdo->prepare("UPDATE {$table} SET {$field} = ?{$same} WHERE {$where} AND BINARY {$field} = ?");
            $save->execute([$value, $old[$field]]);
            $ok = $ok && $save->rowCount() === 1;
        }
        if (!$ok) {
            $pdo->rollBack();
            return false;
        }
        if ($table === 'ai_drafts') {
            company_rename_claims((int) $key, $old['draft_payload'], $changed['draft_payload']);
        }
        $pdo->commit();
        return true;
    } catch (Throwable $exception) {
        $pdo->rollBack();
        return false;
    }
}

/** The fact check quotes sentences; keep them the same as the new text, so 在稿件里找到它 still finds them. */
function company_rename_claims(int $draftId, string $oldJson, string $newJson): void
{
    $flat = static function (string $json): string {
        $text = '';
        $data = json_decode($json, true) ?: [];
        array_walk_recursive($data, static function ($v) use (&$text): void {
            $text .= is_string($v) ? $v . "\n" : '';
        });
        return $text;
    };
    $st = db()->prepare('SELECT flags FROM auto_reviews WHERE draft_id = ?');
    $st->execute([$draftId]);
    $flags = json_decode((string) $st->fetchColumn(), true);
    if (!is_array($flags) || !$flags) {
        return;
    }
    $old = $flat($oldJson);
    $new = $flat($newJson);
    $changed = false;
    foreach ($flags as $i => $flag) {
        $claim = is_array($flag) ? (string) ($flag['claim'] ?? '') : '';
        if ($claim === '' || mb_strlen($claim, 'UTF-8') > 400 || !str_contains($old, $claim) || str_contains($new, $claim)) {
            continue;
        }
        foreach ([$claim, (string) preg_replace('/ \([^()\n]*[A-Z]{1,5}(?:\.[AB])?\) ?/u', '', $claim)] as $try) {
        $loose = implode('(?: \([^()\n]{1,60}\) ?|, [A-Z.]{1,6})?', array_map(static fn (string $c): string => preg_quote($c, '/'), mb_str_split($try, 1, 'UTF-8')));
        if (preg_match('/' . $loose . '/u', $new, $m)) {
            $flags[$i]['claim'] = $m[0];
            $changed = true;
            break;
        }
        }
    }
    if ($changed) {
        db()->prepare('UPDATE auto_reviews SET flags = ?, updated_at = updated_at WHERE draft_id = ?')->execute([json_encode($flags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $draftId]);
    }
}

/** Put the older content back and stop adding names. Texts edited since then are left alone. */
function company_names_undo(int $seconds = 40): array
{
    set_pipeline_setting('company_names_off', '1');
    ensure_company_schema();
    $until = microtime(true) + $seconds;
    $tables = company_scan_tables();
    $done = 0;
    while (microtime(true) < $until) {
        $rows = db()->query('SELECT * FROM company_name_undo LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) {
            set_pipeline_setting('company_scan', '');
            return ['done' => true, 'restored' => $done];
        }
        foreach ($rows as $r) {
            if (isset($tables[$r['tbl']][1][$r['field']])) {
                $keys = explode(',', $tables[$r['tbl']][0]);
                $where = implode(' AND ', array_map(static fn (string $k, string $v): string => $k . ' = ' . (int) $v, $keys, explode('-', $r['row_key'])));
                $same = in_array($r['tbl'], ['newsletter_issue_articles', 'ai_drafts', 'story_clusters'], true) ? '' : ', updated_at = updated_at';
                $st = db()->prepare("UPDATE {$r['tbl']} SET {$r['field']} = ?{$same} WHERE {$where} AND MD5({$r['field']}) = ?");
                $st->execute([$r['old_value'], $r['new_hash']]);
                $done += $st->rowCount();
            }
            db()->prepare('DELETE FROM company_name_undo WHERE tbl = ? AND row_key = ? AND field = ?')->execute([$r['tbl'], $r['row_key'], $r['field']]);
        }
    }
    return ['done' => false, 'restored' => $done];
}

/* ── Companies that are not on the list yet ─────────────── */

/** lower-case listing name => code */
function company_listings(): array
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (file(__DIR__ . '/us_listings.txt', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            [$code, $name] = explode('|', $line, 2);
            $map[mb_strtolower($name, 'UTF-8')] = $code;
        }
    }
    return $map;
}

/** Names with an English name in brackets that is listed in the US, but without a code. */
function company_suggestions(array $payload): array
{
    $listings = company_listings();
    $known = array_merge(...array_column(company_index()['list'], 'codes'));
    $found = [];
    foreach (['title', 'dek', 'brief', 'why_it_matters', 'body'] as $field) {
        preg_match_all('/([\x{4e00}-\x{9fff}·]{2,10})\s?[（(]([A-Z][A-Za-z0-9 .&’\'-]{2,40})[)）]/u', draft_field_text($payload, $field), $hits, PREG_SET_ORDER);
        foreach ($hits as $hit) {
            $name = mb_strtolower(trim((string) preg_replace('/[ ,]+(?:inc|corp|corporation|company|co|ltd|limited|plc|holdings?|group)\.?$/i', '', $hit[2])), 'UTF-8');
            if ($name === 'nasdaq') {
                continue; // the index or the exchange, not the listed company
            }
            if (isset($listings[$name]) && !in_array($listings[$name], $known, true)) {
                $found[$name] = ['zh' => $hit[1], 'en' => $hit[2], 'code' => $listings[$name]];
            }
        }
    }
    return array_values($found);
}

/** '' when saved, else what is wrong. */
function company_add(string $zh, string $en, string $code): string
{
    $zh = trim($zh);
    $en = trim($en);
    $code = strtoupper(trim($code));
    if (!preg_match('/^[\p{Han}A-Za-z0-9·]{2,20}$/u', $zh) || !preg_match('/\p{Han}/u', $zh)) {
        return '请填写中文名称，2 到 20 个字，不要带标点。';
    }
    if (!preg_match('/^[\p{L}0-9 .&’\'!-]{2,50}$/u', $en)) {
        return '请填写英文名称。';
    }
    if ($code !== '' && !in_array($code, company_listings(), true)) {
        return '美股里没有找到代码 ' . $code . '。请核对；没有在美国上市就留空。';
    }
    if (isset(company_index()['zh'][$zh])) {
        return '「' . $zh . '」已经在名单里了。';
    }
    ensure_company_schema();
    db()->prepare('INSERT INTO company_names (zh, en, code) VALUES (?, ?, ?)')->execute([$zh, $en, $code]);
    company_index(true);
    return '';
}
