<?php

declare(strict_types=1);

function ensure_newsletter_issues_schema(): void
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS newsletter_issues (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(120) NULL,
            subject VARCHAR(255) NOT NULL,
            intro TEXT NULL,
            outro TEXT NULL,
            status ENUM('draft','ready','scheduled','sent','archived') NOT NULL DEFAULT 'draft',
            scheduled_at DATETIME NULL,
            sent_at DATETIME NULL,
            created_by_user_id INT UNSIGNED NULL,
            recipients_count INT UNSIGNED NOT NULL DEFAULT 0,
            sent_count INT UNSIGNED NOT NULL DEFAULT 0,
            failed_count INT UNSIGNED NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_newsletter_issue_status (status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        try {
            $pdo->exec("ALTER TABLE newsletter_issues MODIFY status ENUM('draft','ready','scheduled','sent','archived') NOT NULL DEFAULT 'draft'");
        } catch (Throwable $exception) {
        }
        try {
            $cols = $pdo->query("SHOW COLUMNS FROM newsletter_issues LIKE 'slug'")->fetchAll();
            if (!$cols) {
                $pdo->exec("ALTER TABLE newsletter_issues ADD COLUMN slug VARCHAR(120) NULL AFTER id");
            }
        } catch (Throwable $exception) {
        }
        try {
            if (!$pdo->query("SHOW COLUMNS FROM newsletter_issues LIKE 'withdrawn_at'")->fetchAll()) {
                $pdo->exec("ALTER TABLE newsletter_issues ADD COLUMN withdrawn_at DATETIME NULL");
            }
        } catch (Throwable $exception) {
        }
        try {
            $pdo->exec("ALTER TABLE newsletter_issues ADD UNIQUE KEY uniq_newsletter_slug (slug)");
        } catch (Throwable $exception) {
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS newsletter_issue_articles (
            issue_id INT UNSIGNED NOT NULL,
            article_id INT UNSIGNED NOT NULL,
            position INT UNSIGNED NOT NULL DEFAULT 0,
            blurb VARCHAR(500) NULL,
            PRIMARY KEY (issue_id, article_id),
            INDEX idx_issue_articles_position (issue_id, position)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS newsletter_sends (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            issue_id INT UNSIGNED NOT NULL,
            email VARCHAR(255) NOT NULL,
            send_type ENUM('test','broadcast') NOT NULL DEFAULT 'broadcast',
            status ENUM('queued','sent','failed','skipped') NOT NULL DEFAULT 'queued',
            error_message VARCHAR(500) NULL,
            provider_message VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_sends_issue (issue_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        try {
            $cols = $pdo->query("SHOW COLUMNS FROM newsletter_sends LIKE 'send_type'")->fetchAll();
            if (!$cols) {
                $pdo->exec("ALTER TABLE newsletter_sends ADD COLUMN send_type ENUM('test','broadcast') NOT NULL DEFAULT 'broadcast' AFTER email");
            }
        } catch (Throwable $exception) {
        }
        try {
            $cols = $pdo->query("SHOW COLUMNS FROM newsletter_sends LIKE 'provider_message'")->fetchAll();
            if (!$cols) {
                $pdo->exec("ALTER TABLE newsletter_sends ADD COLUMN provider_message VARCHAR(255) NULL AFTER error_message");
            }
        } catch (Throwable $exception) {
        }
    } catch (Throwable $exception) {
    }
}

function newsletter_issue_form_defaults(): array
{
    return [
        'subject' => '钱潮早报 · ' . date('Y年n月j日'),
        'intro' => '',
        'outro' => '本邮件由钱潮 Money Tide 自动生成。回复邮件可联系编辑部。',
        'scheduled_at' => '',
    ];
}

function newsletter_issues(array $filters = []): array
{
    ensure_newsletter_issues_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return [];
    }
    $sql = 'SELECT id, slug, subject, intro, outro, status, scheduled_at, sent_at, recipients_count, sent_count, failed_count, created_at, updated_at
            FROM newsletter_issues WHERE 1 = 1';
    $params = [];
    if (!empty($filters['status'])) {
        $sql .= ' AND status = :status';
        $params['status'] = $filters['status'];
    }
    if (!empty($filters['scheduled'])) {
        if ($filters['scheduled'] === 'today') {
            $sql .= ' AND DATE(scheduled_at) = CURDATE()';
        } elseif ($filters['scheduled'] === 'upcoming') {
            $sql .= ' AND scheduled_at >= NOW()';
        } elseif ($filters['scheduled'] === 'overdue') {
            $sql .= " AND scheduled_at < NOW() AND status IN ('draft','ready','scheduled')";
        } elseif ($filters['scheduled'] === 'unscheduled') {
            $sql .= ' AND scheduled_at IS NULL';
        }
    }
    $sql .= !empty($filters['scheduled'])
        ? ' ORDER BY COALESCE(scheduled_at, created_at) ASC, id DESC LIMIT 100'
        : ' ORDER BY created_at DESC, id DESC LIMIT 100';
    try {
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    } catch (Throwable $exception) {
        return [];
    }
}

function newsletter_issue_by_id(int $id): ?array
{
    ensure_newsletter_issues_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return null;
    }
    try {
        $statement = $pdo->prepare('SELECT * FROM newsletter_issues WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);
        $issue = $statement->fetch();
        if (!$issue) {
            return null;
        }
        $issue['articles'] = newsletter_issue_articles($id);
        return $issue;
    } catch (Throwable $exception) {
        return null;
    }
}

/** $publicOnly leaves out articles readers can't open, such as withdrawn ones. */
function newsletter_issue_articles(int $issueId, bool $publicOnly = false): array
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return [];
    }
    try {
        $statement = $pdo->prepare("SELECT a.id, a.slug, a.title, a.dek, a.brief, a.hero_image_path, a.status,
                                          c.name AS category_name, c.slug AS category_slug,
                                          ia.position, ia.blurb
                                   FROM newsletter_issue_articles ia
                                   INNER JOIN articles a ON a.id = ia.article_id
                                   INNER JOIN categories c ON c.id = a.category_id
                                   WHERE ia.issue_id = :issue_id" . ($publicOnly ? " AND a.status = 'published'" : '') . "
                                   ORDER BY ia.position ASC, a.id ASC");
        $statement->execute(['issue_id' => $issueId]);
        return $statement->fetchAll() ?: [];
    } catch (Throwable $exception) {
        return [];
    }
}

function save_newsletter_issue(array $input, ?int $id = null): array
{
    ensure_newsletter_issues_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return ['ok' => false, 'errors' => ['数据库未连接。']];
    }
    $subject = trim((string) ($input['subject'] ?? ''));
    if ($subject === '') {
        return ['ok' => false, 'errors' => ['邮件标题不能为空。']];
    }
    ['subject' => $subject, 'intro' => $intro, 'outro' => $outro] = company_names_fields([
        'subject' => $subject, 'intro' => trim((string) ($input['intro'] ?? '')), 'outro' => trim((string) ($input['outro'] ?? '')),
    ], company_scan_tables()['newsletter_issues'][1]);
    $scheduledAt = trim((string) ($input['scheduled_at'] ?? ''));
    if ($scheduledAt !== '' && strlen($scheduledAt) <= 16) {
        $scheduledAt = str_replace('T', ' ', $scheduledAt) . ':00';
    }
    if ($scheduledAt === '') {
        $scheduledAt = null;
    }

    try {
        $slug = generate_newsletter_slug($subject, $id);
        if ($id === null) {
            $userId = (int) (current_user()['id'] ?? 0);
            $statement = $pdo->prepare('INSERT INTO newsletter_issues (slug, subject, intro, outro, scheduled_at, created_by_user_id, status)
                VALUES (:slug, :subject, :intro, :outro, :scheduled_at, :created_by, "draft")');
            $statement->execute([
                'slug' => $slug,
                'subject' => $subject,
                'intro' => $intro,
                'outro' => $outro,
                'scheduled_at' => $scheduledAt,
                'created_by' => $userId > 0 ? $userId : null,
            ]);
            return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
        }
        $statement = $pdo->prepare('UPDATE newsletter_issues SET subject = :subject, intro = :intro, outro = :outro, scheduled_at = :scheduled_at, slug = COALESCE(slug, :slug) WHERE id = :id');
        $statement->execute([
            'subject' => $subject,
            'intro' => $intro,
            'outro' => $outro,
            'scheduled_at' => $scheduledAt,
            'slug' => $slug,
            'id' => $id,
        ]);
        return ['ok' => true, 'id' => $id];
    } catch (Throwable $exception) {
        return ['ok' => false, 'errors' => ['保存失败：' . $exception->getMessage()]];
    }
}

function generate_newsletter_slug(string $subject, ?int $ignoreId = null): string
{
    $base = 'issue-' . date('Ymd');
    $latin = preg_replace('/[^a-z0-9]+/i', '-', strtolower($subject)) ?: '';
    $latin = trim($latin, '-');
    if ($latin !== '') {
        $base .= '-' . substr($latin, 0, 60);
    }
    $base = trim($base, '-');
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return $base;
    }
    $candidate = $base;
    $suffix = 2;
    try {
        while (true) {
            $sql = 'SELECT id FROM newsletter_issues WHERE slug = :slug';
            $params = ['slug' => $candidate];
            if ($ignoreId !== null) {
                $sql .= ' AND id <> :id';
                $params['id'] = $ignoreId;
            }
            $sql .= ' LIMIT 1';
            $statement = $pdo->prepare($sql);
            $statement->execute($params);
            if (!$statement->fetch()) {
                return $candidate;
            }
            $candidate = $base . '-' . $suffix;
            $suffix++;
            if ($suffix > 50) {
                return $base . '-' . substr((string) time(), -4);
            }
        }
    } catch (Throwable $exception) {
        return $base;
    }
}

function transition_newsletter_status(int $id, string $next): array
{
    $allowed = ['draft', 'ready', 'scheduled', 'sent', 'archived'];
    if (!in_array($next, $allowed, true)) {
        return ['ok' => false, 'message' => '未知状态。'];
    }
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return ['ok' => false, 'message' => '数据库未连接。'];
    }
    try {
        $pdo->prepare('UPDATE newsletter_issues SET status = :status WHERE id = :id')
            ->execute(['status' => $next, 'id' => $id]);
        return ['ok' => true];
    } catch (Throwable $exception) {
        return ['ok' => false, 'message' => $exception->getMessage()];
    }
}

