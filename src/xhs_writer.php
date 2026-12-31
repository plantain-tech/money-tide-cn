<?php

declare(strict_types=1);

/**
 * 小红书 notes: three opening ideas and a note in a friendly voice for every article that may
 * go there, then a check against 小红书's rules. The hourly job prepares them; an editor picks
 * an opening, puts in their own story and publishes by hand.
 *
 * 社区规范 4.1.4 bans notes without real experience, and in 2026 they removed 38,000 notes with
 * experiences made up by AI. So the AI never tells a story as if it were the editor's: it leaves
 * a blank (【你…】), and the file can't be downloaded while one is left.
 */

/** A part only the editor can fill in. The browser uses the same pattern. */
const XHS_BLANK = '【你[^】]*】';

/** What each note is checked against, in the editor's words. */
const XHS_RULES = [
    '没有网址、微信号等联系方式（社区规范 3.2）',
    '没有编造的亲身经历（社区规范 4.1.4）',
    '标题不夸张，和正文说的是一件事（社区规范 4.1.3）',
    '没有荐股、涨跌预测和收益承诺',
    '不像移民中介、卖房或代办广告',
    '没有时政评论，没有制造对立',
    '数字、日期和条件与原文一致',
];

function ensure_xhs_notes_schema(): void
{
    static $done = false;
    if (!$done && ($pdo = db()) instanceof PDO) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS article_xhs_notes (
            article_id INT UNSIGNED PRIMARY KEY,
            source_hash CHAR(32) NOT NULL DEFAULT '',
            note MEDIUMTEXT NULL,
            flags MEDIUMTEXT NULL,
            tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $done = true;
    }
}

/** Changes when the article itself is corrected, not when a date in it passes. */
function xhs_hash(array $plain): string
{
    return $plain['hash'] ?? md5($plain['title'] . "\n" . $plain['text']);
}

/**
 * What was prepared for this version of the article: ['note' => ?array, 'flags' => ?array, 'tries' => int].
 * A note an editor worked on stays when the article changes; 'stale' says to read it again.
 */
function xhs_prepared(int $articleId, array $plain): array
{
    $none = ['note' => null, 'flags' => null, 'tries' => 0];
    try {
        ensure_xhs_notes_schema();
        $row = db()->query('SELECT * FROM article_xhs_notes WHERE article_id = ' . $articleId)->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $exception) {
        return $none;
    }
    $note = json_decode((string) ($row['note'] ?? ''), true);
    $same = $row && $row['source_hash'] === xhs_hash($plain);
    if (!$row || (!$same && empty($note['edited']))) {
        return $none; // nothing yet, or the article was corrected since
    }
    $flags = json_decode((string) $row['flags'], true);
    return ['note' => is_array($note) ? $note : null, 'flags' => is_array($flags) ? $flags : null, 'tries' => (int) $row['tries']] + ($same ? [] : ['stale' => true]);
}

function xhs_prepared_save(int $articleId, array $plain, array $state): void
{
    db_live(); // the AI may have outlasted the connection
    ensure_xhs_notes_schema();
    $json = static fn (?array $v): ?string => $v === null ? null : (string) json_encode($v, JSON_UNESCAPED_UNICODE);
    db()->prepare('REPLACE INTO article_xhs_notes (article_id, source_hash, note, flags, tries) VALUES (?, ?, ?, ?, ?)')
        ->execute([$articleId, xhs_hash($plain), $json($state['note']), $json($state['flags']), min(200, $state['tries'])]);
}

/** Keep what the editor has on the page, so it is there in any browser and the hourly job leaves it alone. */
function xhs_save_edits(int $articleId, array $plain, array $edits): array
{
    $state = xhs_prepared($articleId, $plain);
    $note = $state['note'] ?? ['openings' => [], 'titles' => [], 'why' => ''];
    $changed = ($note['text'] ?? '') !== $edits['text'];
    $state['note'] = ['title' => $edits['title'], 'intro' => $edits['intro'], 'text' => $edits['text'], 'edited' => true, 'quick' => false, 'stamp' => bin2hex(random_bytes(6))] + $note;
    xhs_prepared_save($articleId, $plain, $state);
    return ['ok' => true, 'stamp' => $state['note']['stamp'], 'changed' => $changed];
}

