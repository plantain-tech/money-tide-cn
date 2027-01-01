<?php

declare(strict_types=1);

/**
 * Sprint 1 · Day 9·5 — Auto-publish + assemble daily category newsletters.
 *
 * Drafts a person approved (editorial_review.php) become PUBLISHED
 * articles; then the day's published articles are auto-assembled into one
 * newsletter issue PER CATEGORY (status 'ready'). Assembling is NOT sending —
 * broadcast stays a separate manual/Sprint-2 step (no auto-send here).
 */

function ensure_auto_publish_schema(): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return;
    }
    // Link an ai_draft to the article it became (idempotent).
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM ai_drafts LIKE 'article_id'")->fetchAll();
        if (!$cols) {
            $pdo->exec('ALTER TABLE ai_drafts ADD COLUMN article_id INT UNSIGNED NULL AFTER status');
        }
    } catch (Throwable $exception) {
    }
    // Tag a newsletter issue with its category + auto flag (idempotent).
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM newsletter_issues LIKE 'category_slug'")->fetchAll();
        if (!$cols) {
            $pdo->exec('ALTER TABLE newsletter_issues ADD COLUMN category_slug VARCHAR(40) NULL');
            $pdo->exec('ALTER TABLE newsletter_issues ADD COLUMN auto_generated TINYINT(1) NOT NULL DEFAULT 0');
        }
    } catch (Throwable $exception) {
    }
    $ensured = true;
}

function estimate_read_time(string $body): int
{
    $chars = mb_strlen(preg_replace('/\s+/u', '', $body) ?? $body, 'UTF-8');
    return max(1, (int) round($chars / 400)); // ~400 zh chars/min
}

/**
 * Publish one approved draft as a real article. Idempotent via draft status.
 * $auto: 自动发布 is asking; allowed only for text that passed its checks, and never recorded as reviewed.
 */
