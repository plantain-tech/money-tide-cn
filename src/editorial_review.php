<?php

declare(strict_types=1);

/**
 * Human approval (审稿).
 *
 * A draft is published once a signed-in person has opened and approved it. The
 * one exception is the 自动发布 switch (auto_publish.php), which publishes drafts
 * that pass two checks and never marks them as reviewed by a person. This file
 * holds the rule, the record of who reviewed each article, the news sources,
 * and the daily reminder email.
 */

/* ── The rule ─────────────────────────────────────────────────────────────── */

/** decided_by values that are the system, not a person. */
function system_reviewers(): array
{
    return ['', 'ai', 'auto_ttl', 'autopilot@system', 'auto@system'];
}

/** Email of the person who approved this draft, or '' if nobody has. */
function draft_approved_by(int $draftId): string
{
    ensure_auto_review_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return '';
    }
    try {
        $st = $pdo->prepare("SELECT decided_by FROM auto_reviews WHERE draft_id = :d AND decision = 'approved' LIMIT 1");
        $st->execute(['d' => $draftId]);
        $by = trim((string) ($st->fetchColumn() ?: ''));
        return in_array($by, system_reviewers(), true) ? '' : $by;
    } catch (Throwable $exception) {
        return '';
    }
}

/** Drafts the AI had approved by itself, not yet published: back to the review desk. */
function return_ai_approved_drafts(): int
{
    ensure_auto_review_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return 0;
    }
    try {
        $ids = array_map('intval', array_column($pdo->query("SELECT d.id FROM ai_drafts d
            INNER JOIN auto_reviews ar ON ar.draft_id = d.id
            WHERE d.status = 'approved' AND ar.decided_by = 'ai'")->fetchAll() ?: [], 'id'));
        if ($ids) {
            $in = implode(',', $ids);
            $pdo->exec("UPDATE auto_reviews SET decision = 'pending', decided_by = NULL, decided_at = NULL WHERE draft_id IN ({$in})");
            $pdo->exec("UPDATE ai_drafts SET status = 'needs_review' WHERE id IN ({$in})");
        }
        return count($ids);
    } catch (Throwable $exception) {
        return 0;
    }
}

/* ── Reading a draft before it goes out ───────────────────────────────────── */

/** Fields a person can edit on the review page: key => [label, rows (1 = single line), max length]. */
function review_draft_fields(bool $guide = false): array
{
    if ($guide) { // 北美生活: no 利好 / 利空, but what the reader has to do
        $fields = review_draft_fields();
        unset($fields['signal_reason']);
        return array_slice($fields, 0, 4, true) + [
            'guide_who' => ['适合谁看', 2, 160],
            'guide_steps' => ['要做什么（一行一步，读者可以逐条打勾）', 6, 700],
            'guide_deadline_label' => ['这一天要完成什么', 1, 40],
        ] + $fields;
    }
    return [
        'title' => ['标题', 1, 120],
        'dek' => ['副标题', 2, 300],
        'brief' => ['一句话看懂', 2, 400],
        'why_it_matters' => ['为什么重要', 3, 1000],
        'body' => ['正文', 18, 20000],
        'signal_reason' => ['利好 / 利空的理由', 1, 120],
        'social_headline' => ['Telegram / X 标题', 2, 200],
    ];
}

function draft_field_text(array $payload, string $field): string
{
    $value = $payload[$field] ?? '';
    return is_array($value)
        ? trim(implode($field === 'guide_steps' ? "\n" : "\n\n", array_map(static fn ($v): string => trim((string) $v), $value)))
        : trim((string) $value);
}

/* ── 利好 / 利空 and its reason, filled in before the editor opens a draft ── */

/** 'good', 'neutral' or 'bad'; '' when the AI left it out. */
function draft_signal(array $payload): string
{
    return [1 => 'good', 0 => 'neutral', -1 => 'bad'][article_mood_value($payload['market_signal'] ?? '') ?? 9] ?? '';
}

function draft_needs_signal(array $payload): bool
{
    return !draft_is_guide($payload) && (draft_signal($payload) === ''
        || (draft_field_text($payload, 'signal_reason') === '' && empty($payload['_no_reason'])));
}

/** The AI's reason if it is safe to show: Chinese, short, no trading advice, no figure the draft doesn't contain. */
function clean_signal_reason($reason, string $articleText): string
{
    $reason = trim((string) preg_replace('/\s+/u', ' ', is_scalar($reason) ? (string) $reason : ''));
    if (!preg_match('/\p{Han}/u', $reason) || mb_strlen($reason, 'UTF-8') > 120
        || preg_match('/(?:建议|应该|应当|可以|适合|值得)[^，。]{0,6}(?:买入|卖出|买进|抛售|加仓|减仓|抄底|持有)/u', $reason)) {
        return '';
    }
    preg_match_all('/\d+(?:[.,]\d+)*/', $reason, $figures);
    preg_match_all('/\d+(?:[.,]\d+)*/', $articleText, $known);
    $plain = static fn (array $list): array => array_map(static fn (string $n): string => str_replace(',', '', $n), $list);
    return array_diff($plain($figures[0]), $plain($known[0])) ? '' : $reason;
}

/**
 * Ask the AI for the impact and reason of waiting drafts that lack them, several
 * per call, $firstId first. Only empty fields are filled. Returns how many drafts changed.
 */
function fill_draft_signals(int $firstId = 0, int $batch = 8): int
{
    $pdo = db();
    if (!$pdo instanceof PDO || !ai_provider_status()['ready'] || !ai_usage_allowed() || gemini_all_exhausted()) {
        return 0;
    }
    $open = "status IN ('generated', 'needs_review', 'reviewed', 'approved')";
    try {
        $rows = $pdo->query("SELECT id, draft_payload FROM ai_drafts WHERE {$open}
            ORDER BY CASE WHEN id = {$firstId} THEN 0 ELSE 1 END, id DESC LIMIT 200")->fetchAll() ?: [];
    } catch (Throwable $exception) {
        return 0;
    }
    $names = ['good' => '利好', 'neutral' => '中性', 'bad' => '利空'];
    $texts = [];
    $list = '';
    foreach ($rows as $row) {
        $payload = json_decode((string) $row['draft_payload'], true) ?: [];
        if (count($texts) >= $batch || !draft_needs_signal($payload)) {
            continue;
        }
        $text = '';
        foreach (['title', 'dek', 'brief', 'why_it_matters', 'body'] as $key) {
            $text .= draft_field_text($payload, $key) . "\n";
        }
        $texts[(int) $row['id']] = $text;
        $signal = draft_signal($payload);
        $list .= '[' . (int) $row['id'] . ']' . ($signal !== '' ? '（已判断为' . $names[$signal] . '，只需写理由）' : '') . "\n"
            . mb_substr($text, 0, 1200, 'UTF-8') . "\n";
    }
    if (!$texts) {
        return 0;
    }
    $prompt = "下面是等待人工审稿的中文财经文章，每篇以 [id] 开头。\n\n" . $list
        . "\n请为每篇文章给出：\n"
        . "1) market_signal：这条新闻对它报道的公司、市场或经济是有利还是不利。只能填 good（利好）、neutral（中性）或 bad（利空）；好坏参半或看不清时填 neutral。已判断过的照原样返回。\n"
        . "2) signal_reason：一句通俗的简体中文，最多 40 个字，说明为什么这样判断。必须填写，中性也要写。只依据该篇文章里的事实，不要出现文章里没有的数字，不要给买卖建议。\n"
        . '严格只返回 JSON：{"items":[{"id":123,"market_signal":"good","signal_reason":"…"}]}';
    ai_task_tier('light');
    $resp = call_simple_json_api($prompt, ['items']);
    $provider = ai_provider_status();
    log_ai_usage($provider['provider'], $provider['model'], 'draft-signal', strlen($prompt), $resp['ok'] ? 'ok' : 'error', $resp['ok'] ? '' : (string) ($resp['message'] ?? ''));
    if (!$resp['ok']) {
        return 0;
    }
    db_live();
    $filled = 0;
    foreach ((array) $resp['payload']['items'] as $item) {
        $id = is_array($item) ? (int) ($item['id'] ?? 0) : 0;
        if (!isset($texts[$id])) {
            continue;
        }
        try {
            // Read again: the editor may have saved while the AI was thinking.
            $st = db()->prepare("SELECT draft_payload FROM ai_drafts WHERE id = :id AND {$open}");
            $st->execute(['id' => $id]);
            $json = (string) $st->fetchColumn();
            $payload = json_decode($json, true) ?: [];
            if (!$payload || !draft_needs_signal($payload)) {
                continue;
            }
            $new = $payload;
            $suggested = draft_signal($item);
            $signal = draft_signal($payload) ?: $suggested;
            if ($signal === '') {
                continue;
            }
            $new['market_signal'] = $signal;
            // A reason written for 利好 must not end up under 利空.
            if (draft_field_text($payload, 'signal_reason') === '' && ($suggested === '' || $suggested === $signal)) {
                $new['signal_reason'] = clean_signal_reason($item['signal_reason'] ?? '', $texts[$id]);
            }
            if ($new === $payload) {
                continue;
            }
            $st = db()->prepare("UPDATE ai_drafts SET draft_payload = :new WHERE id = :id AND draft_payload = :old AND {$open}");
            $st->execute(['new' => json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), 'id' => $id, 'old' => $json]);
            $filled += $st->rowCount();
        } catch (Throwable $exception) {
        }
    }
    return $filled;
}

/**
 * Things that must not reach readers. 'block' stops publishing: notes the AI
 * left for the editor. 'warn' is worth a look: bracketed notes, stray English.
 */
function draft_text_problems(array $payload): array
{
    $problems = [];
    $leftovers = [
        '/(?<!视频|广告|训练|创作|图片)(?:根据|依据|基于)?(?:所给|给定|提供的|上述|以上|现有)?(?<!视频|广告|训练|创作|图片)素材(?:提及|提到|中|显示|未|里|所|指出|来源|没有)/u',
        '/作为(?:一个|一名)?\s*(?:AI|人工智能|语言模型)(?:模型|助手|编辑)?[，,]/iu',
        '/[（(【\[]?\s*(?:待核实|待确认|待补充|\bTODO\b|\bTBD\b)\s*[）)】\]]?/iu',
    ];
    foreach (review_draft_fields(draft_is_guide($payload)) as $key => [$label]) {
        $text = draft_field_text($payload, $key);
        if ($text === '') {
            continue;
        }
        foreach ($leftovers as $pattern) {
            if (preg_match_all($pattern, $text, $m)) {
                foreach (array_unique($m[0]) as $hit) {
                    if (array_filter($problems, static fn (array $p): bool => str_contains($p['find'], $hit) || str_contains($hit, $p['find']))) {
                        continue; // same note, already listed
                    }
                    $problems[] = ['level' => 'block', 'field' => $key, 'find' => $hit, 'text' => $label . '里有 AI 留下的备注，删掉后才能发布。'];
                }
            }
        }
        if (preg_match_all('/[（(【\[]\s*(?:注|备注|编者注|编辑注|编注)\s*[：:][^）)】\]]*[）)】\]]?/u', $text, $m)) {
            foreach (array_unique($m[0]) as $hit) {
                if (array_filter($problems, static fn (array $p): bool => str_contains($hit, $p['find']))) {
                    continue;
                }
                $problems[] = ['level' => 'warn', 'field' => $key, 'find' => $hit, 'text' => $label . '里有一条括号注释，看看读者需不需要。'];
            }
        }
        // Lower-case English words are usually untranslated; names and tickers have capitals.
        $plain = (string) preg_replace('#https?://\S+|\b[\w.-]+\.(?:com|net|org|io|ai|gov|cn)\b#i', ' ', $text);
        if (preg_match_all('/(?<![A-Za-z0-9’\'.-])[a-z]{4,}(?![A-Za-z0-9])/u', $plain, $m)) {
            foreach (array_unique($m[0]) as $hit) {
                $problems[] = ['level' => 'warn', 'field' => $key, 'find' => $hit, 'text' => $label . '里有英文单词，看看要不要改成中文。'];
            }
        }
    }
    $deadline = draft_is_guide($payload) ? draft_field_text($payload, 'guide_deadline') : '';
    if ($deadline !== '' && days_until($deadline) < 0) {
        $problems[] = ['level' => 'warn', 'field' => 'guide_deadline', 'find' => $deadline, 'text' => '截止日期已经过了，看看这篇还要不要发。'];
    }
    return $problems;
}

/** Everything the review page and list need about the drafts waiting for a decision, best first. */
function review_desk(): array
{
    return_ai_approved_drafts();
    ensure_clusters_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return [];
    }
    try {
        $rows = $pdo->query("SELECT ar.draft_id, ar.confidence, ar.flags, ar.assessment, d.section_slug, d.draft_payload, d.source_links, d.created_at, d.status,
                TIMESTAMPDIFF(SECOND, d.created_at, NOW()) AS age_seconds,
                (SELECT MAX(sc.score) FROM story_clusters sc WHERE sc.draft_id = d.id) AS news_score
            FROM auto_reviews ar
            INNER JOIN ai_drafts d ON d.id = ar.draft_id
            WHERE ar.decision = 'pending' AND d.status IN ('needs_review', 'generated', 'reviewed', 'approved')
            ORDER BY ar.draft_id DESC LIMIT 200")->fetchAll() ?: [];
    } catch (Throwable $exception) {
        return [];
    }
    foreach ($rows as &$row) {
        $payload = json_decode((string) ($row['draft_payload'] ?? '{}'), true) ?: [];
        unset($row['draft_payload']);
        $row['seconds_left'] = (string) $row['status'] === 'needs_review' ? draft_seconds_left((int) $row['age_seconds'], $payload) : null;
        $row['draft_id'] = (int) $row['draft_id'];
        $row['title'] = (string) ($payload['title'] ?? '') ?: ('草稿 #' . $row['draft_id']);
        $row['dek'] = (string) ($payload['dek'] ?? '');
        $row['flags'] = json_decode((string) ($row['flags'] ?? '[]'), true) ?: [];
        $row['high_flags'] = count(array_filter($row['flags'], static fn ($f): bool => ($f['severity'] ?? '') === 'high'));
        $row['sources'] = count(json_decode((string) ($row['source_links'] ?? '[]'), true) ?: []);
        unset($row['source_links']);
        $hours = max(0, (time() - (int) strtotime((string) $row['created_at'])) / 3600);
        // Worth reading first: big news, well supported, recent, few things to fix.
        $row['rank'] = 0.5 * (float) ($row['news_score'] ?? 60) + 0.3 * (int) $row['confidence']
            + min(3, $row['sources']) * 4 - min(5, $row['high_flags']) * 6 - min(48, $hours) * 0.5;
    }
    unset($row);
    usort($rows, static fn (array $a, array $b): int => $b['rank'] <=> $a['rank'] ?: $b['draft_id'] <=> $a['draft_id']);
    return $rows;
}

/** Split the desk into today's picks (at most two per channel) and the rest. */
function review_desk_split(array $rows, int $picks = 5): array
{
    $top = $rest = $perChannel = [];
    foreach ($rows as $row) {
        $slug = (string) $row['section_slug'];
        if (count($top) < $picks && ($perChannel[$slug] ?? 0) < 2) {
            $perChannel[$slug] = ($perChannel[$slug] ?? 0) + 1;
            $top[] = $row;
        } else {
            $rest[] = $row;
        }
    }
    return [$top, $rest];
}

/** How many articles people approved since midnight Beijing time. */
function reviewed_today_count(): int
{
    $pdo = db();
    if (!$pdo instanceof PDO || !ensure_article_reviews_schema()) {
        return 0;
    }
    try {
        $since = digest_db_time(digest_now()->setTime(0, 0));
        $st = $pdo->prepare('SELECT COUNT(*) FROM article_reviews WHERE reviewed_at >= :since');
        $st->execute(['since' => $since]);
        return (int) $st->fetchColumn();
    } catch (Throwable $exception) {
        return 0;
    }
}

/** Save the person's edits. Old text is kept in the version history. */
function save_reviewed_draft(int $draftId, array $input): array
{
    $draft = ai_draft_by_id($draftId);
    if (!$draft) {
        return ['ok' => false, 'message' => '草稿不存在。'];
    }
    if (in_array((string) $draft['status'], ['converted', 'accepted'], true)) {
        return ['ok' => false, 'message' => '这篇已经发布或转为文章，请在文章管理里修改。'];
    }
    $payload = is_array($draft['draft_payload'] ?? null) ? $draft['draft_payload'] : [];
    $new = $payload;
    $guide = draft_is_guide($payload);
    foreach (review_draft_fields($guide) as $key => [, $rows, $max]) {
        if (!isset($input[$key]) || !is_string($input[$key])) {
            continue;
        }
        $text = mb_substr(trim(str_replace(["\r\n", "\r"], "\n", $input[$key])), 0, $max, 'UTF-8');
        $new[$key] = $key === 'body'
            ? array_values(array_filter(array_map('trim', preg_split('/\n{2,}/', $text) ?: []), static fn (string $p): bool => $p !== ''))
            : ($rows === 1 ? (string) preg_replace('/\s*\n\s*/u', ' ', $text) : $text);
    }
    if ($guide) {
        foreach (['guide_region', 'guide_deadline'] as $key) {
            if (is_string($input[$key] ?? null)) {
                $new[$key] = $input[$key];
            }
        }
        $label = $new['guide_deadline_label'] ?? '';
        $new = array_replace($new, clean_guide($new));
        if ($new['guide_deadline'] !== '' && $label === '') {
            return ['ok' => false, 'message' => '填了截止日期，也请写「这一天要完成什么」。'];
        }
    }
    if (in_array($input['market_signal'] ?? null, ['good', 'neutral', 'bad'], true)) {
        $new['market_signal'] = $input['market_signal'];
    }
    // Deleted on purpose: don't fill it in again, unless the impact changed and needs a new reason.
    if (draft_field_text($payload, 'signal_reason') !== '' && draft_field_text($new, 'signal_reason') === '') {
        $new['_no_reason'] = draft_signal($new) === draft_signal($payload);
    }
    if ($new === $payload) {
        return ['ok' => true, 'message' => '没有改动。'];
    }
    if (draft_field_text($new, 'title') === '' || draft_field_text($new, 'body') === '') {
        return ['ok' => false, 'message' => '标题和正文不能为空。'];
    }
    record_draft_version($draftId, $payload, 'review');
    return persist_ai_draft_payload($draftId, $new)
        ? ['ok' => true, 'message' => '已保存。']
        : ['ok' => false, 'message' => '保存失败，请再试一次。'];
}

/** Approve and publish straight away. On any failure the draft goes back to the desk. */
function approve_and_publish_draft(int $draftId): array
{
    if (!can_publish_article()) {
        return ['ok' => false, 'message' => '只有编辑和管理员可以发布。'];
    }
    $draft = ai_draft_by_id($draftId);
    if (!$draft) {
        return ['ok' => false, 'message' => '草稿不存在。'];
    }
    if ((string) $draft['status'] === 'converted') {
        return ['ok' => false, 'message' => '这篇已经发布了。'];
    }
    foreach (draft_text_problems((array) $draft['draft_payload']) as $problem) {
        if ($problem['level'] === 'block') {
            return ['ok' => false, 'message' => $problem['text'] . '（' . $problem['find'] . '）'];
        }
    }
    $decision = record_human_decision($draftId, 'approved');
    if (empty($decision['ok'])) {
        return $decision;
    }
    $result = publish_one_approved_draft($draftId);
    if (empty($result['ok'])) {
        reopen_draft_review($draftId);
        return ['ok' => false, 'message' => '没有发布：' . $result['message']];
    }
    // Put it in today's 早报 now instead of at the next scheduled run.
    try {
        assemble_category_newsletter((string) $draft['section_slug']);
    } catch (Throwable $exception) {
    }
    return $result;
}

/* ── How long a draft waits, and the drafts that were sent back ───────────── */

/** Days a waiting draft is kept: market news goes stale quickly, 北美生活 guides stay useful longer. */
function draft_keep_days(bool $guide = false): int
{
    [$key, $default] = $guide ? ['guide_ttl_days', 7] : ['draft_ttl_days', 3];
    $days = (int) pipeline_setting($key, (string) $default);
    return max(1, min(60, $days > 0 ? $days : $default));
}

/** Seconds before an unreviewed draft is sent back. One the editor brought back gets the full time again. */
function draft_seconds_left(int $ageSeconds, array $payload): int
{
    $restored = (int) ($payload['_restored_at'] ?? 0);
    return draft_keep_days(draft_is_guide($payload)) * 86400 - min($ageSeconds, $restored > 0 ? max(0, time() - $restored) : $ageSeconds);
}

/** The rule in one sentence, for the desk and the reminder email. */
function draft_keep_text(): string
{
    $news = draft_keep_days();
    $guide = draft_keep_days(true);
    return $news === $guide ? $news . ' 天没处理的稿件会自动退回' : '新闻稿 ' . $news . ' 天、北美生活指南 ' . $guide . ' 天没处理会自动退回';
}

/**
 * Drafts that were sent back, newest first. Nothing is ever deleted, so any of
 * them can return to the desk. $filters: q, channel, by ('you' or 'auto').
 */
function returned_drafts(array $filters = [], int $page = 1, int $perPage = 20): array
{
    ensure_auto_review_schema();
    $out = ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'counts' => ['' => 0, 'you' => 0, 'auto' => 0]];
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return $out;
    }
    $system = "'" . implode("','", system_reviewers()) . "'";
    $by = "CASE WHEN COALESCE(ar.decided_by, '') IN ({$system}) THEN 'auto' ELSE 'you' END";
    $from = "FROM ai_drafts d LEFT JOIN auto_reviews ar ON ar.draft_id = d.id WHERE d.status = 'rejected'";
    $params = [];
    if (($channel = (string) ($filters['channel'] ?? '')) !== '') {
        $from .= ' AND d.section_slug = :channel';
        $params['channel'] = $channel;
    }
    // Every word must appear in the title or the line under it.
    foreach (array_slice(preg_split('/\s+/u', trim((string) ($filters['q'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6) as $i => $word) {
        $from .= " AND LOWER(CONCAT(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(d.draft_payload, '$.title')), ''), ' ',
            COALESCE(JSON_UNQUOTE(JSON_EXTRACT(d.draft_payload, '$.dek')), ''))) LIKE :w{$i} ESCAPE '|'";
        $params['w' . $i] = '%' . strtr(mb_strtolower($word, 'UTF-8'), ['|' => '||', '%' => '|%', '_' => '|_']) . '%';
    }
    try {
        $count = $pdo->prepare("SELECT {$by} AS who, COUNT(*) AS n {$from} GROUP BY who");
        $count->execute($params);
        foreach ($count->fetchAll() ?: [] as $row) {
            $out['counts'][(string) $row['who']] = (int) $row['n'];
            $out['counts'][''] += (int) $row['n'];
        }
        $who = in_array($filters['by'] ?? '', ['you', 'auto'], true) ? (string) $filters['by'] : '';
        $out['total'] = $out['counts'][$who];
        $out['pages'] = max(1, (int) ceil($out['total'] / max(1, $perPage)));
        $out['page'] = max(1, min($out['pages'], $page));
        $st = $pdo->prepare("SELECT d.id, d.section_slug, d.draft_payload, d.created_at, ar.decided_at, {$by} AS who {$from}"
            . ($who !== '' ? " AND {$by} = '{$who}'" : '')
            . ' ORDER BY COALESCE(ar.decided_at, d.created_at) DESC, d.id DESC LIMIT ' . max(1, $perPage) . ' OFFSET ' . ($out['page'] - 1) * max(1, $perPage));
        $st->execute($params);
        foreach ($st->fetchAll() ?: [] as $row) {
            $payload = json_decode((string) $row['draft_payload'], true) ?: [];
            $out['rows'][] = [
                'draft_id' => (int) $row['id'],
                'section_slug' => (string) $row['section_slug'],
                'title' => draft_field_text($payload, 'title') ?: ('草稿 #' . (int) $row['id']),
                'dek' => draft_field_text($payload, 'dek'),
                'created_at' => (string) $row['created_at'],
                'returned_at' => (string) ($row['decided_at'] ?: $row['created_at']),
                'by_person' => $row['who'] === 'you',
            ];
        }
    } catch (Throwable $exception) {
    }
    return $out;
}

/** Put a rejected draft back on the desk, with its full waiting time again. It is not published. */
function restore_rejected_draft(int $draftId): array
{
    ensure_auto_review_schema();
    $pdo = db();
    $draft = ai_draft_by_id($draftId);
    if (!$pdo instanceof PDO || !$draft) {
        return ['ok' => false, 'message' => '草稿不存在。'];
    }
    if ((string) $draft['status'] !== 'rejected') {
        return ['ok' => false, 'message' => '这篇不在「已退回」里。'];
    }
    $payload = (array) $draft['draft_payload'];
    $payload['_restored_at'] = time();
    try {
        $pdo->prepare('INSERT IGNORE INTO auto_reviews (draft_id) VALUES (:d)')->execute(['d' => $draftId]);
        $pdo->prepare("UPDATE auto_reviews SET decision = 'pending', decided_by = NULL, decided_at = NULL WHERE draft_id = :d")->execute(['d' => $draftId]);
        if (!persist_ai_draft_payload($draftId, $payload)) {
            return ['ok' => false, 'message' => '没有恢复，请再试一次。'];
        }
        $pdo->prepare("UPDATE ai_drafts SET status = 'needs_review' WHERE id = :d AND status = 'rejected'")->execute(['d' => $draftId]);
    } catch (Throwable $exception) {
        return ['ok' => false, 'message' => '没有恢复，请再试一次。'];
    }
    return ['ok' => true, 'message' => '已恢复「' . (draft_field_text($payload, 'title') ?: ('草稿 #' . $draftId)) . '」，还没有发布。'];
}

function reopen_draft_review(int $draftId): void
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return;
    }
    try {
        $pdo->prepare("UPDATE auto_reviews SET decision = 'pending', decided_by = NULL, decided_at = NULL WHERE draft_id = :d")->execute(['d' => $draftId]);
        $pdo->prepare("UPDATE ai_drafts SET status = 'needs_review' WHERE id = :d AND status <> 'converted'")->execute(['d' => $draftId]);
    } catch (Throwable $exception) {
    }
}