/** Sentences that claim something happened to the writer. Only an editor can say those; blanks don't count. */
function xhs_invented(string $text): string
{
    $text = (string) preg_replace('/' . XHS_BLANK . '/u', '', $text);
    $claim = '我(?:自己|们|也|就|是|曾经|曾|还)*(?:刚来|刚到|刚搬|来美国|来加拿大|当年|当初|去年|前年|上个月|上周|前几天|昨天|试过|办过|交过|申请过|报过|买过|租过|遇到过|吃过|住在|搬到|搬来|收到|排队|打过|打了|踩过|差点)'
        . '|我(?:的|有个|有一个|有位|有一位|一个|一位)?(?:朋友|同事|邻居|同学|室友|客户|家人|老公|老婆|先生|太太|爸|妈|父母|孩子|女儿|儿子)'
        . '|(?:身边|周围)(?:的|有|有个|有位|不少|很多|好几个|一个|几个)*(?:朋友|同事|邻居|同学|家庭|人)|亲测|亲身|本人经历';
    return preg_match('/' . $claim . '/u', $text, $m) ? $m[0] : '';
}

/** Numbers that the source doesn't have. List numbers and small counts (3类) are fine. */
function xhs_new_numbers(string $text, string $source): array
{
    $numbers = static function (string $s): array {
        $s = (string) preg_replace('/^\s*\d{1,2}[.、）)]\s*/mu', '', $s);
        preg_match_all('/(\d[\d,]*(?:\.\d+)?)\s*(%|％|元|美元|加元|万|亿|年|月|日|号|天|岁|小时)?/u', $s, $all, PREG_SET_ORDER);
        $found = [];
        foreach ($all as $m) {
            $n = str_replace(',', '', $m[1]);
            $found[str_contains($n, '.') ? rtrim(rtrim($n, '0'), '.') : (ltrim($n, '0') ?: '0')] = $m[2] ?? '';
        }
        return $found;
    };
    $known = $numbers($source);
    $new = [];
    foreach ($numbers($text) as $n => $unit) {
        if (!isset($known[$n]) && !((float) $n <= 10 && $unit === '')) {
            $new[] = $n . $unit;
        }
    }
    return $new;
}

/** @return array{ok:bool,payload?:array,message?:string} */
function xhs_ask(string $prompt, array $keys, string $tier, string $job): array
{
    $provider = ai_provider_status();
    if (!$provider['ready'] || !ai_usage_allowed()) {
        return ['ok' => false, 'message' => $provider['ready'] ? '今天的免费 AI 额度用完了，明天会自动补上，也可以自己写。' : (string) $provider['message']];
    }
    // A page can't wait for the strong models; the hourly job writes such a note again with them.
    ai_task_tier(PHP_SAPI === 'cli' ? $tier : 'light');
    $response = call_simple_json_api($prompt, $keys);
    db_live();
    log_ai_usage($provider['provider'], $provider['model'], $job, strlen($prompt), $response['ok'] ? 'ok' : 'error', $response['ok'] ? '' : (string) ($response['message'] ?? ''));
    return $response['ok'] ? $response : ['ok' => false, 'message' => 'AI 现在很忙，请过一会儿再试。'];
}

const XHS_OPENING_RULES = "写 3 个开场白，每个 40 到 100 个字，用「我」的口吻，像跟朋友说话，说完自然接到正文。三个角度各写一个，按这个顺序：\n"
    . "1. 整理这篇时最想提醒大家的一点。\n"
    . "2. 从读者会遇到的情形说起，问一个具体的问题。\n"
    . "3. 从自己的经历说起。你不知道编辑的经历，所以经历部分必须留空，写成【你……】这样的提示，让编辑填。例如：【你自己或家人办这件事时遇到了什么】。\n"
    . "前两个不能写任何个人经历。绝对不要编造「我朋友」「我去年」「亲测」「身边很多人」这类内容。";

/** Keep the openings that are safe to offer; at most three. */
function xhs_good_openings(mixed $openings, string $source): array
{
    $good = [];
    foreach (is_array($openings) ? $openings : [] as $opening) {
        $opening = is_string($opening) ? trim((string) preg_replace('/\s*\R\s*/u', '', xhs_clean($opening))) : '';
        $length = mb_strlen($opening, 'UTF-8');
        if ($length >= 15 && $length <= 200 && xhs_invented($opening) === '' && !xhs_new_numbers($opening, $source) && !xhs_pattern_hits($opening)) {
            $good[$opening] = $opening;
        }
    }
    return array_slice(array_values($good), 0, 3);
}