function publish_one_approved_draft(int $draftId, bool $auto = false): array
{
    ensure_auto_publish_schema();
    $draft = ai_draft_by_id($draftId);
    if (!$draft) {
        return ['ok' => false, 'code' => 'missing', 'message' => '草稿不存在。'];
    }
    if ((string) $draft['status'] === 'converted') {
        return ['ok' => true, 'code' => 'exists', 'article_id' => (int) ($draft['article_id'] ?? 0), 'message' => '该草稿已发布。'];
    }
    // The one gate every publishing path goes through: a person approved this draft, or 自动发布 checked it.
    $approvedBy = draft_approved_by($draftId);
    $auto = $auto && $approvedBy === '' && auto_publish_allowed($draftId, (array) $draft['draft_payload']);
    if ($approvedBy === '' && !$auto) {
        return ['ok' => false, 'code' => 'approval', 'message' => '还没有人工批准。'];
    }
    $categoryId = category_id_by_slug((string) $draft['section_slug']);
    if ($categoryId <= 0) {
        return ['ok' => false, 'code' => 'category', 'message' => '找不到对应栏目。'];
    }
    // Claim it first, so a double click or the scheduled run can't publish it twice.
    $release = static function (): void {
    };
    $pdo = db();
    if ($pdo instanceof PDO) {
        try {
            $claim = $pdo->prepare("UPDATE ai_drafts SET status = 'converted' WHERE id = :id AND " . ($auto ? "status IN ('generated', 'needs_review', 'reviewed')" : "status <> 'converted'"));
            $claim->execute(['id' => $draftId]);
            if ($claim->rowCount() < 1) {
                return ['ok' => true, 'code' => 'exists', 'article_id' => 0, 'message' => '该草稿正在发布。'];
            }
            $release = static function () use ($draftId): void {
                update_ai_draft_status($draftId, 'needs_review');
            };
        } catch (Throwable $exception) {
            return ['ok' => false, 'code' => 'db', 'message' => '数据库暂时不可用。'];
        }
    }

    $payload = is_array($draft['draft_payload'] ?? null) ? $draft['draft_payload'] : [];
    $body = $payload['body'] ?? [];
    if (!is_array($body)) {
        $body = [(string) $body];
    }
    $bodyText = implode("\n\n", array_map('strval', $body));
    $title = trim((string) ($payload['title'] ?? '')) !== '' ? trim((string) $payload['title']) : 'AI 草稿';
    $slug = unique_article_slug(slugify($title) ?: ('ai-' . $draftId));

    // The publish checklist requires dek / brief / why_it_matters to be non-empty.
    // The model occasionally omits one, which silently blocked an otherwise
    // AI-approved article from publishing (and the failed draft then stayed
    // status='approved', clogging the ASC publish queue). Backfill any missing
    // field from a sibling field the model did return — and finally from the
    // opening paragraph — so a single gap never stalls auto-publish.
    $firstPara = '';
    foreach ($body as $p) {
        $p = trim((string) $p);
        if ($p !== '') {
            $firstPara = $p;
            break;
        }
    }
    $pick = static function (...$vals): string {
        foreach ($vals as $v) {
            $v = trim((string) $v);
            if ($v !== '') {
                return $v;
            }
        }
        return '';
    };
    $dek = $pick($payload['dek'] ?? '', $payload['social_headline'] ?? '', $payload['brief'] ?? '', mb_substr($firstPara, 0, 60, 'UTF-8'));
    $brief = $pick($payload['brief'] ?? '', $payload['newsletter_blurb'] ?? '', $payload['dek'] ?? '', mb_substr($firstPara, 0, 80, 'UTF-8'));
    $why = $pick($payload['why_it_matters'] ?? '', $payload['newsletter_blurb'] ?? '', $payload['brief'] ?? '', $dek, mb_substr($firstPara, 0, 80, 'UTF-8'));

    $result = save_article([
        'category_id' => $categoryId,
        'status' => 'published',
        'title' => $title,
        'slug' => $slug,
        'dek' => $dek,
        'brief' => $brief,
        'why_it_matters' => $why,
        'body' => $bodyText,
        // Prefer the AI-generated descriptive alt text from the draft; fall back
        // to the title only if the model didn't return one.
        'hero_image_alt' => mb_substr(
            (trim((string) ($payload['image_alt'] ?? '')) !== '' ? (string) $payload['image_alt'] : $title),
            0,
            120,
            'UTF-8'
        ),
        'read_time_minutes' => estimate_read_time($bodyText),
        'tags' => function_exists('derive_article_tags') ? derive_article_tags($payload, (string) $draft['section_slug']) : '',
        'published_at' => date('Y-m-d H:i:s'),
    ]);

    if (empty($result['ok'])) {
        $release();
        return ['ok' => false, 'code' => 'save', 'message' => implode(' ', (array) ($result['errors'] ?? ['发布失败。']))];
    }

    $articleId = (int) $result['id'];
    $pdo = db();
    if ($pdo instanceof PDO) {
        try {
            $pdo->prepare("UPDATE ai_drafts SET status = 'converted', article_id = :a WHERE id = :id")
                ->execute(['a' => $articleId, 'id' => $draftId]);
        } catch (Throwable $exception) {
        }
    }
    if ($auto) {
        db()->prepare("UPDATE auto_reviews SET decision = 'approved', decided_by = ?, decided_at = NOW() WHERE draft_id = ?")->execute([AUTO_PUBLISHER, $draftId]);
    }
    save_article_review($articleId, $approvedBy, describe_sources((array) ($draft['source_links'] ?? [])));
    if (function_exists('record_event')) {
        record_event('draft_published', ['slug' => (string) $draft['section_slug'], 'source' => 'article:' . $articleId]);
    }
    // Picture + 利好/利空 mark. Drawn before the channel posts so their link
    // previews already show it; best-effort — it must never fail the publish.
    try {
        save_article_guide($articleId, $payload);
        save_article_media_note($articleId, $payload, $bodyText);
        draw_article_image_on_publish($articleId, $payload);
    } catch (Throwable $exception) {
    }
    // Day 10·2: auto-post the new article to enabled channels (Telegram).
    // Best-effort — a channel failure must never fail the publish.
    if (function_exists('dispatch_article_to_channels')) {
        try {
            dispatch_article_to_channels([
                'id' => $articleId,
                'slug' => $slug,
                'title' => $title,
                'brief' => (string) ($payload['brief'] ?? ''),
                'body' => $bodyText,
                'social_headline' => (string) ($payload['social_headline'] ?? ''),
                'tags' => (array) ($payload['tags'] ?? []),
                'category_name' => function_exists('category_name_by_slug') ? category_name_by_slug((string) $draft['section_slug']) : '',
            ]);
        } catch (Throwable $exception) {
        }
    }
    return ['ok' => true, 'code' => 'ok', 'article_id' => $articleId, 'title' => $title, 'message' => '已发布文章 #' . $articleId];
}

