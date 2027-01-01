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
const COMPANY_ONLY = ['美国银行' => '(?:(?<=大通、|花旗、|高盛、|士丹利、|大通和|花旗和|大通与|花旗与)美国银行|美国银行(?=公司|集团|证券|美林|分析师|策略师|经济学家|首席|研究|预计|预测|认为|指出|上调|下调|\s?CEO|\s?[（(]Bank))(?!业|家)'];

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
    return $index = ['list' => $list, 'en' => $names, 'zh' => $zh, 'latin' => $latin, 'pattern' => $pattern,
        'version' => substr(md5($raw . json_encode($custom) . 'v1'), 0, 10)];
}

function company_names_on(): bool
{
    return pipeline_setting('company_names_off', '') !== '1';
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
    $first = mb_strtolower(explode(' ', $company['en'])[0], 'UTF-8');
    foreach (array_merge([$first], array_map('mb_strtolower', $company['latin'])) as $known) {
        if (str_starts_with(mb_strtolower($inner, 'UTF-8'), $known) && preg_match('/^[\x20-\x7Eéèü’]+$/u', $inner)) {
            return $code === '' ? null : ($head ? $code : $inner . ', ' . $code);
        }
    }
    return null;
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
    $fruit = preg_match('/水果|果农|果园|种植|农产品/u', $text) === 1;
    $forest = preg_match('/雨林|巴西|原住民|森林/u', $text) === 1;
    $before = $seen;
    $new = preg_replace_callback($index['pattern'], static function (array $m) use ($index, $head, $fruit, $forest, &$seen): string {
        $zh = ($m['zh'] ?? '') !== '';
        if (!$zh && ($m['latin'] ?? '') === '') {
            // Another Chinese spelling, but the English name says who it is: 好事多 (Costco)
            $inner = mb_strtolower(trim((string) preg_replace('/^\s?[（(]|[)）]$/u', '', $m['paren'] ?? '')), 'UTF-8');
            $i = $index['en'][$inner] ?? null;
            if ($i === null || isset($seen[$i]) || $index['list'][$i]['codes'] === []) {
                return $m[0];
            }
            $seen[$i] = true;
            return ' (' . company_note($index['list'][$i], $m['paren'], $head, false) . ")\x01";
        }
        $i = $zh ? $index['zh'][$m['zh']] : $index['latin'][$m['latin']];
        if (isset($seen[$i]) || ($fruit && $m['zh'] === '苹果') || ($forest && $m['zh'] === '亚马逊')) {
            return $m[0];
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
            // Some other remark in brackets: it stays, the name goes before it.
            $add = company_note($index['list'][$i], '', $head, !$zh);
            return $add === null ? $m[0] : $word . ' (' . $add . ')' . $note;
        }
        return $add === null ? $m[0] : $word . ' (' . $add . ')' . "\x01" . ($note === '' ? $gap : '');
    }, $text);
    if (!is_string($new)) {
        $seen = $before;
        return $text;
    }
    // A space after the bracket, except before punctuation or at the end.
    $new = (string) preg_replace(['/\x01\s?(?=[\x{4e00}-\x{9fff}A-Za-z0-9])/u', '/\x01/'], [' ', ''], $new);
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
    foreach ($fields as $field => $how) {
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
        foreach ($rows as $row) {
            $key = implode('-', array_map(static fn (string $k): string => (string) $row[$k], $keys));
            $state['changed'] += (int) company_scan_row($table, $keys, $key, $row, company_names_fields($row, $fields));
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
        $loose = implode('(?: \([^()\n]{1,60}\) ?|, [A-Z.]{1,6})?', array_map(static fn (string $c): string => preg_quote($c, '/'), mb_str_split($claim, 1, 'UTF-8')));
        if (preg_match('/' . $loose . '/u', $new, $m)) {
            $flags[$i]['claim'] = $m[0];
            $changed = true;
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