/** The fixed patterns of xhs_checks() on the server; only the ones that must be changed. */
function xhs_pattern_hits(string $text): array
{
    $hits = [];
    foreach (xhs_checks() as $check) {
        if ($check['level'] === 'high' && $check['find'] !== XHS_BLANK && preg_match('~' . $check['find'] . '~u', $text, $m)) {
            $hits[] = $m[0];
        }
    }
    return $hits;
}

/** Three new openings for the text as the editor has it now. */
function xhs_openings(string $title, string $text): array
{
    $source = $title . "\n" . $text;
    $answer = xhs_ask("你帮小红书账号「钱潮」的编辑想开场白，编辑会自己改过再发。\n" . XHS_OPENING_RULES
        . "\n只用下面笔记里的事实和数字。不夸张，不用 emoji，不提网址和其他平台，不叫人私信或关注。\n\n标题：" . $title . "\n正文：\n" . mb_substr($text, 0, 4000, 'UTF-8')
        . "\n\n严格按 JSON 返回：{\"openings\": [\"…\", \"…\", \"…\"]}。", ['openings'], 'light', 'xiaohongshu-opening');
    if (!$answer['ok']) {
        return $answer;
    }
    $openings = xhs_good_openings($answer['payload']['openings'], $source);
    return $openings ? ['ok' => true, 'openings' => $openings] : ['ok' => false, 'message' => '这次写得不合适，请再试一次。'];
}

/** Write the openings and the note for one article. $plain = xhs_note() of the article. */
function xhs_write(array $plain, string $topic): array
{
    $end = xhs_closing_line();
    $source = trim(str_replace($end, '', $plain['text']));
    $answer = xhs_ask("你帮小红书账号「钱潮」的编辑，把一篇生活指南改成一条小红书笔记。编辑会自己改过再发。\n\n"
        . "一、" . XHS_OPENING_RULES . "\n\n"
        . "二、写笔记正文，300 到 700 个字，像一个细心的人把自己查到的要点记下来分享给大家，不像新闻稿或分析报告：\n"
        . "- 用「你」称呼读者，句子短，说大白话。不写「值得关注」「至关重要」「对于……而言」这类套话。\n"
        . "- 先说这事跟谁有关、哪天开始，再说怎么做，最后提醒容易弄错的地方。\n"
        . "- 小标题单独一行，以「## 」开头，2 到 4 个，口语一点，例如「## 先看你是不是这类人」。步骤用 1. 2. 3. 分行写。\n"
        . "- 不写宏观经济、市场走势、行业影响和投资分析。\n"
        . "- 只能用原文的事实。数字、日期、金额、条件和适用地区照抄，不能改，不能补充你知道的其他信息。原文没有写清楚的，请读者到官方网站核对。\n"
        . "- 外国机构第一次出现时写中文名，可以带英文缩写。\n"
        . "- 正文里不写任何个人经历，不写免责声明，不重复开场白。\n\n"
        . "三、写 3 个标题，每个 10 到 18 个字，意思完整，角度不同，不夸张。\n\n"
        . "全部内容都不能有：网址、微信号、其他平台的名字、叫人私信或关注、荐股、涨跌预测、收益承诺、代办移民或卖房广告的说法、时政评论、emoji。\n\n"
        . '类别：' . (XHS_TOPICS[$topic]['label'] ?? '日常生活') . "\n原文标题：" . $plain['title'] . "\n原文：\n" . mb_substr($source, 0, 6000, 'UTF-8')
        . "\n\n严格按 JSON 返回：{\"openings\": [\"…\", \"…\", \"…\"], \"text\": \"正文，用 \\n 换行\", \"titles\": [\"…\", \"…\", \"…\"]}。",
        ['openings', 'text'], 'heavy', 'xiaohongshu-note');
    if (!$answer['ok']) {
        return $answer;
    }
    $all = $plain['title'] . "\n" . $source;
    $payload = $answer['payload'];
    $text = is_string($payload['text']) ? xhs_clean(str_replace(["\r\n", '\n'], "\n", $payload['text'])) : '';
    $text = trim((string) preg_replace('/\n+/u', "\n\n", $text));
    $why = match (true) {
        mb_strlen($text, 'UTF-8') < 120 => '太短',
        ($hit = xhs_invented($text)) !== '' => '写了编造的经历（' . $hit . '）',
        ($new = xhs_new_numbers($text, $all)) !== [] => '出现原文没有的数字（' . implode('、', array_slice($new, 0, 3)) . '）',
        ($hits = xhs_pattern_hits($text)) !== [] => '有小红书不允许的说法（' . $hits[0] . '）',
        default => '',
    };
    $openings = xhs_good_openings($payload['openings'], $all);
    if ($why !== '' && !$openings) {
        return ['ok' => false, 'message' => '这次写得不合适：' . $why . '。请再试一次。'];
    }
    $titles = [];
    foreach (is_array($payload['titles'] ?? null) ? $payload['titles'] : [] as $title) {
        $title = is_string($title) ? trim(xhs_clean($title), " \t\n\r\"'") : '';
        if ($title !== '' && mb_strlen($title, 'UTF-8') <= XHS_TITLE_MAX && !xhs_new_numbers($title, $all) && !xhs_pattern_hits($title)) {
            $titles[$title] = $title;
        }
    }
    return ['ok' => true, 'note' => [
        'openings' => $openings,
        'text' => $why === '' ? $text . "\n\n" . $end : '',
        'why' => $why,
        'titles' => array_slice(array_values($titles), 0, 3),
        'quick' => PHP_SAPI !== 'cli',
        'stamp' => bin2hex(random_bytes(6)),
    ]];
}