function publish_approved_drafts(int $limit = 12): array
{
    ensure_auto_publish_schema();
    $pdo = db();
    $summary = ['total' => 0, 'ok' => 0, 'failed' => 0, 'articles' => [], 'details' => []];
    if (!$pdo instanceof PDO) {
        return $summary;
    }
    return_ai_approved_drafts();
    try {
        $rows = $pdo->query("SELECT id FROM ai_drafts WHERE status = 'approved' ORDER BY id ASC LIMIT " . max(1, min(50, $limit)))->fetchAll() ?: [];
    } catch (Throwable $exception) {
        return $summary;
    }
    foreach ($rows as $row) {
        $r = publish_one_approved_draft((int) $row['id']);
        $summary['total']++;
        if ($r['ok']) {
            $summary['ok']++;
            if (!empty($r['article_id'])) {
                $summary['articles'][] = (int) $r['article_id'];
            }
        } else {
            $summary['failed']++;
            // A draft that can't be auto-published must not sit at status
            // 'approved' forever — with ORDER BY id ASC LIMIT it would be retried
            // every cycle and block newer approved drafts behind it. Route it to
            // human review (unless the draft row is simply gone) so the queue
            // keeps flowing and a person can see/fix the problem one.
            if (($r['code'] ?? '') !== 'missing' && function_exists('update_ai_draft_status')) {
                update_ai_draft_status((int) $row['id'], 'needs_review');
            }
        }
        $summary['details'][] = ['draft_id' => (int) $row['id'], 'ok' => $r['ok'], 'message' => $r['message']];
    }
    return $summary;
}

/**
 * Assemble (or refresh) one category's daily newsletter from articles published
 * on $date. Deterministic slug => idempotent (re-runs update the same issue).
 */