function newsletter_schedule_segments(): array
{
    return [
        'today' => '今天待发',
        'upcoming' => '未来排期',
        'overdue' => '已经逾期',
        'unscheduled' => '未排期',
    ];
}

function newsletter_schedule_summary(): array
{
    ensure_newsletter_issues_schema();
    $pdo = db();
    $summary = ['today' => 0, 'upcoming' => 0, 'overdue' => 0, 'unscheduled' => 0];
    if (!$pdo instanceof PDO) {
        return $summary;
    }
    try {
        $summary['today'] = (int) $pdo->query("SELECT COUNT(*) FROM newsletter_issues WHERE DATE(scheduled_at) = CURDATE() AND status IN ('ready','scheduled')")->fetchColumn();
        $summary['upcoming'] = (int) $pdo->query("SELECT COUNT(*) FROM newsletter_issues WHERE scheduled_at >= NOW() AND status IN ('draft','ready','scheduled')")->fetchColumn();
        $summary['overdue'] = (int) $pdo->query("SELECT COUNT(*) FROM newsletter_issues WHERE scheduled_at < NOW() AND status IN ('draft','ready','scheduled')")->fetchColumn();
        $summary['unscheduled'] = (int) $pdo->query("SELECT COUNT(*) FROM newsletter_issues WHERE scheduled_at IS NULL AND status IN ('draft','ready','scheduled')")->fetchColumn();
    } catch (Throwable $exception) {
    }
    return $summary;
}

function scheduled_newsletter_queue(array $filters = []): array
{
    $filters['scheduled'] = $filters['scheduled'] ?? 'today';
    return newsletter_issues($filters);
}