/**
 * Read a finished note as 小红书's reviewer would. Only problems that quote the note count.
 * @return array{ok:bool,flags?:list<array{quote:string,why:string,level:string}>,message?:string}
 */
function xhs_review(string $title, string $text, string $source): array
{
    $answer = xhs_ask("你是小红书的内容审核员，也懂北美生活。请检查下面这条笔记，它由编辑手动发布，发布时会声明含 AI 内容。\n逐条对照：\n- "
        . implode("\n- ", XHS_RULES)
        . "\n- 读起来像真人写的生活提醒，不像财经分析、新闻稿或营销号\n\n"
        . "只报告真正的问题，没有就返回空数组。正常提到政府机构、费用、日期和办事步骤，都不算问题。编辑写自己的经历是允许的；【你……】是留给编辑填的空，不算问题。文末的声明是固定的，不用管。\n"
        . "每个问题：quote 是笔记里有问题的原话（一字不差，不超过 40 字）；why 用一两句大白话说明问题和怎么改；level 是 high（不改会违规或误导人）或 medium（建议改）。\n\n"
        . "【笔记标题】\n" . $title . "\n\n【笔记正文】\n" . mb_substr($text, 0, 6000, 'UTF-8') . "\n\n【原文，用来核对事实】\n" . mb_substr($source, 0, 6000, 'UTF-8')
        . "\n\n严格按 JSON 返回：{\"problems\": [{\"quote\": \"…\", \"why\": \"…\", \"level\": \"high\"}]}。", ['problems'], 'judge', 'xiaohongshu-check');
    if (!$answer['ok']) {
        return $answer;
    }
    $flags = [];
    foreach (is_array($answer['payload']['problems']) ? $answer['payload']['problems'] : [] as $problem) {
        $quote = is_array($problem) && is_string($problem['quote'] ?? null) ? trim($problem['quote']) : '';
        $why = is_array($problem) && is_string($problem['why'] ?? null) ? trim($problem['why']) : '';
        if ($quote !== '' && $why !== '' && str_contains($title . "\n" . $text, $quote)) {
            $flags[$quote] ??= ['quote' => $quote, 'why' => mb_substr($why, 0, 160, 'UTF-8'), 'level' => ($problem['level'] ?? '') === 'high' ? 'high' : 'medium'];
        }
    }
    return ['ok' => true, 'flags' => array_slice(array_values($flags), 0, 8)];
}

/** What to show and check: the friendly note if there is one, else the article's own text. */
function xhs_note_text(array $plain, ?array $note): string
{
    return ($note['text'] ?? '') !== '' ? $note['text'] : $plain['text'];
}