function assemble_category_newsletter(string $categorySlug, ?string $date = null): array
{
    ensure_newsletter_issues_schema();
    ensure_auto_publish_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return ['ok' => false, 'message' => '数据库未连接。', 'articles' => 0];
    }
    $date = $date ?: date('Y-m-d');
    // The five life channels share one issue: each has a story a day at most.
    $life = $categorySlug === 'life' || is_life_channel($categorySlug);
    $categoryIds = array_filter(array_map('category_id_by_slug', $life ? array_keys(LIFE_CHANNELS) : [$categorySlug]));
    if (!$categoryIds) {
        return ['ok' => false, 'message' => '未知栏目。', 'articles' => 0];
    }
    $categorySlug = $life ? 'life' : $categorySlug;
    $catName = $life ? '北美生活' : $categorySlug;
    foreach ((function_exists('get_categories') ? get_categories() : []) as $c) {
        if ($c['slug'] === $categorySlug) {
            $catName = (string) $c['name'];
            break;
        }
    }

    // Today's published articles in this category.
    try {
        $st = $pdo->prepare("SELECT id, title, brief, dek FROM articles
            WHERE status = 'published' AND category_id IN (" . implode(',', $categoryIds) . ") AND DATE(published_at) = :d
            ORDER BY published_at ASC, id ASC");
        $st->execute(['d' => $date]);
        $articles = $st->fetchAll() ?: [];
    } catch (Throwable $exception) {
        return ['ok' => false, 'message' => '查询文章失败：' . $exception->getMessage(), 'articles' => 0];
    }
    if (!$articles) {
        return ['ok' => false, 'code' => 'empty', 'message' => '今日无已发布文章。', 'articles' => 0];
    }

    $slug = 'daily-' . $categorySlug . '-' . str_replace('-', '', $date);
    if (slug_is_withdrawn('issue', $slug)) {
        return ['ok' => false, 'code' => 'withdrawn', 'message' => '这一期已撤下，不再更新。', 'articles' => 0];
    }
    $subject = '钱潮·' . $catName . '早报 · ' . $date;
    $intro = '今天「' . $catName . '」栏目精选，' . count($articles) . ' 条值得读的' . ($life ? '消息。' : '信号。');
    $outro = $life ? '内容仅供参考，不构成税务、法律或投资建议。' : '本文内容仅供参考，不构成投资建议。';

    // Find existing auto issue for this category+date, else create.
    $issueId = 0;
    try {
        $f = $pdo->prepare('SELECT id FROM newsletter_issues WHERE slug = :slug LIMIT 1');
        $f->execute(['slug' => $slug]);
        $issueId = (int) ($f->fetchColumn() ?: 0);
    } catch (Throwable $exception) {
    }

    try {
        if ($issueId <= 0) {
            $ins = $pdo->prepare("INSERT INTO newsletter_issues (slug, subject, intro, outro, scheduled_at, status, category_slug, auto_generated)
                VALUES (:slug, :subject, :intro, :outro, :sched, 'ready', :cat, 1)");
            $ins->execute([
                'slug' => $slug, 'subject' => $subject, 'intro' => $intro, 'outro' => $outro,
                'sched' => $date . ' 08:00:00', 'cat' => $categorySlug,
            ]);
            $issueId = (int) $pdo->lastInsertId();
        } else {
            $pdo->prepare("UPDATE newsletter_issues SET subject = :subject, intro = :intro, outro = :outro, category_slug = :cat, auto_generated = 1 WHERE id = :id")
                ->execute(['subject' => $subject, 'intro' => $intro, 'outro' => $outro, 'cat' => $categorySlug, 'id' => $issueId]);
            // Re-sync articles.
            $pdo->prepare('DELETE FROM newsletter_issue_articles WHERE issue_id = :id')->execute(['id' => $issueId]);
        }
    } catch (Throwable $exception) {
        return ['ok' => false, 'message' => '创建早报失败：' . $exception->getMessage(), 'articles' => 0];
    }

    foreach ($articles as $a) {
        add_article_to_issue($issueId, (int) $a['id'], (string) ($a['brief'] ?? $a['dek'] ?? ''));
    }

    return ['ok' => true, 'code' => 'ok', 'issue_id' => $issueId, 'articles' => count($articles), 'category' => $catName, 'message' => $catName . '：' . count($articles) . ' 篇 → 早报 #' . $issueId];
}

function assemble_daily_newsletters(?string $date = null): array
{
    ensure_auto_publish_schema();
    $summary = ['categories' => 0, 'issues' => 0, 'skipped' => 0, 'details' => []];
    foreach (array_merge(split_channels(get_categories())[0], [['slug' => 'life', 'name' => '北美生活']]) as $c) {
        $slug = (string) $c['slug'];
        $r = assemble_category_newsletter($slug, $date);
        $summary['categories']++;
        if ($r['ok']) {
            $summary['issues']++;
            $summary['details'][] = ['category' => (string) $c['name'], 'ok' => true, 'issue_id' => (int) ($r['issue_id'] ?? 0), 'message' => $r['message']];
        } else {
            $summary['skipped']++;
            $summary['details'][] = ['category' => (string) $c['name'], 'ok' => false, 'message' => $r['message']];
        }
    }
    return $summary;
}

/**
 * One run = publish all approved drafts, then assemble every category's daily
 * newsletter. This is the D9·5 orchestration (and the cron entry for D9·6).
 */
function run_auto_publish_and_assemble(int $publishLimit = 12, ?string $date = null): array
{
    $publish = publish_approved_drafts($publishLimit);
    $assemble = assemble_daily_newsletters($date);
    if (function_exists('record_event')) {
        record_event('auto_publish_run', ['source' => $publish['ok'] . ' published / ' . $assemble['issues'] . ' issues']);
    }
    // Day 10·2: once per run, post a daily digest (links to today's articles) to
    // enabled channels. Idempotent (one per day per channel) + best-effort.
    if (function_exists('dispatch_daily_digest_to_channels')) {
        try {
            dispatch_daily_digest_to_channels($date);
        } catch (Throwable $exception) {
        }
    }
    // Freshness sweep — runs once per publish cycle on every path (relay, monolithic,
    // dry-run, manual), so stale backlog never rots into garbage.
    $cleanup = function_exists('pipeline_cleanup') ? pipeline_cleanup() : ['news' => 0, 'clusters' => 0, 'drafts' => 0];
    return ['publish' => $publish, 'assemble' => $assemble, 'cleanup' => $cleanup];
}

function auto_publish_summary(): array
{
    ensure_auto_publish_schema();
    $pdo = db();
    $out = ['approved_pending' => 0, 'published_today' => 0, 'issues_today' => 0, 'total_published' => 0];
    if (!$pdo instanceof PDO) {
        return $out;
    }
    try {
        $out['approved_pending'] = (int) $pdo->query("SELECT COUNT(*) FROM ai_drafts WHERE status = 'approved'")->fetchColumn();
        $out['published_today'] = (int) $pdo->query("SELECT COUNT(*) FROM articles WHERE status = 'published' AND DATE(published_at) = CURDATE()")->fetchColumn();
        $out['issues_today'] = (int) $pdo->query("SELECT COUNT(*) FROM newsletter_issues WHERE auto_generated = 1 AND slug LIKE CONCAT('daily-%-', DATE_FORMAT(CURDATE(), '%Y%m%d'))")->fetchColumn();
        $out['total_published'] = (int) $pdo->query("SELECT COUNT(*) FROM articles WHERE status = 'published'")->fetchColumn();
    } catch (Throwable $exception) {
    }
    return $out;
}
