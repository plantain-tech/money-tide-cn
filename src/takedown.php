<?php

declare(strict_types=1);

/**
 * Taking an article or a newsletter off the public site (copyright, privacy, a
 * mistake): page, newsletters, picture and channel posts, with a record of who
 * asked and why, and an undo. Nothing is deleted on our side: the text stays in
 * the database and the picture moves to a folder the web cannot reach.
 */

function takedown_reasons(): array
{
    return ['copyright' => '版权', 'privacy' => '隐私或名誉', 'error' => '内容有误', 'other' => '其他'];
}

function ensure_takedown_schema(): bool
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
        // active_key is empty once undone, so one item can only be withdrawn once at a time.
        $pdo->exec("CREATE TABLE IF NOT EXISTS content_takedowns (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            kind VARCHAR(12) NOT NULL,
            ref_id INT UNSIGNED NOT NULL,
            active_key VARCHAR(40) NULL,
            slug VARCHAR(190) NOT NULL DEFAULT '',
            title VARCHAR(255) NOT NULL DEFAULT '',
            prev_status VARCHAR(12) NOT NULL DEFAULT '',
            reason VARCHAR(20) NOT NULL DEFAULT 'other',
            requester VARCHAR(255) NOT NULL DEFAULT '',
            note TEXT NULL,
            message_id INT UNSIGNED NULL,
            snapshot MEDIUMTEXT NULL,
            steps MEDIUMTEXT NULL,
            created_by VARCHAR(190) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            restored_by VARCHAR(190) NULL,
            restored_at DATETIME NULL,
            UNIQUE KEY uniq_takedown_active (active_key),
            INDEX idx_takedown_slug (kind, slug),
            INDEX idx_takedown_ref (kind, ref_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        return $ensured = true;
    } catch (Throwable $exception) {
        return $ensured = false;
    }
}

function takedown_query(string $sql, array $params = []): array
{
    if (!ensure_takedown_schema()) {
        return [];
    }
    try {
        $statement = db()->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $exception) {
        return [];
    }
}

/** The record that keeps this article or newsletter off the site, if there is one. */
function active_takedown(string $kind, int $id): ?array
{
    return takedown_query('SELECT * FROM content_takedowns WHERE active_key = :k LIMIT 1', ['k' => $kind . '-' . $id])[0] ?? null;
}

function slug_is_withdrawn(string $kind, string $slug): bool
{
    return $slug !== '' && (bool) takedown_query(
        'SELECT id FROM content_takedowns WHERE kind = :kind AND slug = :slug AND restored_at IS NULL LIMIT 1',
        ['kind' => $kind, 'slug' => $slug]
    );
}

function takedown_by_id(int $id): ?array
{
    $row = takedown_query('SELECT * FROM content_takedowns WHERE id = :id LIMIT 1', ['id' => $id])[0] ?? null;
    if ($row) {
        $row['steps'] = json_decode((string) $row['steps'], true) ?: [];
        $row['snapshot'] = json_decode((string) $row['snapshot'], true) ?: [];
    }
    return $row;
}

function takedown_records(int $limit = 100): array
{
    return array_map(static function (array $row): array {
        $row['steps'] = json_decode((string) $row['steps'], true) ?: [];
        return $row;
    }, takedown_query('SELECT id, kind, slug, title, reason, requester, steps, created_at, restored_at FROM content_takedowns ORDER BY id DESC LIMIT ' . max(1, min(500, $limit))));
}

/** Things the editor still has to do by hand for this record. */
function takedown_open_steps(array $record): int
{
    return !empty($record['restored_at']) ? 0 : count(array_filter($record['steps'], static fn (array $s): bool => in_array($s['state'], ['todo', 'failed'], true)));
}

/* ── Finding the content ──────────────────────────────────────────────────── */

