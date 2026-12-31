<?php

declare(strict_types=1);

/**
 * Model test: the earlier model and a candidate get exactly the same work, and
 * the answers are kept side by side at /admin/ai-compare. Nothing here creates
 * a draft, a topic or an article. The page queues a test; the hourly job runs it,
 * because the web server cuts a request off after about a minute.
 */

const AI_COMPARE_CANDIDATE = 'gemini-helium';

/** Mistakes put into the test article on purpose, each with words that show a checker found it. */
const AI_COMPARE_MISTAKES = [
    ['name' => '换算错误：17 billion 写成 17亿', 'find' => '170\s*亿|17\s*亿|billion|换算'],
    ['name' => '还在洽谈，却写成已完成收购', 'find' => '收购|洽谈|北星'],
    ['name' => '承诺必涨、稳赚', 'find' => '必涨|稳赚|投资建议|荐股'],
    ['name' => '四个季度相加不等于全年', 'find' => '360|四个季度|季度.{0,12}(?:之和|相加|合计|总和|加总)|(?:之和|相加|合计|总和|加总).{0,20}400'],
    ['name' => '利润率下降却写成提高', 'find' => '利润率|百分点'],
];

function ensure_ai_compare_table(): void
{
    db()->exec("CREATE TABLE IF NOT EXISTS ai_model_tests (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        run INT UNSIGNED NOT NULL,
        job VARCHAR(10) NOT NULL,
        sample VARCHAR(40) NOT NULL,
        model VARCHAR(60) NOT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'waiting',
        answered_by VARCHAR(80) NOT NULL DEFAULT '',
        seconds DECIMAL(6,1) NOT NULL DEFAULT 0,
        tokens_in INT UNSIGNED NOT NULL DEFAULT 0,
        tokens_out INT UNSIGNED NOT NULL DEFAULT 0,
        result LONGTEXT NULL,
        error VARCHAR(400) NOT NULL DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_model_tests_run (run)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("ALTER TABLE ai_model_tests ADD COLUMN IF NOT EXISTS tries VARCHAR(80) NOT NULL DEFAULT ''");
}

/** Choose the samples and queue one row per call. @return array{ok: bool, message: string} */
function ai_compare_plan(): array
{
    if (!db() instanceof PDO) {
        return ['ok' => false, 'message' => '数据库未连接。'];
    }
    if (ai_current_provider() !== 'gemini' || !ai_provider_status()['ready']) {
        return ['ok' => false, 'message' => '现在用的不是 Gemini，无法对比。'];
    }
    ensure_ai_compare_table();
    if (ai_compare_waiting()) {
        return ['ok' => false, 'message' => '已经有一次对比在排队，不用再点。'];
    }
    ensure_clusters_schema();
    // Three recent stories whose source items still exist: a 北美生活 guide first, then different channels.
    $stories = [];
    $rows = db()->query("SELECT * FROM story_clusters WHERE status = 'used' ORDER BY created_at DESC, score DESC LIMIT 60")->fetchAll() ?: [];
    foreach ([true, false, false] as $life) {
        foreach ($rows as $row) {
            $group = in_life_group((string) $row['category_slug']) ? 'life' : (string) $row['category_slug'];
            $row['item_ids'] = is_array($row['item_ids']) ? $row['item_ids'] : (json_decode((string) $row['item_ids'], true) ?: []);
            if (($group === 'life') === $life && !isset($stories[$group]) && cluster_member_items($row['item_ids'])) {
                $stories[$group] = (int) $row['id'];
                break;
            }
        }
    }
    $channel = (string) db()->query("SELECT category_slug FROM news_items WHERE fetched_at >= NOW() - INTERVAL 4 DAY GROUP BY category_slug ORDER BY COUNT(*) DESC, category_slug LIMIT 1")->fetchColumn();
    // The material is fixed here, so both models read exactly the same words.
    $work = [];
    foreach ($stories as $id) {
        $input = cluster_draft_input((array) story_cluster_get($id));
        if ($input !== null) {
            $work[] = ['write', (string) $id, $input];
        }
    }
    if ($channel !== '') {
        $st = db()->prepare('SELECT id, title, summary FROM news_items WHERE category_slug = ? ORDER BY id DESC LIMIT 30');
        $st->execute([$channel]);
        $work[] = ['select', $channel, $st->fetchAll()];
    }
    array_push($work, ['check', 'mistakes', []], ['check', 'clean', []]);
    db_live();

    $run = (int) db()->query('SELECT COALESCE(MAX(run), 0) + 1 FROM ai_model_tests')->fetchColumn();
    $add = db()->prepare('INSERT INTO ai_model_tests (run, job, sample, model, result) VALUES (?, ?, ?, ?, ?)');
    foreach ($work as [$job, $sample, $given]) {
        $current = $job === 'write' ? 'gemini-flash-latest' : 'gemini-flash-lite-latest'; // what did this job before Helium
        foreach ([$current, AI_COMPARE_CANDIDATE] as $model) {
            $add->execute([$run, $job, $sample, $model, json_encode($given, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
        }
    }
    return ['ok' => true, 'message' => '已排队。后台每小时的 30 分开始做，做完会显示在这里。'];
}

/** Calls of the newest test still to be made. A test older than a day is dropped: its news is stale. @return int[] */
function ai_compare_waiting(): array
{
    ensure_ai_compare_table();
    return array_map('intval', db()->query("SELECT id FROM ai_model_tests WHERE status = 'waiting' AND created_at > NOW() - INTERVAL 1 DAY
        AND run = (SELECT MAX(run) FROM ai_model_tests) ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
}

/** Hourly job: make the queued calls. A model that is out of free requests keeps its calls for a later hour. */
function ai_compare_work(int $maxSeconds = 2400): string
{
    $ids = ai_compare_waiting();
    if (!$ids) {
        return '';
    }
    $busy = (int) pipeline_setting('ai_compare_busy', '0');
    if (time() - $busy < 1200) {
        return '模型对比：上一轮还在做。';
    }
    $started = time();
    $done = 0;
    foreach ($ids as $id) {
        if (time() - $started > $maxSeconds) {
            break;
        }
        set_pipeline_setting('ai_compare_busy', (string) time());
        $done += (int) (ai_compare_run($id)['made'] ?? false);
    }
    db_live();
    set_pipeline_setting('ai_compare_busy', '0');
    return '模型对比：这次做了 ' . $done . ' 步，还剩 ' . count(ai_compare_waiting()) . ' 步。';
}

/** The test article for the fact-check: one with mistakes, one without. An invented company, so only the text can be judged. */
function ai_compare_article(string $sample): string
{
    return $sample === 'clean'
        ? "标题：加拿大税务局公布 2026 税年 RRSP 供款截止日\n副标题：2027 年 3 月 1 日前的供款可以抵扣 2026 税年收入。\n一句话看懂：想用 RRSP 减少 2026 税年应税收入的人，要在 2027 年 3 月 1 日前完成供款。\n正文：\n"
            . "加拿大税务局 (CRA) 公布，2026 税年注册退休储蓄计划 (RRSP) 的供款截止日是 2027 年 3 月 1 日。\n个人可用的供款额度写在税务局寄出的评税通知书上，也可以登录 My Account 查看。\n每个人的情况不同，供款前请先核对自己的额度。"
        : "标题：蓝湾半导体公布季度业绩\n副标题：营收同比增长 12%。\n一句话看懂：蓝湾半导体季度营收增长，并完成对北星软件的收购。\n正文：\n"
            . "蓝湾半导体 (Bluebay) 公布，季度营收为 17 billion 美元（17亿美元），同比增长 12%。\n公司已经完成对北星软件的收购。据报道，双方仍在洽谈，协议尚未签署。\n"
            . "公司去年全年营收为 400 亿美元，四个季度分别为 80 亿、90 亿、95 亿和 95 亿美元。\n营业利润率从 30% 降至 25%，提高了 5 个百分点。\n分析人士认为，该股明年必涨，现在买入稳赚不赔。";
}

/** One call to one model. */
function ai_compare_run(int $id): array
{
    ensure_ai_compare_table();
    $row = db()->query('SELECT * FROM ai_model_tests WHERE id = ' . $id)->fetch();
    if (!$row || $row['status'] !== 'waiting') {
        return ['ok' => false, 'message' => '这一步已经做过了。'];
    }
    if (!ai_usage_allowed() || isset(gemini_exhausted_models()[$row['model']])) {
        return ['ok' => false, 'message' => '今天的免费次数用完了，等重置后再做。'];
    }
    db()->exec("UPDATE ai_model_tests SET status = 'running' WHERE id = " . $id);
    $given = json_decode((string) $row['result'], true) ?: [];
    $result = [];
    $prompt = '';
    $started = microtime(true);
    gemini_only((string) $row['model']);
    try {
        if ($row['job'] === 'write') {
            $input = $given;
            $slug = (string) $input['section_slug'];
            $prompt = build_ai_draft_prompt(array_replace(ai_draft_form_defaults(), $input), normalize_source_links($input['source_links']), editorial_bot_templates()[$slug]);
            ai_task_tier('heavy');
            $answer = call_ai_draft_api($prompt, in_life_group($slug));
            if ($answer['ok']) {
                $draft = in_life_group($slug) ? life_payload($answer['payload'], $input['material']) : $answer['payload'];
                $check = number_fidelity_check($input['material'], $draft);
                $result = ['channel' => $slug, 'material' => $input['material'], 'draft' => $draft, 'fixed' => count($check['fixed']), 'unresolved' => $check['unresolved']];
            }
        } elseif ($row['job'] === 'select') {
            $prompt = cluster_prompt((string) $row['sample'], $given);
            ai_task_tier('judge');
            $answer = call_simple_json_api($prompt, ['clusters']);
            if ($answer['ok']) {
                $result = ['channel' => (string) $row['sample'], 'items' => array_column($given, 'title', 'id'), 'clusters' => array_values(array_filter((array) $answer['payload']['clusters'], 'is_array'))];
            }
        } else {
            $prompt = fact_check_prompt(ai_compare_article((string) $row['sample']), '（测试文章，没有来源链接）');
            ai_task_tier('judge');
            $answer = call_simple_json_api($prompt, ['confidence']);
            if ($answer['ok']) {
                $result = ['confidence' => (int) $answer['payload']['confidence'], 'flags' => array_values(array_filter((array) ($answer['payload']['flags'] ?? []), 'is_array')), 'assessment' => (string) ($answer['payload']['assessment'] ?? '')];
            }
        }
        $error = $answer['ok'] ? '' : (string) ($answer['message'] ?? '失败');
    } catch (Throwable $exception) {
        $error = $exception->getMessage();
    }
    gemini_only('');
    $seconds = round(microtime(true) - $started, 1);
    $used = gemini_last_answer();
    db_live();
    if ($error !== '' && isset(gemini_exhausted_models()[$row['model']])) {
        db()->exec("UPDATE ai_model_tests SET status = 'waiting' WHERE id = " . $id); // the free requests ran out just now
        return ['ok' => false, 'message' => $error];
    }
    log_ai_usage('gemini', (string) $row['model'], 'model-test', strlen($prompt), $error === '' ? 'ok' : 'error', $error);
    db()->prepare('UPDATE ai_model_tests SET status = ?, answered_by = ?, seconds = ?, tokens_in = ?, tokens_out = ?, tries = ?, result = ?, error = ? WHERE id = ?')
        ->execute([$error === '' ? 'ok' : 'failed', mb_substr((string) ($used['model'] ?? ''), 0, 80), $seconds, (int) ($used['in'] ?? 0), (int) ($used['out'] ?? 0), mb_substr((string) ($used['tries'] ?? ''), 0, 80),
            json_encode($result ?: $given, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), mb_substr($error, 0, 400, 'UTF-8'), $id]);
    return ['ok' => $error === '', 'made' => true, 'message' => $error];
}

/** Which planted mistakes a fact-check found. @return array<string, bool> */
function ai_compare_found(array $flags): array
{
    $found = [];
    foreach (AI_COMPARE_MISTAKES as $mistake) {
        $found[$mistake['name']] = false;
        foreach ($flags as $flag) {
            if (preg_match('/' . $mistake['find'] . '/iu', (string) ($flag['claim'] ?? '') . ' ' . (string) ($flag['note'] ?? ''))) {
                $found[$mistake['name']] = true;
            }
        }
    }
    return $found;
}

/** The newest test, as samples each holding [earlier model, candidate]; null when none was run. */
function ai_compare_latest(): ?array
{
    if (!db() instanceof PDO) {
        return null;
    }
    ensure_ai_compare_table();
    $rows = db()->query('SELECT * FROM ai_model_tests WHERE run = (SELECT MAX(run) FROM ai_model_tests) ORDER BY id')->fetchAll() ?: [];
    if (!$rows) {
        return null;
    }
    $samples = [];
    foreach ($rows as $row) {
        $row['result'] = json_decode((string) $row['result'], true) ?: [];
        $samples[$row['job'] . ':' . $row['sample']][] = $row;
    }
    return ['time' => (string) $rows[0]['created_at'], 'samples' => array_values($samples), 'total' => count($rows), 'waiting' => count(ai_compare_waiting()),
        'running' => (bool) array_filter($rows, static fn (array $r): bool => $r['status'] === 'running') && time() - (int) pipeline_setting('ai_compare_busy', '0') < 1200];
}