/* ── Who reviewed an article, and its sources ─────────────────────────────── */

function ensure_article_reviews_schema(): bool
{
    static $ensured = null;
    if ($ensured !== null) {
        return $ensured;
    }
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return false;
    }
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS article_reviews (
            article_id INT UNSIGNED NOT NULL PRIMARY KEY,
            sources TEXT NULL,
            reviewed_by VARCHAR(160) NULL,
            reviewed_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $ensured = true;
    } catch (Throwable $exception) {
        return $ensured = false;
    }
    // Once: articles a person had already approved on the old review page.
    if (pipeline_setting('article_reviews_filled', '') === '') {
        try {
            ensure_auto_review_schema();
            ensure_auto_publish_schema();
            $pdo->exec("INSERT IGNORE INTO article_reviews (article_id, reviewed_by, reviewed_at)
                SELECT d.article_id, MAX(ar.decided_by), MAX(ar.decided_at)
                FROM ai_drafts d INNER JOIN auto_reviews ar ON ar.draft_id = d.id
                WHERE d.article_id IS NOT NULL AND ar.decision = 'approved' AND ar.decided_by IS NOT NULL
                  AND ar.decided_by NOT IN ('', 'ai', 'auto_ttl', 'autopilot@system')
                GROUP BY d.article_id");
            set_pipeline_setting('article_reviews_filled', '1');
        } catch (Throwable $exception) {
        }
    }
    return $ensured;
}

