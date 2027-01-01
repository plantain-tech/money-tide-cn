<?php

declare(strict_types=1);

/**
 * Sprint 1 · Day 9·4 — Fact-check before human review.
 *
 * After synthesis, an AI "fact-check editor" scores each draft's confidence
 * (0-100) and flags risky / unverifiable claims. The score only advises:
 * every draft goes to the review desk, and a person approves or rejects it
 * (see editorial_review.php), unless 自动发布 is on (auto_publish.php). recommendation 'auto_approve' now means
 * "looks solid", not "publish".
 */

function ensure_auto_review_schema(): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS auto_reviews (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            draft_id INT UNSIGNED NOT NULL,
            confidence TINYINT UNSIGNED NOT NULL DEFAULT 0,
            recommendation ENUM('auto_approve','needs_review') NOT NULL DEFAULT 'needs_review',
            flags LONGTEXT NULL,
            assessment TEXT NULL,
            decision ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            decided_by VARCHAR(160) NULL,
            decided_at TIMESTAMP NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_draft (draft_id),
            INDEX idx_review_state (recommendation, decision, confidence)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $ensured = true;
    } catch (Throwable $exception) {
    }
}

/**
 * Confidence from which a draft counts as "looks solid". Configurable via secret
 * AI_REVIEW_THRESHOLD (config ai.review_threshold), default 80.
 */
function auto_review_threshold(): int
{
    // Live override from the autopilot/finale UI (pipeline_settings) takes
    // precedence over the AI_REVIEW_THRESHOLD secret so the owner can tune it
    // without a redeploy. 0/unset = fall back to the secret/default.
    if (function_exists('pipeline_setting')) {
        $override = (int) pipeline_setting('review_threshold', '0');
        if ($override > 0) {
            return max(30, min(100, $override));
        }
    }
    $t = (int) app_config('ai.review_threshold', 80);
    return max(30, min(100, $t > 0 ? $t : 80));
}

function auto_review_severity_labels(): array
{
    return ['high' => '高风险', 'medium' => '中等', 'low' => '轻微'];
}

/** The fact-check request for one article. */
function fact_check_prompt(string $articleText, string $sourceList): string
{
    return "你是钱潮 Money Tide 的事实核查主编。下面是一篇由 AI 生成、等待发布的中文文章草稿及其声称的来源链接。\n\n"
        . "【文章】\n" . $articleText . "\n\n"
        . "【来源链接】\n" . ($sourceList !== '' ? $sourceList : '（无）') . "\n\n"
        . "请像严格的事实核查编辑那样判断这篇文章能否直接发布，给出：\n"
        . "1) confidence：0-100 的整数，表示你对「文章事实准确、有来源支撑、无高风险表述、可直接发布」的信心。\n"
        . "2) flags：需要人工核查的具体点的数组，每项 {\"claim\":\"原文里的具体句子或数字\",\"severity\":\"high|medium|low\",\"note\":\"为什么需要核查\"}。"
        . "重点关注：未核实/可能编造的数字、投资建议、夸大或绝对化表述、缺少来源支撑的断言、可能过时的事实。没有问题则返回空数组。"
        . "特别核对金额换算位数（billion=10亿，17 billion=170亿；million=百万，500 million=5亿），换算错误一律记为 high；"
        . "仍在洽谈/据报道的事项若被写成已完成，也记为 high。公司名后括号里的股票代码由网站按官方名单添加，不用核查。\n"
        . "3) assessment：一句话总体结论。\n"
        . "严格只返回 JSON：{\"confidence\":数字,\"flags\":[{\"claim\":\"…\",\"severity\":\"…\",\"note\":\"…\"}],\"assessment\":\"…\"}";
}

/**
 * AI fact-check of one draft. Stores the result and puts the draft on the review desk.
 */