/** Do the next missing step for one article: write, then check. Returns the new state plus 'message' when it failed. */
function xhs_prepare(int $articleId, array $plain, string $topic, bool $again = false): array
{
    $state = xhs_prepared($articleId, $plain);
    $message = '';
    if ($again || $state['note'] === null) {
        $made = xhs_write($plain, $topic);
        db_live();
        $now = xhs_prepared($articleId, $plain);
        if (PHP_SAPI === 'cli' && !empty($now['note']['edited'])) {
            return $now + ['message' => '']; // an editor started on it while the AI was writing
        }
        $keep = $made['ok'] && $made['note']['text'] === '' && ($state['note']['text'] ?? '') !== ''; // never swap a good note for none
        $state = $made['ok'] && !$keep ? ['note' => $made['note'], 'flags' => null, 'tries' => 0] : ['tries' => $state['tries'] + 1] + $state;
        $message = $made['ok'] ? ($keep ? '这次写得不如上一版，已保留上一版。' : '') : $made['message'];
    } elseif ($state['flags'] === null) {
        $review = xhs_review($plain['title'], xhs_note_text($plain, $state['note']), $plain['text']);
        db_live();
        $state = xhs_prepared($articleId, $plain); // the editor may have saved while the AI was reading
        $state = $review['ok'] ? ['flags' => $review['flags'], 'tries' => 0] + $state : ['tries' => $state['tries'] + 1] + $state;
        $message = $review['message'] ?? '';
    }
    xhs_prepared_save($articleId, $plain, $state);
    return $state + ['message' => $message];
}

/** For the hourly job: prepare what an editor may post soon. '' when there was nothing to do. */
function xhs_prepare_work(int $max = 3, int $maxSeconds = 600): string
{
    if (!ai_provider_status()['ready'] || !ai_usage_allowed()) {
        return '';
    }
    $ids = array_keys(array_filter(xhs_topics(), static fn (array $x): bool => $x['topic'] !== ''));
    if (!$ids) {
        return '';
    }
    ensure_social_posts_schema();
    $rows = db()->query('SELECT a.id FROM articles a LEFT JOIN social_posts s ON s.article_id = a.id AND s.channel = \'xiaohongshu\' AND s.status = \'posted\'
        WHERE a.id IN (' . implode(',', $ids) . ') AND s.article_id IS NULL AND a.published_at > DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY a.published_at DESC LIMIT 40')->fetchAll(PDO::FETCH_COLUMN);
    $started = time();
    $ready = $failed = 0;
    foreach ($rows as $id) {
        if ($ready + $failed >= $max || time() - $started > $maxSeconds) {
            break;
        }
        $article = admin_article_by_id((int) $id);
        if (!$article) {
            continue;
        }
        $topic = xhs_topic((int) $id);
        $plain = xhs_note($article, [], $topic);
        $state = xhs_prepared((int) $id, $plain);
        $did = false;
        if (!empty($state['note']['quick']) && $state['tries'] < 3) {
            $did = true;
            $state = xhs_prepare((int) $id, $plain, $topic, true);
        }
        while (($state['note'] === null || $state['flags'] === null) && $state['tries'] < 3) {
            $did = true;
            $state = xhs_prepare((int) $id, $plain, $topic);
            if ($state['message'] !== '') {
                break; // next hour
            }
        }
        $ready += (int) ($did && $state['flags'] !== null);
        $failed += (int) ($did && $state['flags'] === null);
    }
    return $ready + $failed > 0 ? '小红书笔记：准备好 ' . $ready . ' 篇' . ($failed > 0 ? '，' . $failed . ' 篇下次再试' : '') . '。' : '';
}

/** Marks for the article list: id => 'posted' | 'ready'. */
function xhs_states(): array
{
    static $states = null;
    if ($states === null) {
        $states = [];
        try {
            ensure_xhs_notes_schema();
            ensure_social_posts_schema();
            foreach (db()->query('SELECT article_id FROM article_xhs_notes WHERE note IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $states[(int) $id] = 'ready';
            }
            foreach (db()->query("SELECT article_id FROM social_posts WHERE channel = 'xiaohongshu' AND status = 'posted'")->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $states[(int) $id] = 'posted';
            }
        } catch (Throwable $exception) {
            // The list works without these marks.
        }
    }
    return $states;
}