function article_review_row(int $articleId): array
{
    static $cache = [];
    if ($articleId <= 0 || !ensure_article_reviews_schema()) {
        return [];
    }
    if (!isset($cache[$articleId])) {
        try {
            $st = db()->prepare('SELECT * FROM article_reviews WHERE article_id = :id');
            $st->execute(['id' => $articleId]);
            $cache[$articleId] = $st->fetch() ?: [];
        } catch (Throwable $exception) {
            $cache[$articleId] = [];
        }
    }
    return $cache[$articleId];
}

function article_is_reviewed(int $articleId): bool
{
    return !empty(article_review_row($articleId)['reviewed_at']);
}

function save_article_review(int $articleId, ?string $reviewedBy, ?array $sources = null): bool
{
    if ($articleId <= 0 || !ensure_article_reviews_schema()) {
        return false;
    }
    try {
        $pdo = db();
        $pdo->prepare('INSERT IGNORE INTO article_reviews (article_id) VALUES (:id)')->execute(['id' => $articleId]);
        if ($sources !== null) {
            $pdo->prepare('UPDATE article_reviews SET sources = :s WHERE article_id = :id')
                ->execute(['s' => json_encode($sources, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), 'id' => $articleId]);
        }
        if ($reviewedBy !== null) {
            $pdo->prepare('UPDATE article_reviews SET reviewed_by = :b, reviewed_at = :t WHERE article_id = :id')
                ->execute(['b' => $reviewedBy !== '' ? $reviewedBy : null, 't' => $reviewedBy !== '' ? date('Y-m-d H:i:s') : null, 'id' => $articleId]);
        }
        return true;
    } catch (Throwable $exception) {
        return false;
    }
}