function newsletter_presend_checklist(array $issue): array
{
    $articles = $issue['articles'] ?? newsletter_issue_articles((int) ($issue['id'] ?? 0));
    $scheduledAt = (string) ($issue['scheduled_at'] ?? '');
    $intro = trim((string) ($issue['intro'] ?? ''));
    $outro = trim((string) ($issue['outro'] ?? ''));
    $subject = trim((string) ($issue['subject'] ?? ''));
    $provider = function_exists('email_provider_status') ? email_provider_status() : ['ready' => false];
    $fromAddress = (string) ($provider['from_address'] ?? '');
    $fromDomain = strpos($fromAddress, '@') !== false ? substr(strrchr($fromAddress, '@') ?: '', 1) : '';
    $hasReadableBlurb = count($articles) > 0;
    foreach ($articles as $article) {
        if (trim((string) ($article['blurb'] ?? $article['brief'] ?? '')) === '') {
            $hasReadableBlurb = false;
            break;
        }
    }
    $activeSubscribers = function_exists('db_count') ? db_count('subscribers', "status = 'active'") : 0;

    return [
        ['label' => '邮件标题已填写', 'ok' => $subject !== '', 'tip' => '早报需要一个清晰的邮件标题。'],
        ['label' => '至少选择一篇文章', 'ok' => count($articles) > 0, 'tip' => '发送前请先加入已发布文章。'],
        ['label' => '开场导语已填写', 'ok' => $intro !== '', 'tip' => '可以使用 AI 助手生成，也可以手动写一段简短导语。'],
        ['label' => '每篇文章有推荐语或摘要', 'ok' => $hasReadableBlurb, 'tip' => '建议至少为重点文章写推荐语，收件箱里更容易扫读。'],
        ['label' => '页脚/结尾已保留', 'ok' => $outro !== '', 'tip' => '请保留退订和上下文说明。'],
        ['label' => '排期时间已设置', 'ok' => $scheduledAt !== '', 'tip' => '排期只用于人工提醒，不会自动发送。'],
        ['label' => '状态为可发送或已排期', 'ok' => in_array((string) ($issue['status'] ?? ''), ['ready', 'scheduled'], true), 'tip' => '广播前请先从草稿推进到可发送或已排期。'],
        ['label' => '存在 active 订阅者', 'ok' => $activeSubscribers > 0, 'tip' => '当前 active 订阅者：' . $activeSubscribers . '。'],
        ['label' => '邮件服务可用', 'ok' => !empty($provider['ready']), 'tip' => '测试期可以使用日志模式；真实发送需要配置邮件服务密钥。'],
        ['label' => '发件人地址已使用钱潮域名', 'ok' => $fromAddress !== '' && str_ends_with($fromAddress, '@' . site_host()), 'tip' => '当前发件人：' . ($fromAddress !== '' ? $fromAddress : '未配置')],
        ['label' => '域名发件认证已准备', 'ok' => $fromDomain === site_host(), 'tip' => 'Brevo 中应显示 DKIM 和 DMARC 为绿色。'],
        ['label' => '退订与偏好链接会自动加入', 'ok' => function_exists('generate_unsubscribe_token'), 'tip' => '正式广播会按每位收件人生成一键退订和订阅偏好链接。'],
    ];
}

function newsletter_checklist_ready(array $checklist): bool
{
    foreach ($checklist as $item) {
        if (empty($item['ok'])) {
            return false;
        }
    }
    return count($checklist) > 0;
}

function newsletter_delivery_summary(int $issueId): array
{
    ensure_newsletter_issues_schema();
    $pdo = db();
    $summary = [
        'test_sent' => 0,
        'test_failed' => 0,
        'broadcast_sent' => 0,
        'broadcast_failed' => 0,
        'latest_error' => '',
    ];
    if (!$pdo instanceof PDO) {
        return $summary;
    }
    try {
        $statement = $pdo->prepare("SELECT send_type, status, COUNT(*) AS total
            FROM newsletter_sends
            WHERE issue_id = :id
            GROUP BY send_type, status");
        $statement->execute(['id' => $issueId]);
        foreach ($statement->fetchAll() ?: [] as $row) {
            $key = ((string) $row['send_type']) . '_' . ((string) $row['status']);
            if (array_key_exists($key, $summary)) {
                $summary[$key] = (int) $row['total'];
            }
        }
        $errorStmt = $pdo->prepare("SELECT error_message
            FROM newsletter_sends
            WHERE issue_id = :id AND status = 'failed' AND error_message IS NOT NULL
            ORDER BY created_at DESC, id DESC
            LIMIT 1");
        $errorStmt->execute(['id' => $issueId]);
        $summary['latest_error'] = (string) ($errorStmt->fetchColumn() ?: '');
    } catch (Throwable $exception) {
    }
    return $summary;
}

function newsletter_ready_to_send_today(): array
{
    return scheduled_newsletter_queue(['scheduled' => 'today']);
}

function public_newsletter_archive(int $limit = 30): array
{
    ensure_newsletter_issues_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return [];
    }
    try {
        // 'sent'/'archived' = manually broadcast issues; auto-generated 'ready'
        // issues are the autonomous daily 早报 — publish them to the public
        // archive too (autonomous mode never email-sends them, by the human gate).
        $statement = $pdo->query("SELECT id, slug, subject, intro, sent_at, created_at, status
            FROM newsletter_issues
            WHERE (status IN ('sent', 'archived') OR (status = 'ready' AND auto_generated = 1))
              AND withdrawn_at IS NULL
              AND EXISTS (SELECT 1 FROM newsletter_issue_articles ia INNER JOIN articles a ON a.id = ia.article_id
                          WHERE ia.issue_id = newsletter_issues.id AND a.status = 'published')
            ORDER BY COALESCE(sent_at, created_at) DESC
            LIMIT " . (int) $limit);
        return $statement->fetchAll() ?: [];
    } catch (Throwable $exception) {
        return [];
    }
}

function public_newsletter_issue(string $slug): ?array
{
    ensure_newsletter_issues_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return null;
    }
    try {
        $statement = $pdo->prepare("SELECT * FROM newsletter_issues WHERE slug = :slug AND withdrawn_at IS NULL AND (status IN ('sent','archived') OR (status = 'ready' AND auto_generated = 1)) LIMIT 1");
        $statement->execute(['slug' => $slug]);
        $issue = $statement->fetch();
        if (!$issue) {
            return null;
        }
        $issue['articles'] = newsletter_issue_articles((int) $issue['id'], true);
        return $issue['articles'] ? $issue : null;
    } catch (Throwable $exception) {
        return null;
    }
}

function add_article_to_issue(int $issueId, int $articleId, string $blurb = ''): array
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return ['ok' => false, 'message' => '数据库未连接。'];
    }
    try {
        $existing = $pdo->prepare('SELECT MAX(position) FROM newsletter_issue_articles WHERE issue_id = :id');
        $existing->execute(['id' => $issueId]);
        $next = (int) $existing->fetchColumn() + 1;
        $statement = $pdo->prepare('INSERT INTO newsletter_issue_articles (issue_id, article_id, position, blurb)
            VALUES (:issue_id, :article_id, :position, :blurb)
            ON DUPLICATE KEY UPDATE position = VALUES(position), blurb = VALUES(blurb)');
        $statement->execute([
            'issue_id' => $issueId,
            'article_id' => $articleId,
            'position' => $next,
            'blurb' => company_names_fields(['blurb' => mb_substr($blurb, 0, 500, 'UTF-8')], ['blurb' => [false, 500]])['blurb'],
        ]);
        return ['ok' => true];
    } catch (Throwable $exception) {
        return ['ok' => false, 'message' => $exception->getMessage()];
    }
}