function assess_draft(int $draftId): array
{
    ensure_auto_review_schema();
    $draft = ai_draft_by_id($draftId);
    if (!$draft) {
        return ['ok' => false, 'code' => 'missing', 'message' => '草稿不存在。'];
    }
    if (in_array((string) $draft['status'], ['converted', 'accepted', 'rejected'], true)) {
        return ['ok' => false, 'code' => 'closed', 'message' => '这篇已经处理过了。'];
    }
    $provider = ai_provider_status();
    if (!$provider['ready']) {
        return ['ok' => false, 'code' => 'provider', 'message' => $provider['message']];
    }
    if (!ai_usage_allowed()) {
        return ['ok' => false, 'code' => 'quota', 'message' => '今日 AI 额度已用完。'];
    }

    $p = is_array($draft['draft_payload'] ?? null) ? $draft['draft_payload'] : [];
    $title = (string) ($p['title'] ?? '');
    $body = is_array($p['body'] ?? null) ? implode("\n", array_map('strval', $p['body'])) : (string) ($p['body'] ?? '');
    $articleText = "标题：{$title}\n"
        . "副标题：" . (string) ($p['dek'] ?? '') . "\n"
        . "一句话看懂：" . (string) ($p['brief'] ?? '') . "\n"
        . "为什么重要：" . (string) ($p['why_it_matters'] ?? '') . "\n"
        . "正文：\n" . mb_substr($body, 0, 4000, 'UTF-8')
        . (draft_is_guide($p) ? "\n适合谁：" . draft_field_text($p, 'guide_who') . "\n要做什么：\n" . draft_field_text($p, 'guide_steps')
            . "\n截止：" . draft_field_text($p, 'guide_deadline') . ' ' . draft_field_text($p, 'guide_deadline_label') : '');
    $sourceList = implode("\n", array_map('strval', (array) ($draft['source_links'] ?? [])));

    $prompt = fact_check_prompt($articleText, $sourceList);

    if (function_exists('ai_task_tier')) {
        ai_task_tier('judge');
    }
    $resp = call_simple_json_api($prompt, ['confidence']);
    log_ai_usage($provider['provider'], $provider['model'], 'review-' . (string) ($draft['section_slug'] ?? ''), strlen($prompt), $resp['ok'] ? 'ok' : 'error', $resp['ok'] ? '' : ($resp['message'] ?? ''));
    if (!$resp['ok']) {
        return ['ok' => false, 'code' => 'ai_error', 'message' => $resp['message'] ?? 'AI 审核失败。'];
    }

    $payload = $resp['payload'];
    $confidence = max(0, min(100, (int) round((float) ($payload['confidence'] ?? 0))));
    $flags = is_array($payload['flags'] ?? null) ? $payload['flags'] : [];
    $normFlags = [];
    foreach ($flags as $f) {
        if (!is_array($f)) {
            continue;
        }
        $sev = strtolower((string) ($f['severity'] ?? 'medium'));
        if (!in_array($sev, ['high', 'medium', 'low'], true)) {
            $sev = 'medium';
        }
        $claim = mb_substr(trim((string) ($f['claim'] ?? '')), 0, 300, 'UTF-8');
        if ($claim === '') {
            continue;
        }
        $normFlags[] = ['claim' => $claim, 'severity' => $sev, 'note' => mb_substr(trim((string) ($f['note'] ?? '')), 0, 300, 'UTF-8')];
    }
    $assessment = mb_substr(trim((string) ($payload['assessment'] ?? '')), 0, 500, 'UTF-8');

    // Deterministic number check (news_synthesize.php): unresolved money/magnitude
    // mismatches or a dropped "in talks" hedge are shown first to the editor.
    $numberIssues = (array) (($p['_number_check']['unresolved'] ?? []) ?: []);
    foreach ($numberIssues as $issue) {
        $normFlags[] = ['claim' => mb_substr((string) $issue, 0, 300, 'UTF-8'), 'severity' => 'high', 'note' => '数字/金额自动核对未通过，请对照原文确认后再发布。'];
    }
    $threshold = auto_review_threshold();
    $recommendation = ($confidence >= $threshold && !$numberIssues) ? 'auto_approve' : 'needs_review';
    // The AI never decides: only a person can approve (record_human_decision).
    $decision = 'pending';
    $decidedBy = null;
    $decidedAt = null;

    $pdo = db();
    if ($pdo instanceof PDO) {
        try {
            $stmt = $pdo->prepare("INSERT INTO auto_reviews (draft_id, confidence, recommendation, flags, assessment, decision, decided_by, decided_at)
                VALUES (:d, :c, :r, :f, :a, :dec, :by, :at)
                ON DUPLICATE KEY UPDATE confidence = VALUES(confidence), recommendation = VALUES(recommendation),
                    flags = VALUES(flags), assessment = VALUES(assessment), decision = VALUES(decision),
                    decided_by = VALUES(decided_by), decided_at = VALUES(decided_at)");
            $stmt->execute([
                'd' => $draftId,
                'c' => $confidence,
                'r' => $recommendation,
                'f' => json_encode($normFlags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'a' => $assessment,
                'dec' => $decision,
                'by' => $decidedBy,
                'at' => $decidedAt,
            ]);
        } catch (Throwable $exception) {
            return ['ok' => false, 'code' => 'db', 'message' => '保存审核结果失败：' . $exception->getMessage()];
        }
    }

    update_ai_draft_status($draftId, 'needs_review');

    if (function_exists('record_event')) {
        record_event('draft_assessed', ['slug' => (string) ($draft['section_slug'] ?? ''), 'source' => $recommendation . ':' . $confidence]);
    }

    return [
        'ok' => true,
        'code' => 'ok',
        'recommendation' => $recommendation,
        'confidence' => $confidence,
        'flags' => count($normFlags),
        'message' => ($recommendation === 'auto_approve' ? '✅ 推荐，等你批准' : '🔎 需细看') . '（置信度 ' . $confidence . '，' . count($normFlags) . ' 个标记）',
    ];
}

/**
 * Batch-assess freshly generated drafts that have no review yet.
 * Paced + retried for free-tier rate limits.
 */
function assess_pending_drafts(int $limit = 8, int $pauseSec = 2, int $maxTries = 2): array
{
    if (function_exists('ai_current_provider') && ai_current_provider() === 'gemini') {
        $maxTries = 1; // the Gemini client already rotates models + backs off; outer retries only double the calls
    }
    ensure_auto_review_schema();
    $pdo = db();
    $summary = ['total' => 0, 'auto' => 0, 'review' => 0, 'failed' => 0, 'signals' => 0, 'details' => []];
    if (!$pdo instanceof PDO) {
        return $summary;
    }
    try {
        $rows = $pdo->query("SELECT d.id, d.draft_payload FROM ai_drafts d
            LEFT JOIN auto_reviews ar ON ar.draft_id = d.id
            WHERE d.status = 'generated' AND ar.id IS NULL
            ORDER BY d.id DESC LIMIT " . max(1, min(20, $limit)))->fetchAll() ?: [];
    } catch (Throwable $exception) {
        return $summary;
    }

    foreach ($rows as $row) {
        if (!ai_usage_allowed()) {
            $summary['details'][] = ['id' => (int) $row['id'], 'ok' => false, 'message' => 'AI 额度用完，已停止。'];
            $summary['failed']++;
            break;
        }
        $payload = json_decode((string) ($row['draft_payload'] ?? '{}'), true) ?: [];
        $title = (string) ($payload['title'] ?? ('草稿 #' . (int) $row['id']));

        $attempt = 1;
        $r = ['ok' => false, 'code' => 'unknown', 'message' => '未执行'];
        while ($attempt <= $maxTries) {
            $r = assess_draft((int) $row['id']);
            if ($r['ok'] || in_array((string) ($r['code'] ?? ''), ['missing', 'provider'], true)) {
                break;
            }
            if ((string) ($r['code'] ?? '') === 'quota') {
                break 2;
            }
            if ($attempt < $maxTries) {
                sleep($attempt * 3);
            }
            $attempt++;
        }

        $summary['total']++;
        if ($r['ok']) {
            ($r['recommendation'] ?? '') === 'auto_approve' ? $summary['auto']++ : $summary['review']++;
        } else {
            $summary['failed']++;
        }
        $summary['details'][] = ['id' => (int) $row['id'], 'title' => $title, 'ok' => $r['ok'], 'message' => $r['message']];

        if ($pauseSec > 0) {
            sleep($pauseSec);
        }
    }

    // Impact (利好 / 利空) and its reason must be there when the editor opens a draft.
    $summary['signals'] = fill_draft_signals();

    if (function_exists('record_event')) {
        record_event('draft_assess_batch', ['source' => $summary['auto'] . ' auto / ' . $summary['review'] . ' review']);
    }
    return $summary;
}

/**
 * Re-score drafts ALREADY in the human queue (recommendation=needs_review, still
 * pending) so a changed rule/threshold applies retroactively. assess_draft upserts
 * the auto_reviews row, so confident drafts flip to auto_approve in place.
 */
function reassess_review_queue(int $limit = 20, int $pauseSec = 2, int $maxTries = 2): array
{
    ensure_auto_review_schema();
    $pdo = db();
    $summary = ['total' => 0, 'auto' => 0, 'review' => 0, 'failed' => 0, 'details' => []];
    if (!$pdo instanceof PDO) {
        return $summary;
    }
    try {
        $rows = $pdo->query("SELECT ar.draft_id AS id, d.draft_payload
            FROM auto_reviews ar
            INNER JOIN ai_drafts d ON d.id = ar.draft_id
            WHERE ar.recommendation = 'needs_review' AND ar.decision = 'pending'
              AND d.status <> 'converted'
            ORDER BY ar.draft_id DESC LIMIT " . max(1, min(40, $limit)))->fetchAll() ?: [];
    } catch (Throwable $exception) {
        return $summary;
    }

    foreach ($rows as $row) {
        if (!ai_usage_allowed()) {
            $summary['details'][] = ['id' => (int) $row['id'], 'ok' => false, 'message' => 'AI 额度用完，已停止。'];
            $summary['failed']++;
            break;
        }
        $payload = json_decode((string) ($row['draft_payload'] ?? '{}'), true) ?: [];
        $title = (string) ($payload['title'] ?? ('草稿 #' . (int) $row['id']));

        $attempt = 1;
        $r = ['ok' => false, 'code' => 'unknown', 'message' => '未执行'];
        while ($attempt <= $maxTries) {
            $r = assess_draft((int) $row['id']);
            if ($r['ok'] || in_array((string) ($r['code'] ?? ''), ['missing', 'provider'], true)) {
                break;
            }
            if ((string) ($r['code'] ?? '') === 'quota') {
                break 2;
            }
            if ($attempt < $maxTries) {
                sleep($attempt * 3);
            }
            $attempt++;
        }

        $summary['total']++;
        if ($r['ok']) {
            ($r['recommendation'] ?? '') === 'auto_approve' ? $summary['auto']++ : $summary['review']++;
        } else {
            $summary['failed']++;
        }
        $summary['details'][] = ['id' => (int) $row['id'], 'title' => $title, 'ok' => $r['ok'], 'message' => $r['message']];

        if ($pauseSec > 0) {
            sleep($pauseSec);
        }
    }

    if (function_exists('record_event')) {
        record_event('draft_reassess_batch', ['source' => $summary['auto'] . ' auto / ' . $summary['review'] . ' review']);
    }
    return $summary;
}

/**
 * Draft ids to feed the staged (AJAX) assessor.
 *   mode 'new'     → freshly generated drafts with no review yet (max 8)
 *   mode 'requeue' → drafts already routed to needs_review/pending (max 20)
 */
function assess_queue_ids(string $mode = 'new'): array
{
    ensure_auto_review_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return [];
    }
    try {
        if ($mode === 'requeue') {
            $sql = "SELECT ar.draft_id AS id
                FROM auto_reviews ar
                INNER JOIN ai_drafts d ON d.id = ar.draft_id
                WHERE ar.decision = 'pending' AND d.status IN ('needs_review', 'reviewed')
                ORDER BY ar.draft_id DESC LIMIT 20";
        } else {
            $sql = "SELECT d.id
                FROM ai_drafts d
                LEFT JOIN auto_reviews ar ON ar.draft_id = d.id
                WHERE d.status = 'generated' AND ar.id IS NULL
                ORDER BY d.id DESC LIMIT 8";
        }
        return array_map('intval', array_column($pdo->query($sql)->fetchAll() ?: [], 'id'));
    } catch (Throwable $exception) {
        return [];
    }
}

function auto_review_for_draft(int $draftId): ?array
{
    ensure_auto_review_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return null;
    }
    try {
        $st = $pdo->prepare('SELECT * FROM auto_reviews WHERE draft_id = :d LIMIT 1');
        $st->execute(['d' => $draftId]);
        $row = $st->fetch();
        if (!$row) {
            return null;
        }
        $row['flags'] = json_decode((string) ($row['flags'] ?? '[]'), true) ?: [];
        return $row;
    } catch (Throwable $exception) {
        return null;
    }
}

/**
 * One-click human decision: approve -> draft approved; reject -> draft rejected.
 */
function record_human_decision(int $draftId, string $decision, string $note = ''): array
{
    ensure_auto_review_schema();
    if (!in_array($decision, ['approved', 'rejected'], true)) {
        return ['ok' => false, 'message' => '无效的决定。'];
    }
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return ['ok' => false, 'message' => '数据库未连接。'];
    }
    $user = function_exists('current_user') ? current_user() : null;
    $by = is_array($user) ? (string) ($user['email'] ?? 'admin') : 'admin';
    if (in_array($by, system_reviewers(), true)) {
        return ['ok' => false, 'message' => '必须由登录的编辑审稿。'];
    }
    try {
        // Never reopen one that is already published (or being published right now).
        $claim = $pdo->prepare("UPDATE ai_drafts SET status = :s WHERE id = :id AND status NOT IN ('converted', 'accepted')");
        $claim->execute(['s' => $decision, 'id' => $draftId]);
        $status = (string) ($pdo->query('SELECT status FROM ai_drafts WHERE id = ' . $draftId)->fetchColumn() ?: '');
        if ($status !== $decision) {
            return ['ok' => false, 'message' => $status === '' ? '草稿不存在。' : '这篇已经发布了。'];
        }
        // A draft written by hand may not have been scored yet.
        $pdo->prepare('INSERT IGNORE INTO auto_reviews (draft_id) VALUES (:d)')->execute(['d' => $draftId]);
        $pdo->prepare('UPDATE auto_reviews SET decision = :dec, decided_by = :by, decided_at = NOW() WHERE draft_id = :d')
            ->execute(['dec' => $decision, 'by' => $by, 'd' => $draftId]);
    } catch (Throwable $exception) {
        return ['ok' => false, 'message' => '保存失败：' . $exception->getMessage()];
    }
    if (function_exists('record_event')) {
        record_event('draft_human_decision', ['source' => $decision]);
    }
    return ['ok' => true, 'message' => $decision === 'approved' ? '已批准，进入已批准状态。' : '已退回。'];
}

function auto_review_summary(): array
{
    ensure_auto_review_schema();
    $pdo = db();
    $out = ['pending_review' => 0, 'auto_approved' => 0, 'human_approved' => 0, 'rejected' => 0, 'unassessed' => 0, 'avg_confidence' => 0, 'threshold' => auto_review_threshold()];
    if (!$pdo instanceof PDO) {
        return $out;
    }
    try {
        $out['pending_review'] = (int) $pdo->query("SELECT COUNT(*) FROM auto_reviews ar INNER JOIN ai_drafts d ON d.id = ar.draft_id WHERE ar.decision='pending' AND d.status IN ('needs_review','generated','reviewed','approved')")->fetchColumn();
        $out['auto_approved'] = (int) $pdo->query("SELECT COUNT(*) FROM auto_reviews WHERE recommendation='auto_approve'")->fetchColumn();
        $out['human_approved'] = (int) $pdo->query("SELECT COUNT(*) FROM auto_reviews WHERE decision='approved' AND decided_by IS NOT NULL AND decided_by NOT IN ('" . implode("','", system_reviewers()) . "')")->fetchColumn();
        $out['rejected'] = (int) $pdo->query("SELECT COUNT(*) FROM auto_reviews WHERE decision='rejected'")->fetchColumn();
        $out['unassessed'] = (int) $pdo->query("SELECT COUNT(*) FROM ai_drafts d LEFT JOIN auto_reviews ar ON ar.draft_id=d.id WHERE d.status='generated' AND ar.id IS NULL")->fetchColumn();
        $avg = $pdo->query('SELECT AVG(confidence) FROM auto_reviews')->fetchColumn();
        $out['avg_confidence'] = $avg !== null ? (int) round((float) $avg) : 0;
    } catch (Throwable $exception) {
    }
    return $out;
}