/** A signed-in person vouches for an article: published by hand, or an older one they checked. */
function mark_article_reviewed(int $articleId, bool $reviewed = true): bool
{
    $user = current_user();
    $email = is_array($user) ? (string) ($user['email'] ?? '') : '';
    if (in_array($email, system_reviewers(), true) || !can_publish_article()) {
        return false;
    }
    return save_article_review($articleId, $reviewed ? $email : '');
}

/** "https://feeds.bloomberg.com/x" → "Bloomberg". Unknown sites show their address. */
function source_site_name(string $url): string
{
    $host = strtolower((string) preg_replace('/^www\./i', '', (string) parse_url($url, PHP_URL_HOST)));
    $known = [
        'bloomberg.com' => 'Bloomberg', 'ft.com' => 'Financial Times', 'marketwatch.com' => 'MarketWatch', 'yahoo.com' => 'Yahoo Finance',
        'cnn.com' => 'CNN', 'foxbusiness.com' => 'Fox Business', 'techcrunch.com' => 'TechCrunch', 'theverge.com' => 'The Verge',
        'coindesk.com' => 'CoinDesk', 'cointelegraph.com' => 'Cointelegraph', 'federalreserve.gov' => '美联储', 'bbc.co.uk' => 'BBC', 'bbc.com' => 'BBC',
        'kiplinger.com' => 'Kiplinger', 'fool.com' => 'Motley Fool', 'seekingalpha.com' => 'Seeking Alpha', 'scmp.com' => '南华早报',
        'cnbc.com' => 'CNBC', 'wsj.com' => 'The Wall Street Journal', 'reuters.com' => 'Reuters', 'nytimes.com' => 'The New York Times',
        'investopedia.com' => 'Investopedia', 'economist.com' => 'The Economist', 'forbes.com' => 'Forbes', 'sec.gov' => '美国证交会', 'irs.gov' => '美国国税局',
    ];
    foreach ($known as $domain => $name) {
        if ($host === $domain || str_ends_with($host, '.' . $domain)) {
            return $name;
        }
    }
    return $host;
}