function remove_article_from_issue(int $issueId, int $articleId): bool
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return false;
    }
    try {
        $statement = $pdo->prepare('DELETE FROM newsletter_issue_articles WHERE issue_id = :issue_id AND article_id = :article_id');
        return $statement->execute(['issue_id' => $issueId, 'article_id' => $articleId]);
    } catch (Throwable $exception) {
        return false;
    }
}

function delete_newsletter_issue(int $id): bool
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return false;
    }
    try {
        $pdo->prepare('DELETE FROM newsletter_issue_articles WHERE issue_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM newsletter_sends WHERE issue_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM newsletter_issues WHERE id = :id')->execute(['id' => $id]);
        return true;
    } catch (Throwable $exception) {
        return false;
    }
}

function publishable_articles_for_issue(int $issueId): array
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return [];
    }
    try {
        $statement = $pdo->prepare("SELECT a.id, a.slug, a.title, a.dek, c.name AS category_name
            FROM articles a
            INNER JOIN categories c ON c.id = a.category_id
            WHERE a.status = 'published'
              AND a.id NOT IN (SELECT article_id FROM newsletter_issue_articles WHERE issue_id = :issue_id)
            ORDER BY a.published_at DESC, a.id DESC
            LIMIT 30");
        $statement->execute(['issue_id' => $issueId]);
        return $statement->fetchAll() ?: [];
    } catch (Throwable $exception) {
        return [];
    }
}

function render_newsletter_issue_html(array $issue, string $recipientEmail = ''): string
{
    $subject = (string) ($issue['subject'] ?? '');
    $intro = (string) ($issue['intro'] ?? '');
    $outro = (string) ($issue['outro'] ?? '');
    $articles = array_filter($issue['articles'] ?? [], static fn (array $a): bool => ($a['status'] ?? '') !== 'archived');
    $baseUrl = site_base_url();
    $siteHost = htmlspecialchars(site_host(), ENT_QUOTES, "UTF-8");
    $unsubscribeUrl = '';
    if ($recipientEmail !== '' && function_exists('generate_unsubscribe_token')) {
        $unsubscribeUrl = $baseUrl . '/unsubscribe?token=' . rawurlencode(generate_unsubscribe_token($recipientEmail));
    }

    $blocks = '';
    foreach ($articles as $article) {
        $url = $baseUrl . '/article/' . htmlspecialchars((string) $article['slug'], ENT_QUOTES, 'UTF-8');
        $title = htmlspecialchars((string) $article['title'], ENT_QUOTES, 'UTF-8');
        $dek = htmlspecialchars((string) ($article['dek'] ?? ''), ENT_QUOTES, 'UTF-8');
        $category = htmlspecialchars((string) ($article['category_name'] ?? ''), ENT_QUOTES, 'UTF-8');
        $blurb = htmlspecialchars((string) ($article['blurb'] ?? $article['brief'] ?? ''), ENT_QUOTES, 'UTF-8');
        $blocks .= <<<HTML
<table cellpadding="0" cellspacing="0" border="0" width="100%" style="margin: 0 0 28px;">
<tr><td style="border-left: 4px solid #dcff00; padding: 0 0 0 14px;">
<p style="margin:0 0 4px;font-size:12px;color:#666;text-transform:uppercase;letter-spacing:1px;">{$category}</p>
<h2 style="margin:0 0 8px;font-size:20px;line-height:1.3;"><a href="{$url}" style="color:#0a0a0a;text-decoration:none;">{$title}</a></h2>
<p style="margin:0 0 8px;color:#444;line-height:1.5;">{$dek}</p>
<p style="margin:0 0 10px;color:#666;line-height:1.5;font-size:14px;">{$blurb}</p>
<a href="{$url}" style="color:#0a0a0a;border-bottom:2px solid #dcff00;font-weight:700;text-decoration:none;">阅读全文 →</a>
</td></tr></table>
HTML;
    }

    $subjectHtml = htmlspecialchars($subject, ENT_QUOTES, 'UTF-8');
    $introHtml = nl2br(htmlspecialchars($intro, ENT_QUOTES, 'UTF-8'));
    $outroHtml = nl2br(htmlspecialchars($outro, ENT_QUOTES, 'UTF-8'));
    // Day 10·5: native sponsor slot (disclosed) in the email template.
    $sponsorHtml = function_exists('monetize_sponsor_html') ? monetize_sponsor_html('email') : '';
    $blocks .= $sponsorHtml;

    $footerExtra = '';
    if ($unsubscribeUrl !== '') {
        $unsubscribeSafe = htmlspecialchars($unsubscribeUrl, ENT_QUOTES, 'UTF-8');
        $footerExtra = '<br><a href="' . $unsubscribeSafe . '" style="color:#dcff00;text-decoration:underline;">一键退订</a> · <a href="' . $baseUrl . '/account" style="color:#dcff00;text-decoration:underline;">订阅偏好</a>';
    }

    return <<<HTML
<!doctype html>
<html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{$subjectHtml}</title></head>
<body style="margin:0;padding:0;background:#f6f4ee;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'PingFang SC','Microsoft YaHei',sans-serif;">
<table cellpadding="0" cellspacing="0" border="0" width="100%" style="background:#f6f4ee;padding:24px 0;">
<tr><td align="center">
<table cellpadding="0" cellspacing="0" border="0" width="600" style="width:100%;max-width:600px;background:#ffffff;border:2px solid #0a0a0a;box-sizing:border-box;">
<tr><td style="padding:24px 28px;border-bottom:2px solid #0a0a0a;">
<p style="margin:0;font-size:12px;letter-spacing:2px;text-transform:uppercase;color:#666;">钱潮早报 · Money Tide</p>
<h1 style="margin:6px 0 0;font-size:24px;line-height:1.3;">{$subjectHtml}</h1>
</td></tr>
<tr><td style="padding:22px 28px;">
<div style="color:#0a0a0a;line-height:1.6;margin-bottom:24px;">{$introHtml}</div>
{$blocks}
<div style="color:#666;line-height:1.6;font-size:13px;border-top:2px dashed #0a0a0a;padding-top:18px;">{$outroHtml}</div>
</td></tr>
<tr><td style="padding:16px 28px;background:#0a0a0a;color:#f6f4ee;font-size:12px;text-align:center;">
钱潮 Money Tide · <a href="{$baseUrl}" style="color:#dcff00;text-decoration:none;">{$siteHost}</a>{$footerExtra}
</td></tr>
</table>
</td></tr></table>
</body></html>
HTML;
}