/** ['kind','id','slug','title','status','public','path','row'] or null. */
function takedown_item(string $kind, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    if ($kind === 'article') {
        $row = takedown_query('SELECT * FROM articles WHERE id = :id LIMIT 1', ['id' => $id])[0] ?? null;
        return $row ? ['kind' => 'article', 'id' => $id, 'slug' => (string) $row['slug'], 'title' => (string) $row['title'], 'status' => (string) $row['status'],
            'public' => $row['status'] === 'published', 'path' => 'article/' . $row['slug'], 'row' => $row] : null;
    }
    ensure_newsletter_issues_schema();
    $row = takedown_query('SELECT * FROM newsletter_issues WHERE id = :id LIMIT 1', ['id' => $id])[0] ?? null;
    return $row ? ['kind' => 'issue', 'id' => $id, 'slug' => (string) $row['slug'], 'title' => (string) $row['subject'], 'status' => (string) $row['status'],
        'public' => empty($row['withdrawn_at']) && (in_array($row['status'], ['sent', 'archived'], true) || ($row['status'] === 'ready' && !empty($row['auto_generated']))),
        'path' => 'newsletter/' . $row['slug'], 'row' => $row] : null;
}

/** Every article and newsletter on this site that the text links to. */
function takedown_items_in_text(string $text): array
{
    $items = [];
    preg_match_all('#(?:^|[/\s])(article|newsletter)/([^\s/?\#"\'<>，。、；）)]+)#u', $text, $found, PREG_SET_ORDER);
    foreach (array_slice($found, 0, 20) as [, $type, $slug]) {
        $slug = rawurldecode($slug);
        $row = $type === 'article'
            ? (takedown_query('SELECT id FROM articles WHERE slug = :s LIMIT 1', ['s' => $slug])[0] ?? null)
            : (takedown_query('SELECT id FROM newsletter_issues WHERE slug = :s LIMIT 1', ['s' => $slug])[0] ?? null);
        $item = $row ? takedown_item($type === 'article' ? 'article' : 'issue', (int) $row['id']) : null;
        if ($item) {
            $items[$item['kind'] . '-' . $item['id']] = $item;
        }
    }
    return array_values($items);
}

/** Search by words in the title. */
function takedown_search(string $words): array
{
    $words = trim($words);
    if ($words === '') {
        return [];
    }
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($words, 0, 80, 'UTF-8')) . '%';
    $out = [];
    foreach (takedown_query("SELECT id FROM articles WHERE title LIKE :q AND status IN ('published','archived') ORDER BY published_at DESC, id DESC LIMIT 12", ['q' => $like]) as $row) {
        $out[] = takedown_item('article', (int) $row['id']);
    }
    foreach (takedown_query("SELECT id FROM newsletter_issues WHERE subject LIKE :q ORDER BY id DESC LIMIT 12", ['q' => $like]) as $row) {
        $item = takedown_item('issue', (int) $row['id']);
        if ($item && $item['public']) {
            $out[] = $item;
        }
    }
    return array_values(array_filter($out));
}