/** [{url, site, title}] for a draft's links, with the original headline while we still have it. */
function describe_sources(array $links): array
{
    $urls = [];
    foreach ($links as $link) {
        $url = trim((string) $link);
        if (preg_match('#^https?://[^\s]+$#i', $url) && source_site_name($url) !== '') {
            $urls[$url] = true;
        }
    }
    $urls = array_slice(array_keys($urls), 0, 8);
    $titles = [];
    $pdo = db();
    if ($urls && $pdo instanceof PDO) {
        try {
            $st = $pdo->prepare('SELECT url, title FROM news_items WHERE url IN (' . implode(',', array_fill(0, count($urls), '?')) . ')');
            $st->execute($urls);
            $titles = array_column($st->fetchAll() ?: [], 'title', 'url');
        } catch (Throwable $exception) {
        }
    }
    return array_map(static fn (string $url): array => [
        'url' => $url,
        'site' => source_site_name($url),
        'title' => trim(html_entity_decode((string) ($titles[$url] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
    ], $urls);
}

function article_sources(int $articleId): array
{
    if ($articleId <= 0) {
        return [];
    }
    $saved = json_decode((string) (article_review_row($articleId)['sources'] ?? ''), true);
    if (is_array($saved) && $saved) {
        return array_values(array_filter($saved, static fn ($s): bool => is_array($s) && preg_match('#^https?://#i', (string) ($s['url'] ?? '')) === 1));
    }
    // Older articles: the links are still on the draft they came from.
    try {
        ensure_auto_publish_schema();
        $st = db()->prepare('SELECT source_links FROM ai_drafts WHERE article_id = :id ORDER BY id DESC LIMIT 1');
        $st->execute(['id' => $articleId]);
        return describe_sources(json_decode((string) ($st->fetchColumn() ?: '[]'), true) ?: []);
    } catch (Throwable $exception) {
        return [];
    }
}

/** Public name of the person who approves articles; '' until it is set on the review desk. */
function editor_name(): string
{
    return trim(pipeline_setting('editor_name', ''));
}

/* ── What Google may list ─────────────────────────────────────────────────── */

/** Reviewed, published articles for the sitemap, newest first. */
function reviewed_article_links(int $limit = 5000): array
{
    if (!ensure_article_reviews_schema()) {
        return [];
    }
    try {
        return db()->query("SELECT a.slug, a.published_at FROM articles a
            INNER JOIN article_reviews r ON r.article_id = a.id AND r.reviewed_at IS NOT NULL
            WHERE a.status = 'published' ORDER BY a.published_at DESC LIMIT " . max(1, $limit))->fetchAll() ?: [];
    } catch (Throwable $exception) {
        return [];
    }
}

/** True when every article id in the list was reviewed (an empty list is not). */
function articles_all_reviewed(array $articleIds): bool
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $articleIds))));
    return $ids !== [] && count(reviewed_article_ids($ids)) === count($ids);
}