function email_provider_status(): array
{
    $provider = (string) app_config('email.provider', 'log');
    $apiKey = (string) app_config('email.api_key', '');
    $from = (string) app_config('email.from_address', '');
    $ready = $provider === 'log' || ($apiKey !== '' && $from !== '');
    $realProvider = $provider !== 'log';
    return [
        'provider' => $provider,
        'from_address' => $from,
        'from_name' => (string) app_config('email.from_name', '钱潮 Money Tide'),
        'ready' => $ready,
        'real_provider' => $realProvider,
        'message' => $ready
            ? ($realProvider ? '真实邮件投递已配置：' . $provider : '当前是 log 模式：只记录，不会真正发送。')
            : '请在部署 Secrets 配置 EMAIL_PROVIDER、EMAIL_API_KEY、EMAIL_FROM_ADDRESS。',
    ];
}

/**
 * Contact-form submission → email to the admin inbox via the configured
 * provider (Brevo), with the visitor's email as Reply-To so the admin can
 * reply directly. Honeypot + validation guard against spam.
 */
function send_contact_message(array $input): array
{
    // Honeypot: real users leave this hidden field empty.
    if (trim((string) ($input['website'] ?? '')) !== '') {
        return ['ok' => true, 'message' => '已收到。']; // silently drop bots
    }
    $name = trim((string) ($input['name'] ?? ''));
    $email = trim((string) ($input['email'] ?? ''));
    $subject = trim((string) ($input['subject'] ?? ''));
    $message = trim((string) ($input['message'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => '请填写有效的邮箱，方便我们回复你。'];
    }
    if (mb_strlen($message, 'UTF-8') < 5) {
        return ['ok' => false, 'message' => '留言太短了，请多写几句。'];
    }

    $provider = function_exists('email_provider_status') ? email_provider_status() : ['ready' => false];
    if (empty($provider['ready'])) {
        return ['ok' => false, 'message' => '邮件服务暂未配置，请直接发邮件给我们。'];
    }

    // Deliver straight to the real inbox (Gmail MX is reliable). Routing through
    // newsletter@…subdomain has no working MX → Brevo defers with "connection
    // timeout". Override with the email.contact_to secret if you set up a mailbox.
    $to = (string) app_config('email.contact_to', 'plantain.tech@gmail.com');
    $esc = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $html = '<div style="font-family:system-ui,sans-serif;max-width:560px">'
        . '<h2 style="margin:0 0 12px">钱潮 Money Tide · 网站留言</h2>'
        . '<p><strong>称呼：</strong>' . $esc($name !== '' ? $name : '（未填）') . '</p>'
        . '<p><strong>邮箱：</strong>' . $esc($email) . '</p>'
        . '<p><strong>主题：</strong>' . $esc($subject !== '' ? $subject : '（未填）') . '</p>'
        . '<p><strong>留言：</strong></p>'
        . '<div style="white-space:pre-wrap;border-left:3px solid #dcff00;padding:8px 12px;background:#faf7ef">'
        . nl2br($esc($message)) . '</div>'
        . '<p style="color:#999;font-size:12px;margin-top:18px">直接回复本邮件即可联系该访客（Reply-To 已设为其邮箱）。</p></div>';

    // Persist first so the message is never lost even if the notification email
    // fails — the admin replies from the in-site console (no mailbox needed).
    $stored = store_contact_message($name, $email, $subject, $message);

    $subjectLine = '【钱潮·联系】' . ($subject !== '' ? $subject : '网站留言') . '（来自 ' . ($name !== '' ? $name : $email) . '）';
    // Best-effort heads-up to the admin inbox; delivery is not required for success.
    @send_email_via_provider($to, $subjectLine, $html, $email);

    return $stored
        ? ['ok' => true, 'message' => '已收到，感谢你的留言！我们会尽快回复。']
        : ['ok' => false, 'message' => '提交失败，请稍后重试或直接发邮件给我们。'];
}

/** Contact-message store: every submission lands here for the admin reply tool. */
function ensure_contact_schema(): void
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
        $pdo->exec("CREATE TABLE IF NOT EXISTS contact_messages (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NULL,
            email VARCHAR(190) NOT NULL,
            subject VARCHAR(200) NULL,
            message TEXT NOT NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'new',
            reply_body TEXT NULL,
            replied_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            kind VARCHAR(20) NULL,
            INDEX idx_contact_status (status),
            INDEX idx_contact_time (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if (!$pdo->query("SHOW COLUMNS FROM contact_messages LIKE 'kind'")->fetchAll()) {
            $pdo->exec('ALTER TABLE contact_messages ADD COLUMN kind VARCHAR(20) NULL');
        }
        $ensured = true;
    } catch (Throwable $exception) {
    }
}

/** $kind is 'copyright' for take-down requests, empty for ordinary messages. */
function store_contact_message(string $name, string $email, string $subject, string $message, string $kind = ''): bool
{
    ensure_contact_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return false;
    }
    try {
        $stmt = $pdo->prepare('INSERT INTO contact_messages (name, email, subject, message, status, kind) VALUES (?, ?, ?, ?, \'new\', ?)');
        $stmt->execute([
            $name !== '' ? mb_substr($name, 0, 120) : null,
            $email,
            $subject !== '' ? mb_substr($subject, 0, 200) : null,
            $message,
            $kind !== '' ? $kind : null,
        ]);
        return true;
    } catch (Throwable $exception) {
        return false;
    }
}