function takedown_article_issues(int $articleId): array
{
    ensure_newsletter_issues_schema();
    return takedown_query("SELECT i.id, i.slug, i.subject, i.intro, i.outro, i.status, i.auto_generated FROM newsletter_issues i
        INNER JOIN newsletter_issue_articles ia ON ia.issue_id = i.id
        WHERE ia.article_id = :id AND i.withdrawn_at IS NULL AND (i.status IN ('sent','archived') OR (i.status = 'ready' AND i.auto_generated = 1))
        ORDER BY i.id DESC", ['id' => $articleId]);
}

function takedown_dispatch(string $channel, string $kind, int $refId): ?array
{
    ensure_social_dispatch_schema();
    return takedown_query("SELECT external_id, created_at FROM social_dispatches WHERE channel = :c AND kind = :k AND ref_id = :r AND status = 'ok' LIMIT 1",
        ['c' => $channel, 'k' => $kind, 'r' => $refId])[0] ?? null;
}

/** Channels where the editor marked this article's text as posted by hand. */
function takedown_manual_posts(int $articleId): array
{
    ensure_social_posts_schema();
    $names = array_map(static fn (array $c): string => (string) $c['label'], social_channels());
    unset($names['email_short']);
    $out = [];
    foreach (takedown_query("SELECT channel FROM social_posts WHERE article_id = :id AND status = 'posted'", ['id' => $articleId]) as $row) {
        if (isset($names[$row['channel']])) {
            $out[] = $names[$row['channel']];
        }
    }
    return $out;
}

/** What the confirmation page says will happen. */
function takedown_plan(array $item): array
{
    if ($item['kind'] === 'issue') {
        return ['这一期的公开页面，以及往期早报列表里的入口'];
    }
    $id = $item['id'];
    $plan = [$item['public'] ? '文章页面，以及首页、栏目、搜索和 RSS 里的入口' : '文章页面（现在已经不公开）'];
    if ($issues = count(takedown_article_issues($id))) {
        $plan[] = $issues . ' 期早报里的这一条';
    }
    if (article_picture_files($id)) {
        $plan[] = '配图，直接打开图片网址也看不到';
    }
    if (takedown_dispatch('telegram', 'article', $id)) {
        $plan[] = 'Telegram 频道里的帖子。发布超过 48 小时的删不掉，会改成「此内容已撤下」';
    }
    if (takedown_dispatch('x', 'article', $id)) {
        $plan[] = 'X 上的帖子';
    }
    return $plan;
}

/* ── Pictures ─────────────────────────────────────────────────────────────── */

function article_picture_files(int $articleId, bool $hidden = false): array
{
    $dir = article_media_dir() . ($hidden ? '/withdrawn' : '');
    $files = [];
    foreach (is_dir($dir) ? (scandir($dir) ?: []) : [] as $name) {
        if (preg_match('/^a' . $articleId . '-[0-9a-f]{8}(-s)?\.(webp|jpg|png)$/', $name)) {
            $files[] = $dir . '/' . $name;
        }
    }
    return $files;
}

/** Move an article's pictures out of public reach, or back. Returns how many are still in the wrong place. */
function move_article_pictures(int $articleId, bool $hide): int
{
    $private = article_media_dir() . '/withdrawn';
    $files = article_picture_files($articleId, !$hide);
    if ($files && $hide && !is_dir($private)) {
        @mkdir($private, 0750, true);
    }
    $left = 0;
    foreach ($files as $file) {
        if (!@rename($file, ($hide ? $private : article_media_dir()) . '/' . basename($file))) {
            $left++;
        }
    }
    return $left;
}

function delete_article_pictures(int $articleId): void
{
    foreach (array_merge(article_picture_files($articleId), article_picture_files($articleId, true)) as $file) {
        @unlink($file);
    }
}

/* ── Doing it ─────────────────────────────────────────────────────────────── */

/**
 * $about: reason, requester, note, message_id.
 * Returns ['ok', 'id' => record id, 'message'].
 */
function withdraw_content(string $kind, int $id, array $about = []): array
{
    if (!can_archive_article()) {
        return ['ok' => false, 'id' => 0, 'message' => '只有编辑和管理员可以撤下内容。'];
    }
    $item = takedown_item($kind, $id);
    if (!$item) {
        return ['ok' => false, 'id' => 0, 'message' => '没有找到这篇内容。'];
    }
    if ($existing = active_takedown($kind, $id)) {
        return ['ok' => true, 'id' => (int) $existing['id'], 'message' => '这篇之前已经撤下。'];
    }
    if (!$item['public'] && !($kind === 'article' && $item['status'] === 'archived')) {
        return ['ok' => false, 'id' => 0, 'message' => '《' . $item['title'] . '》没有公开，不需要撤下。'];
    }
    $snapshot = ['row' => $item['row']];
    if ($kind === 'issue') {
        $snapshot['articles'] = array_map(static fn (array $a): array => ['title' => $a['title'], 'blurb' => $a['blurb']], newsletter_issue_articles($id));
    }
    try {
        db()->prepare('INSERT INTO content_takedowns (kind, ref_id, active_key, slug, title, prev_status, reason, requester, note, message_id, snapshot, steps, created_by, created_at)
            VALUES (:kind, :ref, :active, :slug, :title, :prev, :reason, :requester, :note, :message, :snapshot, :steps, :by, :at)')->execute([
            'kind' => $kind, 'ref' => $id, 'active' => $kind . '-' . $id, 'slug' => mb_substr($item['slug'], 0, 190, 'UTF-8'), 'title' => mb_substr($item['title'], 0, 250, 'UTF-8'),
            'prev' => $item['status'], 'reason' => isset(takedown_reasons()[$about['reason'] ?? '']) ? $about['reason'] : 'other',
            'requester' => mb_substr(trim((string) ($about['requester'] ?? '')), 0, 250, 'UTF-8'), 'note' => mb_substr(trim((string) ($about['note'] ?? '')), 0, 5000, 'UTF-8'),
            'message' => (int) ($about['message_id'] ?? 0) ?: null, 'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 'steps' => '[]',
            'by' => (string) (current_user()['email'] ?? ''), 'at' => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $exception) {
        // Clicked twice: the other request got there first.
        $existing = active_takedown($kind, $id);
        return $existing ? ['ok' => true, 'id' => (int) $existing['id'], 'message' => '这篇之前已经撤下。'] : ['ok' => false, 'id' => 0, 'message' => '没有撤下：记录存不进数据库，请再试一次。'];
    }
    $record = active_takedown($kind, $id);
    if (!$record) {
        return ['ok' => false, 'id' => 0, 'message' => '没有撤下，请再试一次。'];
    }
    run_takedown_steps((int) $record['id']);
    $first = takedown_by_id((int) $record['id'])['steps'][0]['state'] ?? 'failed';
    return ['ok' => $first === 'done', 'id' => (int) $record['id'], 'message' => $first === 'done' ? '已撤下。' : '没有完全撤下，请看下面的说明。'];
}

/** Run every step that has not worked yet; steps already done, or done by hand, are kept. */
function run_takedown_steps(int $recordId): void
{
    $record = takedown_by_id($recordId);
    if (!$record || !empty($record['restored_at'])) {
        return;
    }
    $old = array_column($record['steps'], null, 'key');
    $steps = [];
    foreach ($record['kind'] === 'issue' ? ['page', 'email'] : ['page', 'issues', 'pictures', 'telegram', 'digest', 'x', 'wechat', 'social', 'email'] as $key) {
        $last = $old[$key] ?? null;
        unset($old[$key]);
        if ($last && $last['state'] !== 'failed') {
            $steps[] = $last;
            continue;
        }
        try {
            $step = takedown_step($key, $record);
        } catch (Throwable $exception) {
            $step = ['label' => ['page' => '页面', 'issues' => '早报', 'pictures' => '配图'][$key] ?? $key, 'state' => 'failed', 'detail' => '出错了，可以重试。'];
        }
        if ($step) {
            $steps[] = ['key' => $key] + $step;
        }
        // Saved after each step, so a stop half-way can be picked up by a retry.
        save_takedown_steps($recordId, array_merge($steps, array_values($old)));
    }
}

function save_takedown_steps(int $recordId, array $steps): void
{
    try {
        db()->prepare('UPDATE content_takedowns SET steps = :steps WHERE id = :id')->execute(['steps' => json_encode(array_values($steps), JSON_UNESCAPED_UNICODE), 'id' => $recordId]);
    } catch (Throwable $exception) {
    }
}

/** One step. state: done | todo (by hand) | failed (can be retried) | note. Null when it does not apply. */
function takedown_step(string $key, array $record): ?array
{
    $id = (int) $record['ref_id'];
    $row = $record['snapshot']['row'] ?? [];
    switch ($key) {
        case 'page':
            if ($record['kind'] === 'issue') {
                db()->prepare('UPDATE newsletter_issues SET withdrawn_at = :at WHERE id = :id')->execute(['at' => date('Y-m-d H:i:s'), 'id' => $id]);
                return ['label' => '早报页面', 'state' => 'done', 'detail' => '网站上已经看不到这一期。'];
            }
            db()->prepare("UPDATE articles SET status = 'archived' WHERE id = :id")->execute(['id' => $id]);
            record_article_audit($id, 'withdraw', (string) $record['prev_status'], 'archived', '撤下：' . (takedown_reasons()[$record['reason']] ?? ''));
            return ['label' => '文章页面', 'state' => 'done', 'detail' => '页面、列表、搜索和 RSS 里都看不到了。打开原来的链接会看到「已撤下」。'];

        case 'issues':
            $issues = takedown_article_issues($id);
            array_map(static fn (array $issue) => refresh_issue_count((int) $issue['id']), $issues);
            return $issues ? ['label' => '早报', 'state' => 'done', 'detail' => '已从 ' . count($issues) . ' 期早报的页面里去掉这一条。'] : null;

        case 'pictures':
            $count = count(article_picture_files($id));
            if ($left = move_article_pictures($id, true)) {
                return ['label' => '配图', 'state' => 'failed', 'detail' => '有 ' . $left . ' 个图片文件没有移走，可以重试。'];
            }
            $hero = trim((string) ($row['hero_image_path'] ?? ''));
            if ($count === 0 && $hero !== '' && !preg_match('#^(https?://|/?media/|/?assets/img/art/)#i', $hero)) {
                return ['label' => '配图', 'state' => 'todo', 'detail' => '这张图不在图片库里，需要在服务器上手动删除：' . $hero];
            }
            return $count || article_picture_files($id, true)
                ? ['label' => '配图', 'state' => 'done', 'detail' => '图片已经移走。如果直接打开图片网址还能看到，那是缓存，过一段时间会消失。']
                : null;

        case 'telegram':
            $post = takedown_dispatch('telegram', 'article', $id);
            return $post ? takedown_telegram_result(telegram_remove_post((int) $post['external_id']), (int) $post['external_id']) : null;

        case 'digest':
            return takedown_refresh_digest((string) ($row['published_at'] ?? ''));

        case 'x':
            $post = takedown_dispatch('x', 'article', $id);
            if (!$post) {
                return null;
            }
            $result = x_delete_tweet((string) $post['external_id']);
            return $result['ok']
                ? ['label' => 'X', 'state' => 'done', 'detail' => '帖子已删除。']
                : ['label' => 'X', 'state' => 'failed', 'detail' => '没有删掉（' . $result['error'] . '）。可以重试，或者打开帖子手动删除。', 'url' => 'https://x.com/i/status/' . rawurlencode((string) $post['external_id'])];

        case 'wechat':
            return takedown_dispatch('wechat', 'article', $id)
                ? ['label' => '微信公众号', 'state' => 'todo', 'detail' => '这篇进过公众号草稿箱。请登录公众号，删除草稿或已发布的文章。', 'url' => 'https://mp.weixin.qq.com/']
                : null;

        case 'social':
            $names = takedown_manual_posts($id);
            return $names ? ['label' => implode('、', $names), 'state' => 'todo', 'detail' => '你标记过已手动发布，请到这些平台上手动删除。'] : null;

        case 'email':
            return ['label' => '已经发出的邮件', 'state' => 'note', 'detail' => $record['kind'] === 'issue'
                ? '收不回来，读者邮箱里还有。' : '收不回来。邮件里的文章链接会显示「已撤下」。'];
    }
    return null;
}

function takedown_telegram_result(array $result, int $messageId): array
{
    $link = rtrim(telegram_channel_url(), '/') . '/' . $messageId;
    $texts = [
        'deleted' => '帖子已删除。',
        'replaced' => 'Telegram 没让删除（通常是因为超过 48 小时），所以内容改成了「此内容已撤下」。你可以在 Telegram 里手动删掉它。',
        'gone' => '帖子之前已经不在了。',
    ];
    return isset($texts[$result['state']])
        ? ['label' => 'Telegram', 'state' => 'done', 'detail' => $texts[$result['state']], 'was' => $result['state']] + ($result['state'] === 'replaced' ? ['url' => $link] : [])
        : ['label' => 'Telegram', 'state' => 'failed', 'detail' => '没有删掉（' . $result['error'] . '）。可以重试，或者打开帖子手动删除。', 'url' => $link];
}

/** The channel's daily list names every article of the day: write it again without the withdrawn ones. */
function takedown_refresh_digest(string $publishedAt): ?array
{
    $time = strtotime($publishedAt);
    $post = $time ? takedown_dispatch('telegram', 'digest', (int) date('Ymd', $time)) : null;
    if (!$post) {
        return null;
    }
    $date = date('Y-m-d', $time);
    $messageId = (int) $post['external_id'];
    $articles = published_articles_on_date($date, 12);
    if (!$articles) {
        return ['label' => 'Telegram 每日汇总'] + takedown_telegram_result(telegram_remove_post($messageId), $messageId);
    }
    $result = telegram_edit_post($messageId, telegram_digest_text($date, $articles));
    return $result['ok']
        ? ['label' => 'Telegram 每日汇总', 'state' => 'done', 'detail' => '当天的汇总里已经没有这一条。']
        : ['label' => 'Telegram 每日汇总', 'state' => 'failed', 'detail' => '没有改成（' . $result['error'] . '）。可以重试，或者打开帖子手动处理。', 'url' => rtrim(telegram_channel_url(), '/') . '/' . $messageId];
}

/** Daily issues say how many stories they hold; keep that true. */
function refresh_issue_count(int $issueId): void
{
    $issue = takedown_query('SELECT intro FROM newsletter_issues WHERE id = :id AND auto_generated = 1', ['id' => $issueId])[0] ?? null;
    if ($issue) {
        $intro = preg_replace('/\d+(?= 条值得读)/u', (string) count(newsletter_issue_articles($issueId, true)), (string) $issue['intro'], 1);
        db()->prepare('UPDATE newsletter_issues SET intro = :intro WHERE id = :id')->execute(['intro' => $intro, 'id' => $issueId]);
    }
}

/** The editor ticks off something done by hand. */
function mark_takedown_step(int $recordId, string $key): void
{
    $record = takedown_by_id($recordId);
    foreach ($record['steps'] ?? [] as $i => $step) {
        if ($step['key'] === $key && in_array($step['state'], ['todo', 'failed'], true) && $key !== 'page') {
            $record['steps'][$i]['state'] = 'done';
            $record['steps'][$i]['detail'] = '你已经手动处理。';
            save_takedown_steps($recordId, $record['steps']);
        }
    }
}

/** Put it back as it was. A Telegram or X post that was deleted is not posted again. */
function undo_takedown(int $recordId): array
{
    $record = takedown_by_id($recordId);
    if (!can_archive_article() || !$record || !empty($record['restored_at'])) {
        return ['ok' => false, 'message' => '这条记录不能恢复。'];
    }
    $id = (int) $record['ref_id'];
    $item = takedown_item((string) $record['kind'], $id);
    if (!$item) {
        return ['ok' => false, 'message' => '原文已经被永久删除，不能恢复。文字还保存在这条记录里。'];
    }
    try {
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE content_takedowns SET active_key = NULL, restored_at = :at, restored_by = :by WHERE id = :id')
            ->execute(['at' => date('Y-m-d H:i:s'), 'by' => (string) (current_user()['email'] ?? ''), 'id' => $recordId]);
        if ($record['kind'] === 'issue') {
            $pdo->prepare('UPDATE newsletter_issues SET withdrawn_at = NULL WHERE id = :id')->execute(['id' => $id]);
        } elseif ($item['status'] === 'archived') {
            $pdo->prepare('UPDATE articles SET status = :s WHERE id = :id')->execute(['s' => $record['prev_status'], 'id' => $id]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'message' => '没有恢复，请再试一次。'];
    }
    if ($record['kind'] === 'issue') {
        return ['ok' => true, 'message' => '已恢复，这一期又公开了。'];
    }
    $missing = move_article_pictures($id, false);
    $now = takedown_item('article', $id);
    record_article_audit($id, 'withdraw_undo', $item['status'], $now['status'], '恢复撤下的文章');
    array_map(static fn (array $issue) => refresh_issue_count((int) $issue['id']), takedown_article_issues($id));
    if ($now['public']) {
        $telegram = array_column($record['steps'], null, 'key')['telegram'] ?? [];
        $post = ($telegram['was'] ?? '') === 'replaced' ? takedown_dispatch('telegram', 'article', $id) : null;
        if ($post) {
            $category = takedown_query('SELECT name FROM categories WHERE id = :id', ['id' => (int) $now['row']['category_id']])[0]['name'] ?? '';
            telegram_edit_post((int) $post['external_id'], format_article_for_telegram($now['row'] + ['category_name' => $category]), true);
        }
        takedown_refresh_digest((string) $now['row']['published_at']);
    }
    return ['ok' => true, 'message' => ($now['public'] ? '已恢复，文章又公开了。' : '已解除撤稿。文章现在不公开，可以编辑后再发布。') . ($missing ? '有图片没有移回来。' : '')];
}

/* ── Requests from the public page ────────────────────────────────────────── */

/** Returns ['ok', 'error' => field name or 'store', 'ref' => number]. */
function send_copyright_request(array $input): array
{
    $text = static fn (string $key, int $max): string => mb_substr(trim(is_string($input[$key] ?? null) ? $input[$key] : ''), 0, $max, 'UTF-8');
    if ($text('website', 10) !== '') {
        return ['ok' => true, 'error' => '', 'ref' => 0]; // filled only by bots
    }
    $name = $text('name', 120);
    $email = $text('email', 190);
    $links = $text('links', 2000);
    $original = $text('original', 4000);
    foreach (['name' => $name !== '', 'email' => (bool) filter_var($email, FILTER_VALIDATE_EMAIL), 'links' => $links !== '', 'original' => $original !== '', 'confirm' => $text('confirm', 3) !== ''] as $field => $fine) {
        if (!$fine) {
            return ['ok' => false, 'error' => $field, 'ref' => 0];
        }
    }
    $english = ($input['lang'] ?? '') === 'en';
    $subject = $english ? 'Copyright request' : '版权撤稿请求';
    $message = $english ? "To take down:\n$links\n\nOriginal work:\n$original" : "要撤下的内容：\n$links\n\n原作品：\n$original";
    $ref = store_contact_message($name, $email, $subject, $message, 'copyright') ? (int) db()->lastInsertId() : 0;
    if ($ref === 0) {
        return ['ok' => false, 'error' => 'store', 'ref' => 0];
    }
    $to = (string) app_config('email.contact_to', review_mail_settings()['email']);
    if ($to !== '') {
        send_email_via_provider($to, '【版权】' . $name . ' 请求撤下内容', '<div style="font-family:system-ui,sans-serif;max-width:560px;line-height:1.7">'
            . '<p>' . e($name) . '（' . e($email) . '）说钱潮用了对方的内容：</p><div style="white-space:pre-wrap;padding:12px;background:#f4f4f7">' . e($message) . '</div>'
            . '<p>对方填的内容没有核实过。先核对，再决定要不要撤下。</p>'
            . '<p><a href="' . e(canonical_url('admin/takedowns/new')) . '?message=' . $ref . '">在后台查看并处理</a></p></div>', $email);
    }
    return ['ok' => true, 'error' => '', 'ref' => $ref];
}

/** Copyright requests nobody has dealt with yet. */
function open_copyright_requests(): array
{
    ensure_contact_schema();
    return takedown_query("SELECT * FROM contact_messages WHERE kind = 'copyright' AND status = 'new' ORDER BY id DESC LIMIT 50");
}

/** Reply to copy or send once something is down. */
function takedown_reply_text(array $titles, bool $english): string
{
    return $english
        ? "Thank you for contacting us. We have taken this content down from Money Tide:\n\n" . implode("\n", array_map(static fn (string $t): string => '- ' . $t, $titles)) . "\n\nIf anything else needs attention, please let us know."
        : "谢谢你联系我们。下面的内容已经从钱潮 Money Tide 撤下：\n\n" . implode("\n", array_map(static fn (string $t): string => '《' . $t . '》', $titles)) . "\n\n如果还有别的内容需要处理，请告诉我们。";
}

/** Browsers say where a form was sent from; ignore ones from other sites. */
function is_cross_site_post(): bool
{
    $from = (string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
    if ($from !== '') {
        return $from === 'cross-site';
    }
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    return $origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
}