function reviewed_article_ids(array $articleIds): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $articleIds))));
    if (!$ids || !ensure_article_reviews_schema()) {
        return [];
    }
    try {
        return array_map('intval', array_column(db()->query('SELECT article_id FROM article_reviews
            WHERE reviewed_at IS NOT NULL AND article_id IN (' . implode(',', $ids) . ')')->fetchAll() ?: [], 'article_id'));
    } catch (Throwable $exception) {
        return [];
    }
}

/** Ids of 早报 issues made only of reviewed articles. */
function reviewed_issue_ids(): array
{
    if (!ensure_article_reviews_schema()) {
        return [];
    }
    try {
        return array_map('intval', array_column(db()->query('SELECT n.issue_id FROM newsletter_issue_articles n
            LEFT JOIN article_reviews r ON r.article_id = n.article_id AND r.reviewed_at IS NOT NULL
            GROUP BY n.issue_id HAVING COUNT(*) = COUNT(r.article_id)')->fetchAll() ?: [], 'issue_id'));
    } catch (Throwable $exception) {
        return [];
    }
}

/** Names of topics with at least one reviewed article. */
function reviewed_tag_names(): array
{
    if (!ensure_article_reviews_schema()) {
        return [];
    }
    try {
        return array_map('strval', array_column(db()->query("SELECT DISTINCT t.name FROM tags t
            INNER JOIN article_tags at ON at.tag_id = t.id
            INNER JOIN articles a ON a.id = at.article_id AND a.status = 'published'
            INNER JOIN article_reviews r ON r.article_id = a.id AND r.reviewed_at IS NOT NULL")->fetchAll() ?: [], 'name'));
    } catch (Throwable $exception) {
        return [];
    }
}

/* ── Daily reminder email to the editor ───────────────────────────────────── */

function review_mail_settings(): array
{
    return [
        'email' => trim(pipeline_setting('review_mail_to', (string) app_config('email.contact_to', ''))),
        'hour' => max(0, min(23, (int) pipeline_setting('review_mail_hour', '9'))), // Beijing time, for 'daily'
        'mode' => pipeline_setting('review_mail_mode', 'new') === 'daily' ? 'daily' : 'new',
    ];
}

function save_review_settings(array $input): string
{
    $email = trim((string) ($input['email'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return '邮箱格式不对，没有保存。';
    }
    $ok = set_pipeline_setting('review_mail_to', $email)
        && set_pipeline_setting('review_mail_hour', (string) max(0, min(23, (int) ($input['hour'] ?? 9))))
        && set_pipeline_setting('review_mail_mode', ($input['mode'] ?? '') === 'daily' ? 'daily' : 'new')
        && set_pipeline_setting('editor_name', mb_substr(trim(strip_tags((string) ($input['editor_name'] ?? ''))), 0, 40, 'UTF-8'));
    return $ok ? '已保存。' : '保存失败，请再试一次。';
}

/** Runs hourly; sends at most once a day, from the chosen hour on. Returns a log line. */
function send_review_reminder(): string
{
    $settings = review_mail_settings();
    if ($settings['email'] === '') {
        return '审稿提醒：未设置邮箱。';
    }
    $now = digest_now();
    if ((int) $now->format('G') < $settings['hour']) {
        return '审稿提醒：每天 ' . $settings['hour'] . ':00 之后发送。';
    }
    $today = $now->format('Y-m-d');
    if (pipeline_setting('review_mail_sent', '') === $today) {
        return '审稿提醒：今天已发送。';
    }
    $desk = review_desk();
    if (!$desk) {
        return '审稿提醒：没有待审稿件。';
    }
    [$picks] = review_desk_split($desk);
    $esc = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $items = '';
    foreach ($picks as $row) {
        $items .= '<li style="margin:0 0 14px"><a href="' . $esc(canonical_url('admin/review/' . $row['draft_id'])) . '" style="color:#111;font-weight:700">'
            . $esc($row['title']) . '</a><br><span style="color:#666;font-size:14px">' . $row['sources'] . ' 个来源，' . ($row['flags'] ? count($row['flags']) . ' 处要核对' : 'AI 没标出疑点') . '</span></li>';
    }
    $html = '<div style="font-family:system-ui,sans-serif;max-width:560px;line-height:1.6">'
        . '<h2 style="margin:0 0 6px">今天先看这 ' . count($picks) . ' 篇</h2>'
        . '<p style="margin:0 0 16px;color:#444">共 ' . count($desk) . ' 篇等你审稿。' . (auto_publish_state()['mode'] === 'off' ? '没有你的批准，文章不会发布；' : '') . draft_keep_text() . '。</p>'
        . '<ol style="padding-left:20px;margin:0 0 20px">' . $items . '</ol>'
        . '<p><a href="' . $esc(canonical_url('admin/review-queue')) . '" style="display:inline-block;background:#111;color:#fff;padding:11px 18px;text-decoration:none;font-weight:700">打开审稿台</a></p></div>';
    $result = send_email_via_provider($settings['email'], '钱潮审稿：' . count($desk) . ' 篇等你批准', $html);
    if (empty($result['ok'])) {
        return '审稿提醒：发送失败，下个小时再试。';
    }
    set_pipeline_setting('review_mail_sent', $today);
    return '审稿提醒：已发送（' . count($desk) . ' 篇待审）。';
}