/** List contact messages, newest first. $status: '' = all, or new|replied|archived. */
function admin_contact_messages(string $status = '', int $limit = 100): array
{
    ensure_contact_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return [];
    }
    try {
        $limit = max(1, min(500, $limit));
        if ($status !== '' && in_array($status, ['new', 'replied', 'archived'], true)) {
            $stmt = $pdo->prepare('SELECT * FROM contact_messages WHERE status = ? ORDER BY created_at DESC LIMIT ' . $limit);
            $stmt->execute([$status]);
        } else {
            $stmt = $pdo->query('SELECT * FROM contact_messages ORDER BY created_at DESC LIMIT ' . $limit);
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $exception) {
        return [];
    }
}

function contact_message_get(int $id): ?array
{
    ensure_contact_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return null;
    }
    try {
        $stmt = $pdo->prepare('SELECT * FROM contact_messages WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $exception) {
        return null;
    }
}

/** Counts per status, for the inbox badge. */
function contact_message_counts(): array
{
    ensure_contact_schema();
    $out = ['new' => 0, 'replied' => 0, 'archived' => 0, 'total' => 0];
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return $out;
    }
    try {
        foreach ($pdo->query('SELECT status, COUNT(*) c FROM contact_messages GROUP BY status') as $row) {
            $s = (string) $row['status'];
            if (isset($out[$s])) {
                $out[$s] = (int) $row['c'];
            }
            $out['total'] += (int) $row['c'];
        }
    } catch (Throwable $exception) {
    }
    return $out;
}

function set_contact_message_status(int $id, string $status): bool
{
    if (!in_array($status, ['new', 'replied', 'archived'], true)) {
        return false;
    }
    ensure_contact_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return false;
    }
    try {
        $stmt = $pdo->prepare('UPDATE contact_messages SET status = ? WHERE id = ?');
        $stmt->execute([$status, $id]);
        return true;
    } catch (Throwable $exception) {
        return false;
    }
}

/**
 * Reply to a visitor from inside the admin console — the site sends the email
 * via Brevo, FROM the brand address (newsletter@…), TO the visitor. The visitor
 * never sees a personal Gmail. Records the reply and marks the thread replied.
 */
function reply_to_contact_message(int $id, string $replyBody): array
{
    $msg = contact_message_get($id);
    if ($msg === null) {
        return ['ok' => false, 'message' => '留言不存在。'];
    }
    $replyBody = trim($replyBody);
    if (mb_strlen($replyBody, 'UTF-8') < 2) {
        return ['ok' => false, 'message' => '回复内容太短了。'];
    }
    $to = (string) $msg['email'];
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => '该留言的邮箱无效，无法回复。'];
    }
    $provider = function_exists('email_provider_status') ? email_provider_status() : ['ready' => false];
    if (empty($provider['ready'])) {
        return ['ok' => false, 'message' => '邮件服务暂未配置。'];
    }

    $esc = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $name = trim((string) ($msg['name'] ?? ''));
    $origSubject = trim((string) ($msg['subject'] ?? ''));
    $subjectLine = 'Re: ' . ($origSubject !== '' ? $origSubject : '你的留言') . ' — 钱潮 Money Tide';
    $contactUrl = function_exists('canonical_url') ? canonical_url('contact') : site_base_url() . '/contact';
    $brandLink = '<a href="' . $esc($contactUrl) . '" style="color:#0a7d33;font-weight:600;text-decoration:none;border-bottom:1px solid rgba(10,125,51,.35);padding-bottom:1px">钱潮 Money Tide CN</a>';
    $html = '<div style="font-family:system-ui,sans-serif;max-width:600px;color:#1a1a1a">'
        . '<p>' . $esc($name !== '' ? $name : '你好') . '，</p>'
        . '<div style="white-space:pre-wrap;line-height:1.6">' . nl2br($esc($replyBody)) . '</div>'
        . '<hr style="border:none;border-top:1px solid #eee;margin:20px 0">'
        . '<p style="color:#888;font-size:13px">— 钱潮 Money Tide 团队</p>'
        // Elegant "do not reply directly" note with a clean (no-underline) brand link to the contact page.
        . '<div style="margin-top:18px;padding:12px 16px;background:#f7f9f7;border:1px solid #e6ece6;border-radius:10px;color:#5a655a;font-size:12.5px;line-height:1.6">'
        . 'Note：请勿直接回复本邮件——此邮箱仅用于发送，不接收回信。如需继续联系，请前往 '
        . $brandLink . ' 的联系页面给我们留言，我们会尽快回复你。'
        . '</div>'
        . '<blockquote style="color:#999;font-size:12px;border-left:3px solid #eee;padding-left:10px;margin-top:14px">'
        . '你于 ' . $esc((string) ($msg['created_at'] ?? '')) . ' 的留言：<br>'
        . nl2br($esc((string) ($msg['message'] ?? ''))) . '</blockquote></div>';

    // Reply-To left empty → defaults to the brand From address (keeps it consistent).
    $r = send_email_via_provider($to, $subjectLine, $html);
    if (empty($r['ok'])) {
        return ['ok' => false, 'message' => '发送失败：' . (string) ($r['message'] ?? '未知错误')];
    }

    ensure_contact_schema();
    $pdo = db();
    if ($pdo instanceof PDO) {
        try {
            $stmt = $pdo->prepare('UPDATE contact_messages SET reply_body = ?, replied_at = NOW(), status = \'replied\' WHERE id = ?');
            $stmt->execute([$replyBody, $id]);
        } catch (Throwable $exception) {
        }
    }
    return ['ok' => true, 'message' => '回复已发送给 ' . $to . '。'];
}

function send_email_via_provider(string $to, string $subject, string $html, string $replyTo = ''): array
{
    $provider = (string) app_config('email.provider', 'log');
    $apiKey = (string) app_config('email.api_key', '');
    $fromAddr = (string) app_config('email.from_address', 'no-reply@' . site_host());
    $fromName = (string) app_config('email.from_name', '钱潮 Money Tide');
    $replyTo = filter_var($replyTo, FILTER_VALIDATE_EMAIL) ? $replyTo : '';

    if ($provider === 'log') {
        return ['ok' => true, 'message' => 'logged'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'message' => 'cURL not available'];
    }

    $payload = null;
    $endpoint = '';
    $headers = ['Content-Type: application/json'];

    switch ($provider) {
        case 'resend':
            $endpoint = 'https://api.resend.com/emails';
            $headers[] = 'Authorization: Bearer ' . $apiKey;
            $payload = [
                'from' => $fromName . ' <' . $fromAddr . '>',
                'to' => [$to],
                'subject' => $subject,
                'html' => $html,
            ];
            if ($replyTo !== '') {
                $payload['reply_to'] = $replyTo;
            }
            break;
        case 'brevo':
            $endpoint = 'https://api.brevo.com/v3/smtp/email';
            $headers[] = 'api-key: ' . $apiKey;
            $payload = [
                'sender' => ['name' => $fromName, 'email' => $fromAddr],
                'to' => [['email' => $to]],
                'replyTo' => ['email' => $replyTo !== '' ? $replyTo : $fromAddr, 'name' => $replyTo !== '' ? $replyTo : $fromName],
                'subject' => $subject,
                'htmlContent' => $html,
            ];
            break;
        case 'mailgun':
            $domain = (string) app_config('email.mailgun_domain', '');
            if ($domain === '') {
                return ['ok' => false, 'message' => 'mailgun domain missing'];
            }
            $endpoint = 'https://api.mailgun.net/v3/' . $domain . '/messages';
            $mgFields = [
                'from' => $fromName . ' <' . $fromAddr . '>',
                'to' => $to,
                'subject' => $subject,
                'html' => $html,
            ];
            if ($replyTo !== '') {
                $mgFields['h:Reply-To'] = $replyTo;
            }
            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_USERPWD => 'api:' . $apiKey,
                CURLOPT_POSTFIELDS => http_build_query($mgFields),
                CURLOPT_TIMEOUT => 30,
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            if ($body === false || $status >= 400) {
                return ['ok' => false, 'message' => 'Mailgun HTTP ' . $status . ' ' . $error];
            }
            return ['ok' => true];
        default:
            return ['ok' => false, 'message' => 'Unknown provider: ' . $provider];
    }

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_TIMEOUT => 30,
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($body === false || $status >= 400) {
        return ['ok' => false, 'message' => email_provider_error_message($provider, $status, (string) $body, $error)];
    }
    return ['ok' => true, 'message' => email_provider_success_message($provider, (string) $body)];
}

function email_provider_success_message(string $provider, string $body): string
{
    $payload = json_decode($body, true);
    if ($provider === 'brevo' && is_array($payload) && !empty($payload['messageId'])) {
        return 'Brevo accepted · ' . (string) $payload['messageId'];
    }
    if ($provider === 'resend' && is_array($payload) && !empty($payload['id'])) {
        return 'Resend accepted · ' . (string) $payload['id'];
    }
    return $provider . ' accepted';
}

function email_provider_error_message(string $provider, int $status, string $body, string $curlError = ''): string
{
    $payload = json_decode($body, true);
    $message = is_array($payload) ? (string) ($payload['message'] ?? '') : '';
    $code = is_array($payload) ? (string) ($payload['code'] ?? '') : '';
    $raw = $message !== '' ? $message : trim(substr($body, 0, 220));

    if ($provider === 'brevo') {
        if ($status === 403 && ($code === 'permission_denied' || stripos($raw, 'SMTP account is not yet activated') !== false)) {
            return 'Brevo 已连接，但你的 Brevo SMTP/Transactional Email 账号尚未激活。请先在 Brevo 完成发件人或域名验证；如果仍然失败，请联系 contact@brevo.com 请求开通 SMTP/Transactional Email。';
        }
        $detail = ' [Brevo HTTP ' . $status . ($code !== '' ? ' · ' . $code : '') . ($raw !== '' ? ' · ' . $raw : '') . ']';
        if (in_array($status, [401, 403], true) && preg_match('/\bIP\b|authori[sz]ed ip|unrecogni[sz]ed ip/i', $raw)) {
            preg_match('/(\d{1,3}(?:\.\d{1,3}){3}|[0-9a-f]{1,4}(?::[0-9a-f]{0,4}){2,7})/i', $raw, $ipMatch);
            return 'Brevo 拦截了本服务器的 IP' . (!empty($ipMatch[1]) ? '（' . $ipMatch[1] . '）' : '') . '：请在 Brevo → Security → Authorized IPs 中添加/允许该 IP，或关闭 IP 限制。' . $detail;
        }
        if (in_array($status, [401, 403], true)) {
            return 'Brevo 拒绝了请求。请检查 EMAIL_API_KEY 是否正确、是否复制完整，以及该 API key 是否仍有效。' . $detail;
        }
        if (stripos($raw, 'sender') !== false || stripos($raw, 'from') !== false) {
            return 'Brevo 不接受当前发件人地址。请在 Brevo 的 Senders, domains, IPs 中验证 EMAIL_FROM_ADDRESS 对应的邮箱或域名。';
        }
    }

    if ($provider === 'mailgun' && in_array($status, [401, 403], true)) {
        return 'Mailgun 拒绝了请求。请检查 EMAIL_API_KEY 和 MAILGUN_DOMAIN。';
    }

    if ($provider === 'resend' && in_array($status, [401, 403], true)) {
        return 'Resend 拒绝了请求。请检查 EMAIL_API_KEY 和发件域名验证状态。';
    }

    return $provider . ' HTTP ' . $status . ($raw !== '' ? '：' . $raw : '') . ($curlError !== '' ? ' ' . $curlError : '');
}

function send_newsletter_test(int $issueId, string $toEmail): array
{
    ensure_newsletter_issues_schema();
    $issue = newsletter_issue_by_id($issueId);
    if (!$issue) {
        return ['ok' => false, 'message' => 'Issue 不存在。'];
    }
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => '测试邮箱无效。'];
    }
    $html = render_newsletter_issue_html($issue, $toEmail);
    $subject = '[测试] ' . (string) $issue['subject'];
    $result = send_email_via_provider($toEmail, $subject, $html);
    $pdo = db();
    if ($pdo instanceof PDO) {
        try {
            $stmt = $pdo->prepare('INSERT INTO newsletter_sends (issue_id, email, send_type, status, error_message, provider_message)
                VALUES (:issue_id, :email, "test", :status, :error, :provider_message)');
            $stmt->execute([
                'issue_id' => $issueId,
                'email' => $toEmail,
                'status' => $result['ok'] ? 'sent' : 'failed',
                'error' => $result['ok'] ? null : substr((string) ($result['message'] ?? ''), 0, 500),
                'provider_message' => $result['ok'] ? substr((string) ($result['message'] ?? ''), 0, 255) : null,
            ]);
        } catch (Throwable $exception) {
        }
    }
    return $result;
}

function send_newsletter_broadcast(int $issueId): array
{
    ensure_newsletter_issues_schema();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return ['ok' => false, 'message' => '数据库未连接。'];
    }
    $issue = newsletter_issue_by_id($issueId);
    if (!$issue) {
        return ['ok' => false, 'message' => 'Issue 不存在。'];
    }
    if (empty($issue['articles'])) {
        return ['ok' => false, 'message' => '没有文章不能发送。'];
    }
    if (!empty($issue['withdrawn_at'])) {
        return ['ok' => false, 'message' => '这一期已撤下，不能发送。'];
    }
    if ((string) $issue['status'] === 'sent') {
        return ['ok' => false, 'message' => '这一期已发送。'];
    }
    if (!empty($issue['auto_generated'])) {
        // Auto-generated channel issues are delivered by the personalised digest
        // (src/digest.php), which honours each reader's frequency + channels.
        // Broadcasting them would ignore preferences and double-send.
        return ['ok' => false, 'message' => '该期由个性化早报自动发送，已锁定广播，避免重复邮件。'];
    }
    $checklist = newsletter_presend_checklist($issue);
    if (!newsletter_checklist_ready($checklist)) {
        return ['ok' => false, 'message' => '发送前检查未全部通过。请先补齐内容、排期、状态和发件配置。'];
    }

    try {
        $statement = $pdo->query("SELECT email FROM subscribers WHERE status = 'active' ORDER BY id ASC");
        $subscribers = $statement->fetchAll();
    } catch (Throwable $exception) {
        return ['ok' => false, 'message' => '无法读取订阅者：' . $exception->getMessage()];
    }

    $subject = (string) $issue['subject'];
    $sent = 0;
    $failed = 0;
    $sendStmt = $pdo->prepare('INSERT INTO newsletter_sends (issue_id, email, send_type, status, error_message, provider_message) VALUES (:issue_id, :email, "broadcast", :status, :error, :provider_message)');
    foreach ($subscribers as $row) {
        $email = (string) $row['email'];
        $html = render_newsletter_issue_html($issue, $email);
        $result = send_email_via_provider($email, $subject, $html);
        $status = $result['ok'] ? 'sent' : 'failed';
        if ($result['ok']) {
            $sent++;
        } else {
            $failed++;
        }
        try {
            $sendStmt->execute([
                'issue_id' => $issueId,
                'email' => $email,
                'status' => $status,
                'error' => $result['ok'] ? null : substr((string) ($result['message'] ?? ''), 0, 500),
                'provider_message' => $result['ok'] ? substr((string) ($result['message'] ?? ''), 0, 255) : null,
            ]);
        } catch (Throwable $exception) {
        }
    }

    try {
        $pdo->prepare('UPDATE newsletter_issues
            SET status = "sent", sent_at = CURRENT_TIMESTAMP, recipients_count = :recipients, sent_count = :sent, failed_count = :failed
            WHERE id = :id')->execute([
            'recipients' => count($subscribers),
            'sent' => $sent,
            'failed' => $failed,
            'id' => $issueId,
        ]);
    } catch (Throwable $exception) {
    }

    return ['ok' => true, 'recipients' => count($subscribers), 'sent' => $sent, 'failed' => $failed];
}

function newsletter_issue_sends(int $issueId): array
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return [];
    }
    try {
        $statement = $pdo->prepare('SELECT email, send_type, status, error_message, provider_message, created_at FROM newsletter_sends WHERE issue_id = :id ORDER BY created_at DESC, id DESC LIMIT 200');
        $statement->execute(['id' => $issueId]);
        return $statement->fetchAll() ?: [];
    } catch (Throwable $exception) {
        return [];
    }
}
