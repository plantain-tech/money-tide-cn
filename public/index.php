<?php

declare(strict_types=1);

$basePath = getenv('APP_BASE_PATH') ?: '';
if ($basePath === '' || !is_dir(rtrim((string) $basePath, DIRECTORY_SEPARATOR) . '/src')) {
    $basePath = is_dir(dirname(__DIR__) . '/src') ? dirname(__DIR__) : __DIR__;
}
define('APP_BASE_PATH', rtrim((string) $basePath, DIRECTORY_SEPARATOR));

require_once APP_BASE_PATH . '/src/bootstrap.php';

// Extra slashes in the address ("//admin/digest") make parse_url() read the first
// segment as a host name, so the page 404s. Clean the path before routing on it.
$requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$requestParts = explode('?', $requestUri, 2);
$cleanPath = '/' . ltrim((string) preg_replace('#/{2,}#', '/', $requestParts[0]), '/\\');
$cleanUri = $cleanPath . (isset($requestParts[1]) ? '?' . $requestParts[1] : '');
$hadExtraSlashes = strpos($requestParts[0], '//') !== false;
if ($hadExtraSlashes) {
    $_SERVER['REQUEST_URI'] = $cleanUri;
}

// Domain move: once enabled, any request to an old host gets a permanent
// redirect to the same path on the current site, so shared links and search
// rankings carry over while the old domain is still alive.
if (LEGACY_REDIRECT_ENABLED && in_array(strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')), LEGACY_SITE_HOSTS, true)) {
    header('Location: ' . DEFAULT_SITE_URL . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

// Send visitors to the clean address. Form posts are routed as-is instead,
// because a redirect would drop what was submitted.
if ($hadExtraSlashes && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    header('Location: ' . $cleanUri, true, 301);
    exit;
}

$route = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/', '/');
$route = $route === '' ? 'home' : $route;

// Article pictures live outside the app folder (deploys replace it).
if (strpos($route, 'media/') === 0) {
    serve_article_media(substr($route, 6));
    exit;
}

if (strpos($route, 'api/') !== 0) {
    remember_reader_timezone();
}

if (strpos($route, 'admin') === 0) {
    header('X-Robots-Tag: noindex, nofollow', false);
}

if ($route === 'api/newsletter/subscribe' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $result = subscribe_email(
        (string) ($_POST['email'] ?? ''),
        (array) ($_POST['topics'] ?? []),
        (string) ($_POST['source'] ?? ($_SERVER['HTTP_REFERER'] ?? ''))
    );
    http_response_code($result['ok'] ? 200 : 422);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($route === 'api/search') {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Robots-Tag: noindex');
    $items = array_map(static fn (array $a): array => [
        'title' => $a['title'],
        'url' => url('article/' . $a['slug']),
        'image' => image_thumb((string) $a['hero_image']),
    ], search_articles(is_string($_GET['q'] ?? null) ? $_GET['q'] : '', 6));
    echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($route === 'api/market-snapshot') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=10');
    @set_time_limit(20);
    $data = market_snapshot(true);
    // next: seconds until it is worth asking again
    echo json_encode(['ok' => true, 'data' => $data, 'mood' => market_mood($data), 'next' => market_refresh_seconds($data)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($route === 'api/article/react' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $result = record_reaction((int) ($_POST['article_id'] ?? 0), (string) ($_POST['reaction'] ?? ''));
    http_response_code($result['ok'] ? 200 : 422);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($route === 'api/analytics/event' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $result = record_public_event_from_request($_POST);
    http_response_code($result['ok'] ? 200 : 422);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Signed sponsor links from emails: count the click, then forward.
if ($route === 'go') {
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    $target = monetize_resolve_tracked_url($_GET);
    if ($target && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        record_event('sponsor_click', ['source' => $target['label'], 'path' => 'email/' . $target['placement']]);
    }
    header('Location: ' . ($target['url'] ?? site_base_url()), true, 302);
    exit;
}

$site = site_meta();
$categories = get_categories();
$articles = get_articles();
$featured = $articles[0] ?? null;

if ($route === 'sitemap.xml') {
    emit_sitemap($categories, reviewed_article_links(), all_tags());
    exit;
}

if ($route === 'robots.txt') {
    emit_robots();
    exit;
}

if ($route === 'feed/all.xml') {
    emit_rss_feed(
        rss_articles(null, 50),
        '钱潮 Money Tide - 最新文章',
        '面向中文读者的全球财经、科技与商业简报。',
        'feed/all.xml'
    );
    exit;
}

if (preg_match('#^feed/category/([a-z0-9-]+)\.xml$#', $route, $matches)) {
    $feedCategory = find_category($matches[1]);
    if ($feedCategory === null) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    emit_rss_feed(
        rss_articles((string) $feedCategory['slug'], 50),
        '钱潮 Money Tide - ' . (string) $feedCategory['name'],
        '钱潮 Money Tide ' . (string) $feedCategory['name'] . ' 栏目的最新文章。',
        'feed/category/' . (string) $feedCategory['slug'] . '.xml'
    );
    exit;
}

if ($route === 'admin/login') {
    $error = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        try {
            if (login_admin((string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''))) {
                header('Location: ' . url('admin'));
                exit;
            }
            $error = '邮箱或密码不正确。';
        } catch (Throwable $exception) {
            $error = '数据库暂时连不上，现在无法登录。请稍后再试。';
        }
    }

    render_page('admin/login', [
        'site' => $site,
        'categories' => $categories,
        'error' => $error,
    ]);
    exit;
}

if ($route === 'admin/password') {
    require_admin();
    header('Cache-Control: private, no-store');
    $posted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    if (!user_has_role(['admin']) || ($posted && is_cross_site_post())) {
        http_response_code(403);
        render_page('403', compact('site', 'categories'));
        exit;
    }
    $field = static fn (string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
    $error = '';
    if ($posted) {
        $error = change_admin_password((array) current_user(), $field('current'), $field('new'), $field('repeat'));
        if ($error === '') {
            header('Location: ' . url('admin/password') . '?done=1', true, 303);
            exit;
        }
    }
    try {
        $changedAt = admin_password((array) current_user())['changed_at'];
    } catch (Throwable $exception) {
        $changedAt = '';
    }
    render_page('admin/password', [
        'site' => $site, 'categories' => $categories, 'error' => $error, 'done' => !$posted && isset($_GET['done']),
        'email' => (string) (current_user()['email'] ?? ''), 'changedAt' => $changedAt,
    ]);
    exit;
}

if ($route === 'admin/logout') {
    logout_admin();
    header('Location: ' . url('admin/login'));
    exit;
}

if ($route === 'admin') {
    require_admin();
    render_page('admin/dashboard', [
        'site' => $site,
        'categories' => $categories,
        'user' => current_user(),
        'stats' => admin_stats(),
        'dbReady' => db_is_ready(),
        'aiProvider' => ai_provider_status(),
        'aiUsage' => ai_usage_summary(),
        'analytics' => analytics_summary(),
        'externalAnalytics' => external_analytics_status(),
    ]);
    exit;
}

if ($route === 'admin/analytics') {
    require_admin();
    render_page('admin/analytics', [
        'site' => $site,
        'categories' => $categories,
        'analytics' => analytics_summary(),
        'externalAnalytics' => external_analytics_status(),
        'reactions' => reaction_analytics(),
        'checklistStats' => checklist_stats(),
    ]);
    exit;
}

if ($route === 'admin/digest') {
    require_admin();
    $flash = '';
    $errors = [];
    $previewEmail = trim((string) ($_GET['preview'] ?? $_POST['email'] ?? ''));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'send_now') {
            $r = run_digest(['force' => true, 'window_end' => 'now']);
            $flash = in_array($r['status'], ['off', 'error'], true)
                ? $r['message']
                : '已运行：发送 ' . $r['sent'] . ' · 失败 ' . $r['failed'] . ' · 超额顺延 ' . $r['deferred'] . ' · 今日已发过 ' . $r['already'] . ' · 无新文章 ' . $r['no_articles'] . ($r['message'] !== '' ? ' · ' . $r['message'] : '');
        } elseif ($action === 'send_test' && filter_var($previewEmail, FILTER_VALIDATE_EMAIL)) {
            $p = run_digest(['dry_run' => true, 'force' => true, 'window_end' => 'now', 'only_email' => $previewEmail]);
            $first = $p['previews'][0] ?? null;
            if ($first) {
                $res = send_email_via_provider($previewEmail, '[测试] ' . $first['digest']['subject'], $first['html']);
                if (!empty($res['ok'])) {
                    $flash = '测试早报已发送到 ' . $previewEmail . '（不计入正式发送记录）。';
                } else {
                    $errors[] = '测试发送失败：' . (string) ($res['message'] ?? '');
                }
            } else {
                $errors[] = '这个读者今天没有可发送的内容（频率设置或栏目内暂无新文章）。';
            }
        }
    }
    $preview = null;
    if (filter_var($previewEmail, FILTER_VALIDATE_EMAIL)) {
        $p = run_digest(['dry_run' => true, 'force' => true, 'window_end' => 'now', 'only_email' => $previewEmail]);
        $preview = $p['previews'][0] ?? ['empty' => true, 'email' => $previewEmail];
        // Placeholder sponsor, on screen only: never part of a sent email.
        if (($_GET['sponsor'] ?? '') === 'sample' && empty($preview['empty'])) {
            $preview['html'] = digest_render_html($preview['digest'], $previewEmail, monetize_sponsor_email_markup(monetize_sample_sponsor()));
            $preview['sample_sponsor'] = true;
        }
    }
    // What the catch-up button would do right now (shown in its confirm dialog).
    $estimate = run_digest(['dry_run' => true, 'force' => true, 'window_end' => 'now', 'respect_sent' => true]);
    render_page('admin/digest', [
        'site' => $site,
        'categories' => $categories,
        'settings' => digest_settings(),
        'overview' => digest_overview(),
        'preview' => $preview,
        'previewEmail' => $previewEmail,
        'estimate' => $estimate,
        'flash' => $flash,
        'errors' => $errors,
    ]);
    exit;
}

if ($route === 'admin/email-delivery') {
    require_admin();
    $flash = '';
    $errors = [];
    $testResult = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $testResult = send_email_delivery_test((string) ($_POST['test_email'] ?? ''));
        if (!empty($testResult['ok'])) {
            $flash = (string) ($testResult['message'] ?? '测试邮件已处理。');
        } else {
            $errors[] = (string) ($testResult['message'] ?? '测试邮件发送失败。');
        }
    }
    render_page('admin/email-delivery', [
        'site' => $site,
        'categories' => $categories,
        'status' => email_delivery_status(),
        'catalog' => email_provider_catalog(),
        'flash' => $flash,
        'errors' => $errors,
        'testResult' => $testResult,
    ]);
    exit;
}

if ($route === 'admin/calendar') {
    require_admin();
    $filters = calendar_filters_from_request($_GET);
    $range = calendar_range($filters['view'], $filters['date']);
    $events = editorial_calendar_events($filters, $range);
    render_page('admin/calendar', [
        'site' => $site,
        'categories' => $categories,
        'adminCategories' => admin_categories(),
        'editors' => admin_editors(),
        'filters' => $filters,
        'range' => $range,
        'events' => $events,
        'monthDays' => calendar_month_days($range),
        'weekDays' => calendar_week_days($range),
        'stats' => calendar_stats($events),
        'statusOptions' => calendar_status_options(),
        'viewModes' => calendar_view_modes(),
    ]);
    exit;
}

if ($route === 'admin/monetization') {
    require_admin();
    $flash = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $section = (string) ($_POST['section'] ?? 'premium');
        if ($section === 'monetize') {
            save_monetize_config($_POST);
            $flash = '已保存广告与联盟设置。';
        } else {
            $result = save_monetization_settings($_POST);
            $flash = $result['message'] ?? '';
        }
    }
    render_page('admin/monetization', [
        'site' => $site,
        'categories' => $categories,
        'summary' => monetization_summary(),
        'monetize' => function_exists('monetize_config') ? monetize_config() : [],
        'rulesText' => function_exists('monetize_rules_textarea') ? monetize_rules_textarea() : '',
        'clickStats' => monetize_click_stats(),
        'flash' => $flash,
    ]);
    exit;
}

if ($route === 'admin/week4-checklist') {
    require_admin();
    render_page('admin/week4-checklist', [
        'site' => $site,
        'categories' => $categories,
        'items' => week_four_qa_checklist(),
        'backlog' => week_five_backlog(),
    ]);
    exit;
}

if ($route === 'admin/week5-checklist') {
    require_admin();
    render_page('admin/week5-checklist', [
        'site' => $site,
        'categories' => $categories,
        'items' => week_five_qa_checklist(),
        'backlog' => week_six_backlog(),
        'smokeChecks' => admin_smoke_checks(),
    ]);
    exit;
}

if ($route === 'admin/week6-checklist') {
    require_admin();
    render_page('admin/week6-checklist', [
        'site' => $site,
        'categories' => $categories,
        'items' => week_six_qa_checklist(),
        'backlog' => week_seven_backlog(),
        'smokeChecks' => admin_smoke_checks(),
    ]);
    exit;
}

if ($route === 'admin/week7-checklist') {
    require_admin();
    render_page('admin/week7-checklist', [
        'site' => $site,
        'categories' => $categories,
        'items' => week_seven_qa_checklist(),
        'backlog' => week_eight_backlog(),
        'smokeChecks' => admin_smoke_checks(),
    ]);
    exit;
}

if ($route === 'admin/db-health') {
    require_admin();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'database' => db_is_ready() ? 'connected' : 'not_configured_or_unavailable',
        'checked_at' => gmdate('c'),
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

if ($route === 'admin/qa') {
    require_admin();
    render_page('admin/qa', [
        'site' => $site,
        'categories' => $categories,
        'checks' => qa_checks(),
    ]);
    exit;
}

if ($route === 'admin/launch-checklist') {
    require_admin();
    $items = launch_checklist();
    render_page('admin/launch-checklist', [
        'site' => $site,
        'categories' => $categories,
        'items' => $items,
        'ready' => launch_ready($items),
    ]);
    exit;
}

if ($route === 'admin/articles') {
    require_admin();
    $filters = [
        'status' => (string) ($_GET['status'] ?? ''),
        'category' => (string) ($_GET['category'] ?? ''),
        'q' => (string) ($_GET['q'] ?? ''),
        'from' => (string) ($_GET['from'] ?? ''),
        'to' => (string) ($_GET['to'] ?? ''),
        'sort' => (string) ($_GET['sort'] ?? 'updated_desc'),
        'xhs' => is_string($_GET['xhs'] ?? null) && (in_array($_GET['xhs'], ['yes', 'no'], true) || isset(XHS_TOPICS[$_GET['xhs']])) ? $_GET['xhs'] : '',
    ];
    render_page('admin/articles', [
        'site' => $site,
        'categories' => $categories,
        'adminCategories' => admin_categories(),
        'articles' => admin_articles($filters),
        'filters' => $filters,
        'statusCounts' => admin_article_status_counts(),
        'flash' => (string) ($_GET['flash'] ?? ''),
        'dbReady' => db_is_ready(),
        'user' => current_user(),
    ]);
    exit;
}

if (preg_match('#^admin/articles/(\d+)/status$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $articleId = (int) $matches[1];
    $result = transition_article_status($articleId, (string) ($_POST['status'] ?? ''));
    $target = (string) ($_POST['return'] ?? 'list') === 'edit'
        ? url('admin/articles/' . $articleId . '/edit')
        : url('admin/articles');
    $flash = $result['ok'] ? '状态已更新。' : ('无法发布：' . implode(' ', $result['errors']));
    $sep = strpos($target, '?') === false ? '?' : '&';
    header('Location: ' . $target . $sep . 'flash=' . rawurlencode($flash));
    exit;
}

if (preg_match('#^admin/articles/(\d+)/duplicate$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $result = duplicate_article((int) $matches[1]);
    if ($result['ok']) {
        header('Location: ' . url('admin/articles/' . $result['id'] . '/edit') . '?flash=' . rawurlencode('已创建副本。'));
        exit;
    }
    header('Location: ' . url('admin/articles') . '?flash=' . rawurlencode('复制失败：' . implode(' ', $result['errors'])));
    exit;
}

if (preg_match('#^admin/articles/(\d+)/delete$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $result = delete_article((int) $matches[1]);
    $flash = $result['ok'] ? 'Article deleted.' : ('Delete failed: ' . implode(' ', $result['errors']));
    header('Location: ' . url('admin/articles') . '?flash=' . rawurlencode($flash));
    exit;
}

if (preg_match('#^admin/articles/(\d+)/preview$#', $route, $matches)) {
    require_admin();
    $articleId = (int) $matches[1];
    $article = admin_article_by_id($articleId);
    if (!$article || !can_edit_article($article)) {
        http_response_code($article ? 403 : 404);
        render_page($article ? '403' : '404', compact('site', 'categories'));
        exit;
    }
    $preview = admin_article_preview($articleId);
    if (!$preview) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    render_page('admin/article-preview', [
        'site' => $site,
        'categories' => $categories,
        'article' => $preview,
        'related' => [],
    ]);
    exit;
}

if ($route === 'admin/articles/new') {
    require_admin();
    if (!can_create_article()) {
        http_response_code(403);
        render_page('403', compact('site', 'categories'));
        exit;
    }
    $errors = [];
    $form = article_form_defaults();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $result = save_article($_POST);
        if ($result['ok']) {
            header('Location: ' . url('admin/articles'));
            exit;
        }
        $errors = $result['errors'];
        $form = array_replace($form, $_POST);
    }

    render_page('admin/article-form', [
        'site' => $site,
        'categories' => $categories,
        'adminCategories' => admin_categories(),
        'authors' => admin_authors(),
        'editors' => admin_editors(),
        'form' => $form,
        'errors' => $errors,
        'mode' => 'create',
        'action' => url('admin/articles/new'),
        'articleId' => 0,
        'currentStatus' => 'draft',
        'checklist' => [],
        'seoChecklist' => [],
        'auditLogs' => [],
        'flash' => '',
    ]);
    exit;
}

if (preg_match('#^admin/articles/(\d+)/edit$#', $route, $matches)) {
    require_admin();
    $articleId = (int) $matches[1];
    $article = admin_article_by_id($articleId);
    if (!$article) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    if (!can_edit_article($article)) {
        http_response_code(403);
        render_page('403', compact('site', 'categories'));
        exit;
    }

    $errors = [];
    $form = article_to_form($article);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $result = save_article($_POST, $articleId);
        if ($result['ok']) {
            if (isset($_POST['market_signal'])) {
                set_article_mood($articleId, article_mood_value($_POST['market_signal']), (string) ($_POST['signal_reason'] ?? ''));
            }
            save_article_guide($articleId, $_POST); // does nothing unless the guide fields were on the form
            header('Location: ' . url('admin/articles/' . $articleId . '/edit') . '?flash=' . rawurlencode('已保存。'));
            exit;
        }
        $errors = $result['errors'];
        $form = array_replace($form, $_POST);
    }

    render_page('admin/article-form', [
        'site' => $site,
        'categories' => $categories,
        'adminCategories' => admin_categories(),
        'authors' => admin_authors(),
        'editors' => admin_editors(),
        'form' => $form,
        'errors' => $errors,
        'mode' => 'edit',
        'action' => url('admin/articles/' . $articleId . '/edit'),
        'articleId' => $articleId,
        'currentStatus' => (string) $article['status'],
        'checklist' => publish_checklist(array_merge($article, [
            'category_id' => $article['category_id'],
        ])),
        'seoChecklist' => seo_article_checklist($article),
        'auditLogs' => article_audit_logs($articleId),
        'flash' => (string) ($_GET['flash'] ?? ''),
        'warnings' => article_warnings($article),
        'riskCategories' => ai_risk_categories(),
        'claims' => article_claims($articleId),
        'claimTypes' => ai_claim_types(),
        'suggestedClaims' => extract_article_claims_locally($article),
    ]);
    exit;
}

if ($route === 'admin/social') {
    require_admin();
    $filters = [
        'channel' => (string) ($_GET['channel'] ?? ''),
        'status' => (string) ($_GET['status'] ?? ''),
        'q' => (string) ($_GET['q'] ?? ''),
    ];
    render_page('admin/social', [
        'site' => $site,
        'categories' => $categories,
        'posts' => social_posts_index($filters),
        'channels' => social_channels(),
        'statusOptions' => social_post_status_options(),
        'statusCounts' => social_status_counts(),
        'filters' => $filters,
        'flash' => (string) ($_GET['flash'] ?? ''),
    ]);
    exit;
}

if ($route === 'admin/social/schedule') {
    require_admin();
    $filters = [
        'scheduled' => (string) ($_GET['scheduled'] ?? 'today'),
        'channel' => (string) ($_GET['channel'] ?? ''),
        'status' => (string) ($_GET['status'] ?? ''),
        'q' => (string) ($_GET['q'] ?? ''),
    ];
    if (!array_key_exists($filters['scheduled'], social_schedule_segments())) {
        $filters['scheduled'] = 'today';
    }
    render_page('admin/social-schedule', [
        'site' => $site,
        'categories' => $categories,
        'posts' => social_scheduled_posts($filters),
        'summary' => social_schedule_summary(),
        'channels' => social_channels(),
        'statusOptions' => social_post_status_options(),
        'filters' => $filters,
    ]);
    exit;
}

if ($route === 'admin/social/schedule.csv') {
    require_admin();
    $filters = [
        'scheduled' => (string) ($_GET['scheduled'] ?? 'today'),
        'channel' => (string) ($_GET['channel'] ?? ''),
        'status' => (string) ($_GET['status'] ?? ''),
        'q' => (string) ($_GET['q'] ?? ''),
    ];
    export_social_schedule_csv($filters);
    exit;
}

if (preg_match('#^admin/articles/(\d+)/wechat-draft$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $articleId = (int) $matches[1];
    $article = admin_article_by_id($articleId);
    if (!$article) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    $url = canonical_url('article/' . (string) ($article['slug'] ?? ''));
    $html = wechat_build_content_html((string) ($article['body'] ?? ''), $url);
    $r = wechat_create_draft((string) ($article['title'] ?? ''), (string) ($article['brief'] ?? ''), $html, $url);
    if (function_exists('record_social_dispatch')) {
        record_social_dispatch('wechat', 'article', $articleId, !empty($r['ok']), (string) ($r['media_id'] ?? ''), !empty($r['ok']) ? 'draft(manual)' : (string) ($r['error'] ?? ''));
    }
    $flash = !empty($r['ok'])
        ? '✅ 已在公众号草稿箱创建草稿（media_id ' . (string) ($r['media_id'] ?? '') . '）。请到公众号后台审核后群发。'
        : ('⚠️ 创建微信草稿失败：' . (string) ($r['error'] ?? ''));
    header('Location: ' . url('admin/articles/' . $articleId . '/social') . '?flash=' . rawurlencode($flash) . '#assisted');
    exit;
}

if ($route === 'admin/daily-distribution') {
    require_admin();
    $platform = (string) ($_GET['platform'] ?? 'x');
    $todayArticles = function_exists('todays_distribution_articles') ? todays_distribution_articles() : [];
    $distItems = [];
    foreach ($todayArticles as $a) {
        $distItems[] = [
            'id' => (int) $a['id'],
            'title' => (string) $a['title'],
            'category' => (string) ($a['category_name'] ?? ''),
            'slug' => (string) $a['slug'],
            'packages' => function_exists('assisted_export_packages') ? assisted_export_packages($a) : [],
        ];
    }
    render_page('admin/daily-distribution', [
        'site' => $site,
        'categories' => $categories,
        'distItems' => $distItems,
        'digestText' => build_daily_digest_text($todayArticles, $platform),
        'digestXhs' => build_daily_digest_text(array_values(array_filter($todayArticles, static fn (array $a): bool => xhs_topic((int) $a['id']) !== '')), 'xiaohongshu'),
        'platform' => $platform,
        'today' => date('Y-m-d'),
    ]);
    exit;
}

// 小红书: edit, then download one file to import on their creator page (src/xiaohongshu.php).
if (preg_match('#^admin/articles/(\d+)/xiaohongshu$#', $route, $matches)) {
    require_admin();
    $articleId = (int) $matches[1];
    $article = admin_article_by_id($articleId);
    if (!$article) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    if ((string) $article['status'] !== 'published') {
        header('Location: ' . url('admin/articles/' . $articleId . '/edit'));
        exit;
    }
    $op = is_string($_POST['op'] ?? null) ? $_POST['op'] : '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !is_cross_site_post()) {
        $back = static function (string $flash) use ($articleId): never {
            header('Location: ' . url('admin/articles/' . $articleId . '/xiaohongshu') . '?flash=' . rawurlencode($flash));
            exit;
        };
        if ($op === 'topic') {
            $topic = is_string($_POST['topic'] ?? null) ? $_POST['topic'] : '?';
            $back(!xhs_set_topic($articleId, $topic) ? '没有保存，请再试一次。' : ($topic === '' ? '已标为不发小红书。' : '已标为「' . XHS_TOPICS[$topic]['label'] . '」。'));
        }
        // Only marked subjects may go to 小红书; 'unposted' stays possible to correct a mistake.
        if ($op !== 'unposted' && xhs_topic($articleId) === '') {
            $back('这篇没有标为可以发小红书的内容，请先选分类。');
        }
        if ($op === 'word' || $op === 'markdown') {
            $field = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim(str_replace("\r\n", "\n", $_POST[$key])) : '';
            $title = xhs_title($field('title') !== '' ? $field('title') : (string) $article['title']);
            $text = xhs_clean(trim($field('intro') . "\n\n" . $field('text')));
            if (preg_match('/' . XHS_BLANK . '/u', $text)) {
                $back('还有没填的空（【你……】）。换成你自己的经历，或者删掉那句，再下载。');
            }
            $name = trim((string) preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', ' ', $title)) . ($op === 'word' ? '.docx' : '.md');
            $file = $op === 'word' ? xhs_word_file($title, $text, empty($_POST['picture']) ? null : xhs_picture($article))
                : $text . "\n";
            header('Content-Type: ' . ($op === 'word' ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' : 'text/markdown; charset=utf-8'));
            header('Content-Disposition: attachment; filename="xiaohongshu-' . $articleId . ($op === 'word' ? '.docx' : '.md') . '"; filename*=UTF-8\'\'' . rawurlencode($name));
            header('Content-Length: ' . strlen($file));
            header('Cache-Control: no-store');
            echo $file;
            exit;
        }
        // Write or check with the AI; each step is one request, because a page may only wait about a minute.
        if (in_array($op, ['prepare', 'rewrite', 'openings', 'review', 'save'], true)) {
            session_write_close();
            @set_time_limit(120);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            $field = static fn (string $key, int $max): string => is_string($_POST[$key] ?? null) ? mb_substr(trim(str_replace("\r\n", "\n", $_POST[$key])), 0, $max, 'UTF-8') : '';
            $plain = xhs_note($article, [], xhs_topic($articleId));
            if ($op === 'save') {
                $answer = $field('text', 20000) === '' ? ['ok' => false] : xhs_save_edits($articleId, $plain, ['title' => $field('title', 60), 'intro' => $field('intro', 500), 'text' => $field('text', 20000)]);
            } elseif ($op === 'openings') {
                $answer = xhs_openings($field('title', 60), $field('text', 20000));
                $state = xhs_prepared($articleId, $plain);
                if ($answer['ok'] && $state['note'] !== null) {
                    $state['note']['openings'] = $answer['openings'];
                    xhs_prepared_save($articleId, $plain, $state);
                }
            } elseif ($op === 'review') {
                $answer = xhs_review($field('title', 60), trim($field('intro', 500) . "\n\n" . $field('text', 20000)), $plain['text']);
            } else {
                $state = xhs_prepare($articleId, $plain, xhs_topic($articleId), $op === 'rewrite');
                $answer = ['ok' => $state['message'] === '', 'message' => $state['message'], 'note' => $state['note'], 'flags' => $state['flags']];
            }
            echo json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }
        if ($op === 'titles') {
            session_write_close(); // the AI takes a few seconds
            @set_time_limit(120);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode(xhs_title_ideas($article), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($op === 'posted' || $op === 'unposted') {
            $saved = xhs_mark_posted($articleId, $op === 'posted');
            $back(!$saved ? '没有保存，请再试一次。' : ($op === 'posted' ? '已记下：这篇发到了小红书。' : '已改为未发布。'));
        }
    }
    $post = social_posts_for_article($articleId)['xiaohongshu'] ?? [];
    $note = xhs_note($article, array_map(static fn (array $t): string => (string) $t['name'], article_tags($articleId)), xhs_topic($articleId));
    render_page('admin/article-xiaohongshu', [
        'site' => $site,
        'categories' => $categories,
        'article' => $article,
        'categorySlug' => (string) (array_column(admin_categories(), 'slug', 'id')[(int) $article['category_id']] ?? ''),
        'topic' => xhs_topic($articleId),
        'topicBy' => (string) (xhs_topics()[$articleId]['by'] ?? 'auto'),
        'note' => $note,
        'prepared' => xhs_prepared($articleId, $note),
        'checks' => xhs_checks(),
        'hasPicture' => trim((string) ($article['hero_image_path'] ?? '')) !== '' && xhs_picture($article) !== null,
        'postedAt' => ($post['status'] ?? '') === 'posted' ? (string) ($post['posted_at'] ?? '') : '',
        'flash' => (string) ($_GET['flash'] ?? ''),
    ]);
    exit;
}

if (preg_match('#^admin/articles/(\d+)/social$#', $route, $matches)) {
    require_admin();
    $articleId = (int) $matches[1];
    $article = admin_article_by_id($articleId);
    if (!$article) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    $articleForExport = $article;
    $articleForExport['tags'] = function_exists('article_tags')
        ? array_map(static fn ($t) => (string) $t['name'], article_tags($articleId))
        : [];
    render_page('admin/article-social', [
        'site' => $site,
        'categories' => $categories,
        'article' => $article,
        'posts' => social_posts_for_article($articleId),
        'channels' => social_channels(),
        'statusOptions' => social_post_status_options(),
        'assistedPackages' => function_exists('assisted_export_packages') ? assisted_export_packages($articleForExport) : [],
        'wechatStatus' => function_exists('wechat_config') ? wechat_config() : [],
        'wechatConfigured' => function_exists('wechat_configured') && wechat_configured(),
        'flash' => (string) ($_GET['flash'] ?? ''),
        'aiUsage' => ai_usage_summary(),
    ]);
    exit;
}

if (preg_match('#^admin/articles/(\d+)/social/([a-z_]+)/generate$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $articleId = (int) $matches[1];
    $channel = (string) $matches[2];
    $result = generate_social_caption($articleId, $channel);
    $flash = $result['ok'] ? ('已为 ' . $channel . ' 生成新文案。') : ($result['message'] ?? 'AI 生成失败。');
    header('Location: ' . url('admin/articles/' . $articleId . '/social') . '?flash=' . rawurlencode($flash));
    exit;
}

if (preg_match('#^admin/articles/(\d+)/social/([a-z_]+)/save$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $articleId = (int) $matches[1];
    $channel = (string) $matches[2];
    $result = save_social_post($articleId, $channel, $_POST);
    $flash = $result['ok'] ? '已保存。' : ($result['message'] ?? '保存失败。');
    header('Location: ' . url('admin/articles/' . $articleId . '/social') . '?flash=' . rawurlencode($flash) . '#ch-' . $channel);
    exit;
}

if (preg_match('#^admin/articles/(\d+)/social/([a-z_]+)/status$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $articleId = (int) $matches[1];
    $channel = (string) $matches[2];
    $next = (string) ($_POST['status'] ?? '');
    $result = update_social_post_status($articleId, $channel, $next);
    $flash = $result['ok'] ? ('状态已更新为 ' . $next) : ($result['message'] ?? '更新失败。');
    header('Location: ' . url('admin/articles/' . $articleId . '/social') . '?flash=' . rawurlencode($flash) . '#ch-' . $channel);
    exit;
}

if (preg_match('#^admin/articles/(\d+)/social/([a-z_]+)/delete$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $articleId = (int) $matches[1];
    $channel = (string) $matches[2];
    delete_social_post($articleId, $channel);
    header('Location: ' . url('admin/articles/' . $articleId . '/social') . '?flash=' . rawurlencode('已删除 ' . $channel . ' 的文案。'));
    exit;
}

if (preg_match('#^admin/articles/(\d+)/wechat-export$#', $route, $matches)) {
    require_admin();
    $articleId = (int) $matches[1];
    $article = admin_article_by_id($articleId);
    if (!$article) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    // Enrich with author + category for the export template.
    $pdo = db();
    if ($pdo instanceof PDO) {
        try {
            $statement = $pdo->prepare("SELECT a.name AS author_name, c.name AS category_name
                FROM articles ar
                LEFT JOIN authors a ON a.id = ar.author_id
                LEFT JOIN categories c ON c.id = ar.category_id
                WHERE ar.id = :id LIMIT 1");
            $statement->execute(['id' => $articleId]);
            $extra = $statement->fetch();
            if ($extra) {
                $article = array_merge($article, $extra);
            }
        } catch (Throwable $exception) {
        }
    }
    render_page('admin/article-wechat-export', [
        'site' => $site,
        'categories' => $categories,
        'article' => $article,
        'wechatHtml' => render_wechat_article_html($article),
    ]);
    exit;
}

// ===== W6D4 share cards: admin preview + public SVG =====
if (preg_match('#^admin/articles/(\d+)/share-cards$#', $route, $matches)) {
    require_admin();
    $articleId = (int) $matches[1];
    $article = admin_article_by_id($articleId);
    if (!$article) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    ensure_share_image_column();
    $flash = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $override = trim((string) ($_POST['social_image_path'] ?? ''));
        $pdo = db();
        if ($pdo instanceof PDO) {
            try {
                $pdo->prepare('UPDATE articles SET social_image_path = :p WHERE id = :id')
                    ->execute(['p' => $override !== '' ? $override : null, 'id' => $articleId]);
                $flash = '已保存社交图覆盖。';
                $article['social_image_path'] = $override;
            } catch (Throwable $exception) {
                $flash = '保存失败：' . $exception->getMessage();
            }
        }
    }
    // Provide category slug for palette
    $pdo = db();
    if ($pdo instanceof PDO && empty($article['category'])) {
        try {
            $cat = $pdo->prepare('SELECT slug, name FROM categories WHERE id = :id LIMIT 1');
            $cat->execute(['id' => (int) $article['category_id']]);
            $row = $cat->fetch();
            if ($row) {
                $article['category'] = $row['slug'];
                $article['category_name'] = $row['name'];
            }
        } catch (Throwable $exception) {
        }
    }
    render_page('admin/article-share-cards', [
        'site' => $site,
        'categories' => $categories,
        'article' => $article,
        'cardTypes' => share_card_types(),
        'shortFormat' => short_format_for_article($articleId) ?? [],
        'currentOgImage' => article_social_image_url($article),
        'flash' => $flash,
    ]);
    exit;
}

if (preg_match('#^share-card/([a-z0-9-]+)/([a-z]+)\.svg$#', $route, $matches)) {
    $slug = (string) $matches[1];
    $type = (string) $matches[2];
    if (!array_key_exists($type, share_card_types())) {
        $type = 'headline';
    }
    $article = find_article($slug);
    if ($article === null) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'not found';
        exit;
    }
    $sf = [];
    // find_article returns public shape; fetch id for short format
    $pdo = db();
    if ($pdo instanceof PDO) {
        try {
            $idStmt = $pdo->prepare('SELECT id FROM articles WHERE slug = :slug LIMIT 1');
            $idStmt->execute(['slug' => $slug]);
            $aid = (int) ($idStmt->fetchColumn() ?: 0);
            if ($aid > 0) {
                $sf = short_format_for_article($aid) ?? [];
            }
        } catch (Throwable $exception) {
        }
    }
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo render_share_card_svg($article, $type, $sf);
    exit;
}

// ===== W6D5 short format admin =====
if (preg_match('#^admin/articles/(\d+)/short-format$#', $route, $matches)) {
    require_admin();
    $articleId = (int) $matches[1];
    $article = admin_article_by_id($articleId);
    if (!$article) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    $flash = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $result = save_short_format($articleId, $_POST);
        $flash = $result['ok'] ? '已保存。' : ('保存失败：' . ($result['message'] ?? ''));
    }
    $sf = short_format_for_article($articleId);
    $form = $sf ? array_merge(short_format_form_defaults(), $sf) : short_format_form_defaults();
    if (empty($form['bullets'])) {
        $form['bullets'] = ['', '', ''];
    }
    render_page('admin/article-short-format', [
        'site' => $site,
        'categories' => $categories,
        'article' => $article,
        'form' => $form,
        'shortFormat' => $sf,
        'exportText' => $sf ? short_format_as_text($sf, $article) : '',
        'flash' => $flash,
        'aiUsage' => ai_usage_summary(),
    ]);
    exit;
}

if (preg_match('#^admin/articles/(\d+)/short-format/generate$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $articleId = (int) $matches[1];
    $result = generate_short_format($articleId);
    $flash = $result['ok'] ? '已用 AI 生成 60 秒看懂。' : ($result['message'] ?? 'AI 生成失败。');
    header('Location: ' . url('admin/articles/' . $articleId . '/short-format') . '?flash=' . rawurlencode($flash));
    exit;
}

if (preg_match('#^admin/articles/(\d+)/short-format/delete$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $articleId = (int) $matches[1];
    delete_short_format($articleId);
    header('Location: ' . url('admin/articles/' . $articleId . '/short-format') . '?flash=' . rawurlencode('已删除 60 秒看懂。'));
    exit;
}

// ===== W6D6 social analytics =====
if ($route === 'admin/social-analytics') {
    require_admin();
    render_page('admin/social-analytics', [
        'site' => $site,
        'categories' => $categories,
        'stats' => social_share_analytics(),
        'channels' => social_channels(),
    ]);
    exit;
}

if (preg_match('#^admin/articles/(\d+)/claims/add$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $articleId = (int) $matches[1];
    save_article_claim($articleId, (string) ($_POST['claim_type'] ?? ''), (string) ($_POST['content'] ?? ''), (string) ($_POST['source_url'] ?? ''));
    header('Location: ' . url('admin/articles/' . $articleId . '/edit') . '#claims');
    exit;
}

if (preg_match('#^admin/articles/(\d+)/claims/(\d+)/(verify|dispute|delete)$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $articleId = (int) $matches[1];
    $claimId = (int) $matches[2];
    $action = $matches[3];
    if ($action === 'delete') {
        delete_article_claim($claimId);
    } else {
        update_article_claim_status($claimId, $action === 'verify' ? 'verified' : 'disputed');
    }
    header('Location: ' . url('admin/articles/' . $articleId . '/edit') . '#claims');
    exit;
}

if ($route === 'admin/categories') {
    require_admin();
    render_page('admin/categories', [
        'site' => $site,
        'categories' => $categories,
        'adminCategories' => admin_categories(),
        'dbReady' => db_is_ready(),
    ]);
    exit;
}

if ($route === 'admin/seed-launch-articles' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $seedResult = seed_launch_articles();
    render_page('admin/seed-result', [
        'site' => $site,
        'categories' => $categories,
        'seedResult' => $seedResult,
    ]);
    exit;
}

if ($route === 'admin/ai-drafts') {
    require_admin();
    ensure_ai_quality_columns();
    $statusFilter = (string) ($_GET['status'] ?? '');
    $sectionFilter = (string) ($_GET['section_slug'] ?? '');
    // The 'approved' tab also matches legacy 'accepted' rows.
    $statusForQuery = $statusFilter === 'approved' ? ['approved', 'accepted'] : $statusFilter;
    $drafts = ai_drafts([
        'status' => $statusForQuery,
        'section_slug' => $sectionFilter,
    ]);
    foreach ($drafts as &$d) {
        $d['_quality'] = ai_draft_quality_score($d);
        $d['_warnings'] = ai_draft_warnings($d);
    }
    unset($d);
    $statusCounts = ai_draft_status_counts(['section_slug' => $sectionFilter]);
    render_page('admin/ai-drafts', [
        'site' => $site,
        'categories' => $categories,
        'drafts' => $drafts,
        'templates' => editorial_bot_templates(),
        'statusOptions' => ai_draft_status_options(),
        'statusCounts' => $statusCounts,
        'totalCount' => array_sum($statusCounts),
        'filters' => [
            'status' => $statusFilter,
            'section_slug' => $sectionFilter,
        ],
        'aiProvider' => ai_provider_status(),
        'aiUsage' => ai_usage_summary(),
    ]);
    exit;
}

if ($route === 'admin/ai-bots') {
    require_admin();
    $flash = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (($_POST['action'] ?? '') === 'reset') {
            $result = reset_ai_bot_profile((string) ($_POST['section_slug'] ?? ''));
        } else {
            $result = save_ai_bot_profile($_POST);
        }
        $flash = (string) ($result['message'] ?? ($result['ok'] ? 'Saved.' : 'Save failed.'));
    }
    render_page('admin/ai-bots', [
        'site' => $site,
        'categories' => $categories,
        'bots' => ai_bot_profiles(false),
        'defaults' => ai_bot_profile_defaults(),
        'flash' => $flash,
    ]);
    exit;
}

if ($route === 'admin/ai-intake') {
    require_admin();
    $form = ai_story_intake_defaults();
    $message = (string) ($_GET['message'] ?? '');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $result = generate_ai_story_brief($_POST);
        if ($result['ok']) {
            header('Location: ' . url('admin/ai-intake') . '?brief=' . (int) $result['id']);
            exit;
        }
        $message = (string) ($result['message'] ?? 'Brief generation failed.');
        $form = array_replace($form, $_POST);
    }
    $briefId = (int) ($_GET['brief'] ?? 0);
    render_page('admin/ai-intake', [
        'site' => $site,
        'categories' => $categories,
        'bots' => ai_bot_profiles(true),
        'form' => $form,
        'message' => $message,
        'selectedBrief' => $briefId > 0 ? ai_story_intake_by_id($briefId) : null,
        'briefs' => ai_story_intakes(20),
        'aiProvider' => ai_provider_status(),
        'aiUsage' => ai_usage_summary(),
    ]);
    exit;
}

if ($route === 'admin/ai-drafts/new') {
    require_admin();
    $errors = [];
    $form = ai_draft_form_defaults();
    foreach (['section_slug', 'topic_angle', 'source_links', 'target_reader', 'urgency'] as $prefillKey) {
        if (isset($_GET[$prefillKey])) {
            $form[$prefillKey] = (string) $_GET[$prefillKey];
        }
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $result = generate_ai_draft($_POST);
        if ($result['ok']) {
            header('Location: ' . url('admin/ai-drafts/' . $result['id']));
            exit;
        }
        $errors = $result['errors'];
        $form = array_replace($form, $_POST);
    }

    render_page('admin/ai-draft-form', [
        'site' => $site,
        'categories' => $categories,
        'templates' => editorial_bot_templates(),
        'form' => $form,
        'errors' => $errors,
        'aiProvider' => ai_provider_status(),
        'aiUsage' => ai_usage_summary(),
    ]);
    exit;
}

if ($route === 'admin/subscribers') {
    require_admin();
    $filters = [
        'q' => (string) ($_GET['q'] ?? ''),
        'status' => (string) ($_GET['status'] ?? ''),
        'source' => (string) ($_GET['source'] ?? ''),
    ];
    render_page('admin/subscribers', [
        'site' => $site,
        'categories' => $categories,
        'subscribers' => admin_subscribers($filters),
        'analytics' => subscriber_growth_analytics(),
        'filters' => $filters,
    ]);
    exit;
}

if ($route === 'admin/subscribers.csv') {
    require_admin();
    output_subscribers_csv([
        'q' => (string) ($_GET['q'] ?? ''),
        'status' => (string) ($_GET['status'] ?? ''),
        'source' => (string) ($_GET['source'] ?? ''),
    ]);
    exit;
}

if ($route === 'admin/customers') {
    require_admin();
    if (!user_has_role(['admin'])) {
        http_response_code(403);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        header('Location: ' . url('admin/customers') . '?flash=' . rawurlencode(save_service_price(is_string($_POST['price'] ?? null) ? $_POST['price'] : '')), true, 303);
        exit;
    }
    $sync = sync_service_orders();
    render_page('admin/customers', [
        'site' => $site,
        'categories' => $categories,
        'mode' => payments_mode(),
        'sync' => $sync,
        'orders' => service_orders(),
        'price' => service_price(),
        'flash' => is_string($_GET['flash'] ?? null) ? $_GET['flash'] : '',
    ]);
    exit;
}

// Take content off the site when someone asks: list and search, confirm, then the record with its undo.
if ($route === 'admin/company-names') {
    require_admin();
    header('Cache-Control: private, no-store');
    $posted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    if (!can_publish_article() || ($posted && is_cross_site_post())) {
        http_response_code(403);
        render_page('403', compact('site', 'categories'));
        exit;
    }
    $field = static fn (string $key): string => is_string($_REQUEST[$key] ?? null) ? trim($_REQUEST[$key]) : '';
    $error = '';
    if ($posted) {
        @set_time_limit(60);
        $flash = '';
        if ($field('op') === 'add') {
            $error = company_add($field('zh'), $field('en'), $field('code'));
            $flash = '已加入「' . $field('zh') . '」。新文章马上生效，旧文章会在一小时内补上。';
        } elseif ($field('op') === 'remove') {
            db()->prepare('DELETE FROM company_names WHERE id = ?')->execute([(int) $field('id')]);
            $flash = '已从名单里移除。已经标注过的文章不变。';
        } elseif ($field('op') === 'add-person') {
            $error = person_add($field('pzh'), $field('pen'));
            $flash = '已加入「' . $field('pzh') . ' (' . $field('pen') . ')」。新文章马上生效，旧文章会在一小时内补上。';
        } elseif ($field('op') === 'remove-person') {
            db()->prepare('DELETE FROM person_names WHERE id = ?')->execute([(int) $field('id')]);
            $flash = '已移除。';
        } elseif ($field('op') === 'scan') {
            $done = company_scan(25);
            $flash = $done['done'] !== '' ? '旧内容已全部补上。' : '又补了一批，剩下的会自动继续。';
        } elseif ($field('op') === 'off') {
            $undo = company_names_undo();
            $flash = '已停用自动标注，还原了 ' . $undo['restored'] . ' 处。' . ($undo['done'] ? '' : '还有一些没还原，请再点一次。');
        } elseif ($field('op') === 'on') {
            set_pipeline_setting('company_names_off', '');
            $flash = '已重新启用。旧文章会在一小时内补上。';
        }
        if ($error === '') {
            header('Location: ' . url('admin/company-names') . '?flash=' . rawurlencode($flash), true, 303);
            exit;
        }
    }
    render_page('admin/company-names', [
        'site' => $site, 'categories' => $categories, 'error' => $error, 'flash' => $field('flash'), 'query' => $field('q'),
        'form' => ['zh' => $field('zh'), 'en' => $field('en'), 'code' => $field('code'), 'pzh' => $field('pzh'), 'pen' => $field('pen'), 'op' => $field('op')],
        'people' => person_custom_rows(), 'missing' => person_rows('missing'), 'learned' => person_rows('source'),
        'state' => company_scan_state(), 'custom' => company_custom_rows(), 'left' => (int) db()->query('SELECT COUNT(*) FROM company_name_undo')->fetchColumn(),
    ]);
    exit;
}

if ($route === 'admin/takedowns' || strpos($route, 'admin/takedowns/') === 0) {
    require_admin();
    if (!can_archive_article() || (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && is_cross_site_post())) {
        http_response_code(403);
        render_page('403', compact('site', 'categories'));
        exit;
    }
    header('Cache-Control: private, no-store');
    $posted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    $flash = is_string($_GET['flash'] ?? null) ? $_GET['flash'] : '';
    $flashOk = ($_GET['ok'] ?? '1') !== '0';

    if ($route === 'admin/takedowns') {
        $query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $found = $query !== '' ? (takedown_items_in_text($query) ?: takedown_search($query)) : [];
        if (count($found) === 1 && preg_match('#(article|newsletter)/#', $query)) {
            header('Location: ' . url('admin/takedowns/new') . '?' . $found[0]['kind'] . '=' . $found[0]['id']);
            exit;
        }
        render_page('admin/takedowns', [
            'site' => $site, 'categories' => $categories, 'flash' => $flash, 'query' => $query, 'found' => $found,
            'requests' => open_copyright_requests(), 'records' => takedown_records(),
        ]);
        exit;
    }

    if ($route === 'admin/takedowns/new') {
        $source = $posted ? $_POST : $_GET;
        $request = contact_message_get(is_scalar($source['message'] ?? null) ? (int) $source['message'] : 0);
        if ($posted) {
            $done = [];
            $errors = [];
            foreach (array_unique(array_filter((array) ($_POST['items'] ?? []), 'is_string')) as $key) {
                if (!preg_match('/^(article|issue)-(\d+)$/', $key, $m)) {
                    continue;
                }
                $result = withdraw_content($m[1], (int) $m[2], [
                    'reason' => is_string($_POST['reason'] ?? null) ? $_POST['reason'] : '',
                    'requester' => is_string($_POST['requester'] ?? null) ? $_POST['requester'] : '',
                    'note' => is_string($_POST['note'] ?? null) ? $_POST['note'] : '',
                    'message_id' => $request['id'] ?? 0,
                ]);
                if ($result['id']) {
                    $done[] = $result;
                }
                if (!$result['ok']) {
                    $errors[] = $result['message'];
                }
            }
            if (!$done) {
                $back = array_filter(['message' => $request['id'] ?? 0, 'flash' => $errors[0] ?? '请先勾选要撤下的内容。']);
                if (preg_match('/^(article|issue)-(\d+)$/', is_string($_POST['items'][0] ?? null) ? $_POST['items'][0] : '', $m)) {
                    $back[$m[1]] = $m[2];
                }
                header('Location: ' . url(count($back) > 1 ? 'admin/takedowns/new' : 'admin/takedowns') . '?' . http_build_query($back), true, 303);
                exit;
            }
            $message = $errors ? implode(' ', array_unique($errors)) : (count($done) > 1 ? '已撤下 ' . count($done) . ' 篇。' : '已撤下。');
            if ($request && $request['status'] === 'new') {
                if (!$errors && !empty($_POST['notify'])) {
                    $reply = reply_to_contact_message((int) $request['id'], is_string($_POST['reply'] ?? null) ? $_POST['reply'] : '');
                    $message .= $reply['ok'] ? '也已发邮件告诉对方。' : '但邮件没有发出，请到联系留言里回复对方。';
                } elseif (!$errors) {
                    set_contact_message_status((int) $request['id'], 'archived');
                }
            }
            header('Location: ' . url('admin/takedowns' . (count($done) === 1 ? '/' . $done[0]['id'] : '')) . '?' . http_build_query(['flash' => $message, 'ok' => $errors ? '0' : '1']), true, 303);
            exit;
        }
        $items = $request ? takedown_items_in_text((string) $request['message']) : [];
        foreach (['article', 'issue'] as $kind) {
            $item = is_scalar($_GET[$kind] ?? null) ? takedown_item($kind, (int) $_GET[$kind]) : null;
            if ($item && !in_array([$item['kind'], $item['id']], array_map(static fn (array $i): array => [$i['kind'], $i['id']], $items), true)) {
                $items[] = $item;
            }
        }
        foreach ($items as $i => $item) {
            $items[$i]['taken'] = (int) (active_takedown($item['kind'], $item['id'])['id'] ?? 0);
            $items[$i]['plan'] = takedown_plan($item);
            $items[$i]['issues'] = $item['kind'] !== 'article' ? [] : array_map(static function (array $issue) use ($item): array {
                $issue['mentions'] = mb_strpos($issue['subject'] . $issue['intro'] . $issue['outro'], $item['title'], 0, 'UTF-8') !== false;
                return $issue;
            }, takedown_article_issues($item['id']));
        }
        render_page('admin/takedown-new', [
            'site' => $site, 'categories' => $categories, 'flash' => $flash, 'request' => $request, 'items' => $items,
            'reply' => takedown_reply_text(array_column($items, 'title'), $request !== null && $request['subject'] === 'Copyright request'),
        ]);
        exit;
    }

    $record = preg_match('#^admin/takedowns/(\d+)$#', $route, $matches) ? takedown_by_id((int) $matches[1]) : null;
    if (!$record) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    if ($posted) {
        $recordId = (int) $record['id'];
        $action = $_POST['action'] ?? '';
        $result = ['ok' => true, 'message' => ''];
        if ($action === 'undo') {
            $result = undo_takedown($recordId);
        } elseif ($action === 'retry') {
            run_takedown_steps($recordId);
            $left = array_filter(takedown_by_id($recordId)['steps'], static fn (array $s): bool => $s['state'] === 'failed');
            $result = $left ? ['ok' => false, 'message' => '还有没成功的，请看下面的说明。'] : ['ok' => true, 'message' => '都处理好了。'];
        } elseif ($action === 'done') {
            mark_takedown_step($recordId, is_string($_POST['step'] ?? null) ? $_POST['step'] : '');
        }
        header('Location: ' . url('admin/takedowns/' . $recordId) . '?' . http_build_query(['flash' => $result['message'], 'ok' => $result['ok'] ? '1' : '0']), true, 303);
        exit;
    }
    render_page('admin/takedown-record', ['site' => $site, 'categories' => $categories, 'flash' => $flash, 'flashOk' => $flashOk, 'record' => $record]);
    exit;
}

if ($route === 'admin/contact') {
    require_admin();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        $back = (string) ($_POST['status'] ?? '');
        $flash = '';
        if ($action === 'reply') {
            $r = reply_to_contact_message($id, (string) ($_POST['reply_body'] ?? ''));
            $flash = (string) ($r['message'] ?? '');
        } elseif ($action === 'archive') {
            set_contact_message_status($id, 'archived');
            $flash = '已归档。';
        } elseif ($action === 'unarchive') {
            set_contact_message_status($id, 'new');
            $flash = '已恢复为未回复。';
        }
        $query = [];
        if ($back !== '') {
            $query['status'] = $back;
        }
        if ($flash !== '') {
            $query['flash'] = $flash;
        }
        $target = url('admin/contact') . ($query ? ('?' . http_build_query($query)) : '');
        header('Location: ' . $target);
        exit;
    }
    $activeStatus = (string) ($_GET['status'] ?? '');
    render_page('admin/contact', [
        'site' => $site,
        'categories' => $categories,
        'messages' => admin_contact_messages($activeStatus),
        'counts' => contact_message_counts(),
        'activeStatus' => $activeStatus,
        'openId' => (int) ($_GET['reply'] ?? 0),
        'flash' => (string) ($_GET['flash'] ?? ''),
    ]);
    exit;
}

if (preg_match('#^admin/ai-drafts/(\d+)/tone$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $draftId = (int) $matches[1];
    $preset = (string) ($_POST['preset'] ?? '');
    $presets = ai_tone_presets();
    if (!isset($presets[$preset])) {
        header('Location: ' . url('admin/ai-drafts/' . $draftId) . '?message=' . rawurlencode('未知语气预设。'));
        exit;
    }
    $result = ai_rewrite_section($draftId, 'body', $presets[$preset]['instruction']);
    $flash = $result['ok'] ? ('已套用「' . $presets[$preset]['label'] . '」语气。') : ($result['message'] ?? '改写失败。');
    header('Location: ' . url('admin/ai-drafts/' . $draftId) . '?message=' . rawurlencode($flash));
    exit;
}


if (preg_match('#^admin/ai-drafts/(\d+)$#', $route, $matches)) {
    require_admin();
    $draftId = (int) $matches[1];
    $draft = ai_draft_by_id($draftId);
    if (!$draft) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }

    render_page('admin/ai-draft-detail', [
        'site' => $site,
        'categories' => $categories,
        'draft' => $draft,
        'templates' => editorial_bot_templates(),
        'rewriteTargets' => ai_rewrite_targets(),
        'tonePresets' => ai_tone_presets(),
        'factChecks' => ai_draft_checks($draftId),
        'versions' => ai_draft_versions($draftId),
        'message' => (string) ($_GET['message'] ?? ''),
    ]);
    exit;
}

if (preg_match('#^admin/ai-drafts/(\d+)/status$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    update_ai_draft_status((int) $matches[1], (string) ($_POST['status'] ?? 'reviewed'));
    header('Location: ' . url('admin/ai-drafts/' . (int) $matches[1]));
    exit;
}

if (preg_match('#^admin/ai-drafts/(\d+)/rewrite$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $draftId = (int) $matches[1];
    $result = ai_rewrite_section($draftId, (string) ($_POST['target'] ?? ''), (string) ($_POST['instruction'] ?? ''));
    $flash = $result['ok'] ? '已重写。' : ($result['message'] ?? '改写失败。');
    header('Location: ' . url('admin/ai-drafts/' . $draftId) . '?message=' . rawurlencode($flash));
    exit;
}

if (preg_match('#^admin/ai-drafts/(\d+)/check$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $draftId = (int) $matches[1];
    update_ai_draft_check($draftId, (string) ($_POST['key'] ?? ''), !empty($_POST['passed']));
    header('Location: ' . url('admin/ai-drafts/' . $draftId));
    exit;
}

if (preg_match('#^admin/ai-drafts/(\d+)/restore/(\d+)$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $draftId = (int) $matches[1];
    $versionId = (int) $matches[2];
    $result = restore_ai_draft_version($versionId);
    $flash = $result['ok'] ? '已恢复到该版本。' : ($result['message'] ?? '恢复失败。');
    header('Location: ' . url('admin/ai-drafts/' . $draftId) . '?message=' . rawurlencode($flash));
    exit;
}

if ($route === 'admin/ai-templates') {
    require_admin();
    $flash = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (($_POST['action'] ?? '') === 'reset') {
            reset_ai_task_template((string) ($_POST['task_key'] ?? ''));
            $flash = '已重置为默认提示词。';
        } else {
            $result = save_ai_task_template($_POST);
            $flash = $result['ok'] ? '已保存。' : implode(' ', $result['errors']);
        }
    }

    render_page('admin/ai-templates', [
        'site' => $site,
        'categories' => $categories,
        'templates' => ai_task_templates(),
        'defaults' => ai_task_template_defaults(),
        'flash' => $flash,
    ]);
    exit;
}

if ($route === 'admin/newsletter') {
    require_admin();
    render_page('admin/newsletter-issues', [
        'site' => $site,
        'categories' => $categories,
        'issues' => newsletter_issues([]),
        'providerStatus' => email_provider_status(),
        'flash' => (string) ($_GET['flash'] ?? ''),
    ]);
    exit;
}

if ($route === 'admin/newsletter/schedule') {
    require_admin();
    $filters = [
        'scheduled' => (string) ($_GET['scheduled'] ?? 'today'),
        'status' => (string) ($_GET['status'] ?? ''),
    ];
    if (!array_key_exists($filters['scheduled'], newsletter_schedule_segments())) {
        $filters['scheduled'] = 'today';
    }
    $issues = scheduled_newsletter_queue($filters);
    foreach ($issues as &$issue) {
        $issue['articles'] = newsletter_issue_articles((int) $issue['id']);
        $issue['checklist'] = newsletter_presend_checklist($issue);
    }
    unset($issue);
    render_page('admin/newsletter-schedule', [
        'site' => $site,
        'categories' => $categories,
        'issues' => $issues,
        'summary' => newsletter_schedule_summary(),
        'segments' => newsletter_schedule_segments(),
        'filters' => $filters,
        'providerStatus' => email_provider_status(),
    ]);
    exit;
}

if ($route === 'admin/newsletter/new') {
    require_admin();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $result = save_newsletter_issue($_POST);
        if ($result['ok']) {
            header('Location: ' . url('admin/newsletter/' . $result['id'] . '/edit') . '?flash=' . rawurlencode('新建期号已创建。'));
            exit;
        }
        render_page('admin/newsletter-issue-form', [
            'site' => $site,
            'categories' => $categories,
            'issue' => null,
            'form' => array_replace(newsletter_issue_form_defaults(), $_POST),
            'errors' => $result['errors'] ?? [],
            'mode' => 'create',
            'action' => url('admin/newsletter/new'),
            'availableArticles' => [],
            'providerStatus' => email_provider_status(),
            'sends' => [],
            'checklist' => [],
        ]);
        exit;
    }
    render_page('admin/newsletter-issue-form', [
        'site' => $site,
        'categories' => $categories,
        'issue' => null,
        'form' => newsletter_issue_form_defaults(),
        'errors' => [],
        'mode' => 'create',
        'action' => url('admin/newsletter/new'),
        'availableArticles' => [],
        'providerStatus' => email_provider_status(),
        'sends' => [],
        'checklist' => [],
    ]);
    exit;
}

if (preg_match('#^admin/newsletter/(\d+)/edit$#', $route, $matches)) {
    require_admin();
    $issueId = (int) $matches[1];
    $issue = newsletter_issue_by_id($issueId);
    if (!$issue) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    $errors = [];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $result = save_newsletter_issue($_POST, $issueId);
        if ($result['ok']) {
            header('Location: ' . url('admin/newsletter/' . $issueId . '/edit') . '?flash=' . rawurlencode('已保存。'));
            exit;
        }
        $errors = $result['errors'] ?? [];
    }
    $form = [
        'subject' => (string) $issue['subject'],
        'intro' => (string) ($issue['intro'] ?? ''),
        'outro' => (string) ($issue['outro'] ?? ''),
        'scheduled_at' => !empty($issue['scheduled_at']) ? date('Y-m-d\TH:i', strtotime((string) $issue['scheduled_at'])) : '',
    ];
    render_page('admin/newsletter-issue-form', [
        'site' => $site,
        'categories' => $categories,
        'issue' => $issue,
        'form' => $form,
        'errors' => $errors,
        'mode' => 'edit',
        'action' => url('admin/newsletter/' . $issueId . '/edit'),
        'availableArticles' => publishable_articles_for_issue($issueId),
        'providerStatus' => email_provider_status(),
        'sends' => newsletter_issue_sends($issueId),
        'checklist' => newsletter_presend_checklist($issue),
        'checklistReady' => newsletter_checklist_ready(newsletter_presend_checklist($issue)),
        'deliverySummary' => newsletter_delivery_summary($issueId),
        'flash' => (string) ($_GET['flash'] ?? ''),
    ]);
    exit;
}

if (preg_match('#^admin/newsletter/(\d+)/articles/add$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $issueId = (int) $matches[1];
    add_article_to_issue($issueId, (int) ($_POST['article_id'] ?? 0), (string) ($_POST['blurb'] ?? ''));
    header('Location: ' . url('admin/newsletter/' . $issueId . '/edit'));
    exit;
}

if (preg_match('#^admin/newsletter/(\d+)/articles/(\d+)/remove$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $issueId = (int) $matches[1];
    remove_article_from_issue($issueId, (int) $matches[2]);
    header('Location: ' . url('admin/newsletter/' . $issueId . '/edit'));
    exit;
}

if (preg_match('#^admin/newsletter/(\d+)/preview$#', $route, $matches)) {
    require_admin();
    $issue = newsletter_issue_by_id((int) $matches[1]);
    if (!$issue) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow', false);
    echo render_newsletter_issue_html($issue);
    exit;
}

if (preg_match('#^admin/newsletter/(\d+)/ai-intro$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $issueId = (int) $matches[1];
    $result = generate_newsletter_intro($issueId);
    $flash = $result['ok'] ? '已生成开场白。' : ($result['message'] ?? 'AI 生成失败。');
    header('Location: ' . url('admin/newsletter/' . $issueId . '/edit') . '?flash=' . rawurlencode($flash));
    exit;
}

if (preg_match('#^admin/newsletter/(\d+)/ai-blurbs$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $issueId = (int) $matches[1];
    $result = generate_newsletter_blurbs($issueId);
    $flash = $result['ok'] ? '已生成每篇文章的推荐语。' : ($result['message'] ?? 'AI 生成失败。');
    header('Location: ' . url('admin/newsletter/' . $issueId . '/edit') . '?flash=' . rawurlencode($flash));
    exit;
}

if (preg_match('#^admin/newsletter/(\d+)/ai-theme$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $issueId = (int) $matches[1];
    $theme = (string) ($_POST['theme'] ?? '');
    $result = generate_themed_block($issueId, $theme);
    if ($result['ok']) {
        // Append the generated content to the issue's intro field (or you could store per-theme).
        $pdo = db();
        if ($pdo instanceof PDO) {
            try {
                $issue = newsletter_issue_by_id($issueId);
                $append = "\n\n【" . ($result['label'] ?? '主题') . "】\n" . company_names((string) $result['content']);
                $newIntro = trim((string) ($issue['intro'] ?? '')) . $append;
                $pdo->prepare('UPDATE newsletter_issues SET intro = :intro WHERE id = :id')
                    ->execute(['intro' => $newIntro, 'id' => $issueId]);
            } catch (Throwable $exception) {
            }
        }
    }
    $flash = $result['ok'] ? ('已追加「' . ($result['label'] ?? '') . '」段落到开场白。') : ($result['message'] ?? 'AI 生成失败。');
    header('Location: ' . url('admin/newsletter/' . $issueId . '/edit') . '?flash=' . rawurlencode($flash));
    exit;
}

if (preg_match('#^admin/newsletter/(\d+)/test$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $issueId = (int) $matches[1];
    $result = send_newsletter_test($issueId, (string) ($_POST['test_email'] ?? ''));
    $flash = $result['ok']
        ? ('测试邮件已提交给邮件服务商。' . (!empty($result['message']) ? ' ' . $result['message'] : '') . ' 请在收件箱、垃圾邮件和 Brevo Logs 中确认 Delivered。')
        : ('测试发送失败：' . ($result['message'] ?? ''));
    header('Location: ' . url('admin/newsletter/' . $issueId . '/edit') . '?flash=' . rawurlencode($flash));
    exit;
}

if (preg_match('#^admin/newsletter/(\d+)/send$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    if (!can_publish_article()) {
        http_response_code(403);
        render_page('403', compact('site', 'categories'));
        exit;
    }
    $issueId = (int) $matches[1];
    $result = send_newsletter_broadcast($issueId);
    if ($result['ok']) {
        $flash = sprintf('广播完成：收件人 %d，成功 %d，失败 %d。', $result['recipients'], $result['sent'], $result['failed']);
    } else {
        $flash = '发送失败：' . ($result['message'] ?? '');
    }
    header('Location: ' . url('admin/newsletter/' . $issueId . '/edit') . '?flash=' . rawurlencode($flash));
    exit;
}

if (preg_match('#^admin/newsletter/(\d+)/status$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $issueId = (int) $matches[1];
    $next = (string) ($_POST['status'] ?? '');
    $result = transition_newsletter_status($issueId, $next);
    $flash = $result['ok'] ? '状态已更新为 ' . $next . '。' : ('切换失败：' . ($result['message'] ?? ''));
    header('Location: ' . url('admin/newsletter/' . $issueId . '/edit') . '?flash=' . rawurlencode($flash));
    exit;
}

if ($route === 'admin/oauth') {
    require_admin();
    render_page('admin/oauth', [
        'site' => $site,
        'categories' => $categories,
        'providers' => oauth_provider_status(),
        'qaChecks' => oauth_admin_qa_status(),
    ]);
    exit;
}

if (preg_match('#^admin/newsletter/(\d+)/delete$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    if (!can_delete_article()) {
        http_response_code(403);
        render_page('403', compact('site', 'categories'));
        exit;
    }
    delete_newsletter_issue((int) $matches[1]);
    header('Location: ' . url('admin/newsletter') . '?flash=' . rawurlencode('已删除。'));
    exit;
}

if ($route === 'admin/news-sources') {
    require_admin();
    $flash = (string) ($_GET['flash'] ?? '');
    $errors = [];
    $form = ['id' => '', 'name' => '', 'feed_url' => '', 'category_slug' => '', 'credibility' => 'standard', 'is_active' => 1];
    $fetchSummary = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $action = (string) ($_POST['action'] ?? 'save');
        if ($action === 'delete') {
            delete_news_source((int) ($_POST['id'] ?? 0));
            $flash = '已删除新闻源。';
        } elseif ($action === 'toggle') {
            toggle_news_source((int) ($_POST['id'] ?? 0));
            $flash = '已更新启用状态。';
        } elseif ($action === 'seed') {
            $n = topup_default_news_sources();
            $flash = $n > 0 ? ('已添加 ' . $n . ' 个默认新闻源（含新增的 Seeking Alpha）。') : '默认新闻源均已存在，无需重复添加。';
        } elseif ($action === 'fetch') {
            @set_time_limit(180); // fetching many feeds synchronously can exceed the default 30s
            $cat = (string) ($_POST['category_slug'] ?? '');
            $fetchSummary = ingest_all_news_sources($cat !== '' ? $cat : null);
            $flash = '抓取完成：' . $fetchSummary['ok'] . ' 成功 / ' . $fetchSummary['failed'] . ' 失败 · 新增 ' . $fetchSummary['new_items'] . ' 条。';
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            $result = save_news_source($_POST, $id > 0 ? $id : null);
            if ($result['ok']) {
                $flash = '已保存新闻源。';
            } else {
                $errors = $result['errors'] ?? [];
                $form = array_replace($form, $_POST);
            }
        }
    }
    render_page('admin/news-sources', [
        'site' => $site,
        'categories' => $categories,
        'adminCategories' => admin_categories(),
        'sources' => news_sources(['category_slug' => (string) ($_GET['category_slug'] ?? '')]),
        'summary' => news_ingest_summary(),
        'flash' => $flash,
        'errors' => $errors,
        'form' => $form,
        'fetchSummary' => $fetchSummary,
        'credibilityOptions' => news_credibility_options(),
        'cliPath' => __DIR__ . '/cli/fetch-news.php',
    ]);
    exit;
}

if ($route === 'admin/news-items') {
    require_admin();
    $filters = [
        'category_slug' => (string) ($_GET['category_slug'] ?? ''),
        'status' => (string) ($_GET['status'] ?? ''),
        'q' => (string) ($_GET['q'] ?? ''),
        'limit' => 120,
    ];
    render_page('admin/news-items', [
        'site' => $site,
        'categories' => $categories,
        'adminCategories' => admin_categories(),
        'items' => news_items($filters),
        'summary' => news_ingest_summary(),
        'filters' => $filters,
    ]);
    exit;
}

if ($route === 'admin/story-clusters/step') {
    require_admin();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    @set_time_limit(120);
    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in)) {
        $in = $_POST;
    }
    $op = (string) ($in['op'] ?? '');
    $slug = (string) ($in['slug'] ?? '');
    $key = (string) ($in['key'] ?? '');
    $resp = ['ok' => false, 'error' => 'unknown op'];
    try {
        db_live();
        if ($op === 'cluster_plan') {
            $items = [];
            if ($slug !== '') {
                $name = $slug;
                foreach (get_categories() as $c) {
                    if ((string) $c['slug'] === $slug) {
                        $name = (string) ($c['name'] ?? $slug);
                        break;
                    }
                }
                $items[] = ['key' => $slug, 'label' => $name];
            } else {
                foreach (get_categories() as $c) {
                    $items[] = ['key' => (string) $c['slug'], 'label' => (string) ($c['name'] ?? $c['slug'])];
                }
            }
            $resp = ['ok' => true, 'items' => $items];
        } elseif ($op === 'cluster') {
            $r = cluster_news_for_category($key);
            $resp = ['ok' => !empty($r['ok']), 'count' => (int) ($r['clusters'] ?? 0), 'detail' => (string) ($r['message'] ?? '')];
        } elseif ($op === 'synth_plan') {
            $filters = ['status' => 'selected'];
            if ($slug !== '') {
                $filters['category_slug'] = $slug;
            }
            $items = [];
            foreach (story_clusters($filters) as $c) {
                if (!empty($c['draft_id'])) {
                    continue; // already synthesized
                }
                $items[] = ['key' => (string) (int) $c['id'], 'label' => mb_substr((string) ($c['headline'] ?? ('cluster #' . (int) $c['id'])), 0, 40, 'UTF-8')];
                if (count($items) >= 8) {
                    break;
                }
            }
            $resp = ['ok' => true, 'items' => $items];
        } elseif ($op === 'synthesize') {
            $r = synthesize_cluster_to_draft((int) $key);
            $isNew = !empty($r['ok']) && (string) ($r['code'] ?? '') !== 'exists';
            $resp = ['ok' => !empty($r['ok']), 'created' => $isNew, 'detail' => (string) ($r['message'] ?? '')];
        }
    } catch (Throwable $exception) {
        $resp = ['ok' => false, 'error' => $exception->getMessage()];
    }
    echo json_encode($resp, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($route === 'admin/story-clusters') {
    require_admin();
    $flash = (string) ($_GET['flash'] ?? '');
    $clusterSummary = null;
    $synthSummary = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'cluster') {
            @set_time_limit(400); // all-category run paces + retries AI calls
            $cat = (string) ($_POST['category_slug'] ?? '');
            if ($cat !== '') {
                $r = cluster_news_for_category($cat);
                $flash = ($r['ok'] ? '✅ ' : '⚠️ ') . $r['message'];
            } else {
                $clusterSummary = cluster_all_categories();
                $skippedNote = !empty($clusterSummary['skipped']) ? ' · ' . $clusterSummary['skipped'] . ' 跳过(无素材)' : '';
                $flash = 'AI 聚类完成：' . $clusterSummary['ok'] . ' 栏目成功 / ' . $clusterSummary['failed'] . ' 失败' . $skippedNote . ' · 共 ' . $clusterSummary['clusters'] . ' 个 cluster。';
            }
        } elseif ($action === 'clear') {
            $cat = (string) ($_POST['category_slug'] ?? '');
            $n = clear_clusters($cat !== '' ? $cat : null);
            $flash = '已清空 ' . $n . ' 个 cluster' . ($cat !== '' ? '（' . $cat . '）' : '（全部）') . '，相关素材已恢复为待处理，可重新聚类。';
        } elseif ($action === 'synthesize') {
            @set_time_limit(180);
            $r = synthesize_cluster_to_draft((int) ($_POST['id'] ?? 0));
            $flash = ($r['ok'] ? '✅ ' : '⚠️ ') . $r['message'];
        } elseif ($action === 'synthesize_all') {
            @set_time_limit(720);
            $cat = (string) ($_POST['category_slug'] ?? '');
            $synthSummary = synthesize_selected_clusters($cat !== '' ? $cat : null, 8);
            $flash = '批量生成完成：' . $synthSummary['ok'] . ' 成功 / ' . $synthSummary['failed'] . ' 失败' . ($synthSummary['skipped'] > 0 ? ' · ' . $synthSummary['skipped'] . ' 已有草稿' : '') . '。';
        } elseif ($action === 'select') {
            set_cluster_status((int) ($_POST['id'] ?? 0), 'selected');
            $flash = '已选用该 cluster。';
        } elseif ($action === 'skip') {
            set_cluster_status((int) ($_POST['id'] ?? 0), 'skipped');
            $flash = '已跳过该 cluster。';
        } elseif ($action === 'delete') {
            delete_cluster((int) ($_POST['id'] ?? 0));
            $flash = '已删除该 cluster。';
        }
    }
    $filters = [
        'category_slug' => (string) ($_GET['category_slug'] ?? ''),
        'status' => (string) ($_GET['status'] ?? ''),
    ];
    $clusters = story_clusters($filters);
    // Hydrate member items for display.
    foreach ($clusters as &$cl) {
        $cl['members'] = cluster_member_items($cl['item_ids']);
    }
    unset($cl);
    render_page('admin/story-clusters', [
        'site' => $site,
        'categories' => $categories,
        'adminCategories' => admin_categories(),
        'clusters' => $clusters,
        'summary' => clustering_summary(),
        'newsSummary' => news_ingest_summary(),
        'synthSummary' => synthesis_summary(),
        'synthRun' => $synthSummary ?? null,
        'statusLabels' => cluster_status_labels(),
        'filters' => $filters,
        'flash' => $flash,
        'clusterSummary' => $clusterSummary,
        'aiReady' => ai_provider_status(),
    ]);
    exit;
}

if ($route === 'admin/autopilot/toggle' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    header('Content-Type: application/json; charset=utf-8');
    $now = autopilot_enabled() ? '0' : '1';
    set_pipeline_setting('autopilot_enabled', $now);
    $on = $now === '1';
    echo json_encode([
        'ok' => true,
        'enabled' => $on,
        'title' => $on ? '自动驾驶：开启' : '自动驾驶：关闭',
        'desc' => $on
            ? 'Cron 会按计划自动运行整条流水线。随时可一键关闭。'
            : '所有自动动作已暂停。Cron 运行时会跳过。开启后才会自动发文与组装早报。',
        'hint' => $on
            ? '🟢 自动驾驶已开启 —— Cron 将按计划自动运行整条流水线。'
            : '🔴 自动驾驶已关闭 —— Cron 运行时会跳过，所有动作回到手动。',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($route === 'admin/channels') {
    require_admin();
    $flash = (string) ($_GET['flash'] ?? '');
    $testResult = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'save_settings') {
            save_telegram_settings($_POST);
            $flash = '已保存 Telegram 设置。';
        } elseif ($action === 'test') {
            $testResult = send_channel_test();
            $flash = !empty($testResult['ok'])
                ? '✅ 测试消息已发送，请在 Telegram 频道查看。'
                : ('⚠️ Telegram 测试失败：' . (string) ($testResult['error'] ?? ''));
        } elseif ($action === 'save_x') {
            save_x_settings($_POST);
            $flash = '已保存 X 设置。';
        } elseif ($action === 'test_x') {
            $testResult = x_send_test();
            $flash = !empty($testResult['ok'])
                ? '✅ 测试推文已发布（请在 X 时间线查看）。'
                : ('⚠️ X 测试失败：' . (string) ($testResult['error'] ?? ''));
        } elseif ($action === 'save_wechat') {
            save_wechat_settings($_POST);
            $flash = '已保存微信公众号设置。';
        } elseif ($action === 'test_wechat') {
            $testResult = wechat_send_test();
            $flash = !empty($testResult['ok'])
                ? ('✅ ' . (string) ($testResult['message'] ?? '微信凭证有效。'))
                : ('⚠️ 微信测试失败：' . (string) ($testResult['error'] ?? ''));
        }
    }
    render_page('admin/channels', [
        'site' => $site,
        'categories' => $categories,
        'channels' => social_dispatch_channels(),
        'telegram' => telegram_config(),
        'x' => x_config(),
        'xUsage' => function_exists('x_month_usage') ? x_month_usage() : 0,
        'wechat' => function_exists('wechat_config') ? wechat_config() : [],
        'summary' => social_publish_summary(),
        'dispatches' => social_dispatches(40),
        'testResult' => $testResult,
        'flash' => $flash,
    ]);
    exit;
}

if ($route === 'admin/autopilot/step') {
    require_admin();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    @set_time_limit(120);
    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in)) {
        $in = $_POST;
    }
    $op = (string) ($in['op'] ?? '');
    $cfg = pipeline_config();
    $resp = ['ok' => false, 'error' => 'unknown op'];
    try {
        db_live(); // ensure a live connection for this short step
        if ($op === 'plan') {
            $cats = [];
            foreach (get_categories() as $c) {
                $slug = (string) $c['slug'];
                if (function_exists('category_paused') && category_paused($slug)) {
                    continue; // per-category pause: don't cluster paused sections
                }
                $cats[] = ['slug' => $slug, 'name' => (string) ($c['name'] ?? $c['slug'])];
            }
            $resp = [
                'ok' => true,
                'categories' => $cats,
                'synth_limit' => (int) $cfg['synthesize_limit'],
            ];
        } elseif ($op === 'ingest') {
            $r = ingest_all_news_sources();
            $n = (int) ($r['new_items'] ?? 0);
            $resp = ['ok' => true, 'count' => $n, 'detail' => '新增素材 ' . $n . ' 条（扫描 ' . (int) ($r['sources'] ?? 0) . ' 个源）'];
        } elseif ($op === 'cluster') {
            $r = cluster_news_for_category((string) ($in['slug'] ?? ''));
            $resp = ['ok' => true, 'count' => (int) ($r['clusters'] ?? 0), 'detail' => (string) ($r['message'] ?? '')];
        } elseif ($op === 'synth_targets') {
            $limit = max(1, (int) $cfg['synthesize_limit']);
            $ids = [];
            foreach (story_clusters(['status' => 'selected']) as $c) {
                if (count($ids) >= $limit) {
                    break;
                }
                if (empty($c['draft_id'])) { // not yet synthesized
                    $ids[] = (int) $c['id'];
                }
            }
            $resp = ['ok' => true, 'ids' => $ids];
        } elseif ($op === 'synthesize') {
            $r = synthesize_cluster_to_draft((int) ($in['id'] ?? 0));
            $isNew = !empty($r['ok']) && ($r['code'] ?? '') !== 'exists';
            $resp = ['ok' => !empty($r['ok']), 'created' => $isNew, 'detail' => (string) ($r['message'] ?? '')];
        } elseif ($op === 'assess') {
            $r = assess_pending_drafts((int) $cfg['assess_limit']);
            $resp = ['ok' => true, 'auto' => (int) ($r['auto'] ?? 0), 'review' => (int) ($r['review'] ?? 0),
                'detail' => '推荐 ' . (int) ($r['auto'] ?? 0) . ' · 需细看 ' . (int) ($r['review'] ?? 0)];
        } elseif ($op === 'publish') {
            $r = run_auto_publish_and_assemble((int) $cfg['publish_limit']);
            $resp = ['ok' => true, 'articles' => (int) ($r['publish']['ok'] ?? 0), 'issues' => (int) ($r['assemble']['issues'] ?? 0),
                'detail' => '发布 ' . (int) ($r['publish']['ok'] ?? 0) . ' 篇 · 早报 ' . (int) ($r['assemble']['issues'] ?? 0) . ' 份'];
        } elseif ($op === 'finish') {
            $stages = (array) ($in['stages'] ?? []);
            $elapsed = max(0, (int) ($in['elapsed'] ?? 0));
            $summary = sprintf(
                '抓取 %d · 聚类 %d · 草稿 %d · 推荐 %d/需细看 %d · 发布 %d · 早报 %d',
                (int) ($stages['ingest']['new_items'] ?? 0),
                (int) ($stages['cluster']['clusters'] ?? 0),
                (int) ($stages['synthesize']['drafts'] ?? 0),
                (int) ($stages['assess']['auto'] ?? 0),
                (int) ($stages['assess']['review'] ?? 0),
                (int) ($stages['publish']['articles'] ?? 0),
                (int) ($stages['assemble']['issues'] ?? 0)
            );
            db(true);
            log_pipeline_run('manual', 'ok', $stages, $summary, $elapsed);
            set_pipeline_setting('last_run_at', date('Y-m-d H:i:s'));
            set_pipeline_setting('last_run_status', 'ok');
            $resp = ['ok' => true, 'summary' => $summary];
        }
    } catch (Throwable $exception) {
        $resp = ['ok' => false, 'error' => $exception->getMessage()];
    }
    echo json_encode($resp, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// The AI bar on the dashboard, asked for again every minute.
if ($route === 'admin/ai-engine') {
    require_admin();
    header('Cache-Control: no-store');
    $aiProvider = ai_provider_status();
    $aiUsage = ai_usage_summary();
    $engineNote = '今日 AI：' . $aiUsage['used_today'] . '/' . $aiUsage['daily_limit'];
    $engineFull = true;
    require APP_BASE_PATH . '/views/admin/partials/ai-engine.php';
    exit;
}

// Two AI models on the same real work, side by side. Saves nothing outside its own table.
if ($route === 'admin/ai-compare') {
    require_admin();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        @set_time_limit(120);
        $_SESSION['ai_compare_note'] = ai_compare_plan()['message'];
        header('Location: ' . url('admin/ai-compare'), true, 303);
        exit;
    }
    $test = ai_compare_latest();
    if ($test && ($test['waiting'] || $test['running'])) {
        header('Refresh: 60');
    }
    $flash = (string) ($_SESSION['ai_compare_note'] ?? '');
    unset($_SESSION['ai_compare_note']);
    render_page('admin/ai-compare', ['site' => $site, 'categories' => $categories, 'adminCategories' => admin_categories(),
        'test' => $test, 'flash' => $flash, 'aiReady' => ai_provider_status()]);
    exit;
}

if ($route === 'admin/review-queue/step') {
    require_admin();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    @set_time_limit(120);
    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in)) {
        $in = $_POST;
    }
    $op = (string) ($in['op'] ?? '');
    $resp = ['ok' => false, 'error' => 'unknown op'];
    try {
        db_live();
        if ($op === 'plan') {
            $ids = assess_queue_ids((string) ($in['mode'] ?? 'new'));
            $resp = ['ok' => true, 'ids' => $ids];
        } elseif ($op === 'assess') {
            $r = assess_draft((int) ($in['id'] ?? 0));
            $resp = [
                'ok' => !empty($r['ok']),
                'recommendation' => (string) ($r['recommendation'] ?? ''),
                'confidence' => (int) ($r['confidence'] ?? 0),
                'detail' => (string) ($r['message'] ?? ($r['error'] ?? '')),
            ];
        }
    } catch (Throwable $exception) {
        $resp = ['ok' => false, 'error' => $exception->getMessage()];
    }
    echo json_encode($resp, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($route === 'admin/autopilot') {
    require_admin();
    $flash = (string) ($_GET['flash'] ?? '');
    $runResult = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'toggle') {
            $now = autopilot_enabled() ? '0' : '1';
            set_pipeline_setting('autopilot_enabled', $now);
            $flash = $now === '1' ? '🟢 自动驾驶已开启 —— Cron 将按计划自动运行整条流水线。' : '🔴 自动驾驶已关闭 —— Cron 运行时会跳过，所有动作回到手动。';
        } elseif ($action === 'save_settings') {
            // Two forms on the page save here: change only the fields that were sent.
            foreach (['synthesize_limit' => [1, 24], 'assess_limit' => [1, 24], 'publish_limit' => [1, 50], 'stage_pause' => [0, 60]] as $key => [$min, $max]) {
                if (isset($_POST[$key])) {
                    set_pipeline_setting($key, (string) max($min, min($max, (int) $_POST[$key])));
                }
            }
            // Freshness TTLs (auto-cleanup of stale backlog).
            if (isset($_POST['news_ttl_days'])) {
                set_pipeline_setting('news_ttl_days', (string) max(2, min(60, (int) $_POST['news_ttl_days'])));
            }
            if (isset($_POST['cluster_ttl_days'])) {
                set_pipeline_setting('cluster_ttl_days', (string) max(1, min(30, (int) $_POST['cluster_ttl_days'])));
            }
            if (isset($_POST['draft_ttl_days'])) {
                set_pipeline_setting('draft_ttl_days', (string) max(1, min(60, (int) $_POST['draft_ttl_days'])));
            }
            if (isset($_POST['guide_ttl_days'])) {
                set_pipeline_setting('guide_ttl_days', (string) max(1, min(60, (int) $_POST['guide_ttl_days'])));
            }
            $flash = '已保存流水线设置。';
        } elseif ($action === 'cleanup') {
            @set_time_limit(120);
            $cl = function_exists('pipeline_cleanup') ? pipeline_cleanup() : ['news' => 0, 'clusters' => 0, 'drafts' => 0];
            $flash = '🧹 清理完成：过期素材 ' . (int) $cl['news'] . ' 条 · 过期选题 ' . (int) $cl['clusters'] . ' 个已删除 · 过期草稿 ' . (int) $cl['drafts'] . ' 篇已移到「已退回」。';
        } elseif ($action === 'save_pauses') {
            // Per-category pause: POST sends the slugs that should KEEP running;
            // anything not checked is paused.
            $active = (array) ($_POST['active_categories'] ?? []);
            $paused = [];
            foreach (get_categories() as $c) {
                $slug = (string) $c['slug'];
                if (!in_array($slug, $active, true)) {
                    $paused[] = $slug;
                }
            }
            set_paused_categories($paused);
            $flash = $paused ? ('已暂停 ' . count($paused) . ' 个栏目，其余正常运行。') : '所有栏目均已启用。';
        } elseif ($action === 'run_now') {
            @set_time_limit(0);
            // Manual run forces past the kill-switch, with conservative caps to fit the web window.
            $runResult = run_daily_pipeline('manual', ['force' => true, 'synthesize_limit' => 3, 'assess_limit' => 4, 'publish_limit' => 12]);
            $flash = '手动运行完成：' . ($runResult['message'] ?? '');
        } elseif ($action === 'rebuild_runs') {
            // Remedy: drop + recreate the (empty/broken) run-log table from scratch.
            $pdo = db();
            if ($pdo instanceof PDO) {
                try {
                    $pdo->exec('DROP TABLE IF EXISTS pipeline_runs');
                    $pdo->exec("CREATE TABLE pipeline_runs (
                        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        trigger_type VARCHAR(20) NOT NULL DEFAULT 'cron',
                        status VARCHAR(20) NOT NULL DEFAULT 'ok',
                        stages LONGTEXT NULL,
                        summary VARCHAR(600) NULL,
                        duration_sec INT UNSIGNED NOT NULL DEFAULT 0,
                        started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        finished_at DATETIME NULL,
                        INDEX idx_runs_time (started_at)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                    set_pipeline_setting('last_schema_error', '');
                    set_pipeline_setting('last_log_error', '');
                    $flash = '✅ 已重建运行记录表。请再点「立即运行一次」测试是否能写入。';
                } catch (Throwable $exception) {
                    $flash = '重建失败：' . $exception->getMessage();
                }
            }
        }
        // Load the page again: it then shows the new values, and a refresh repeats nothing.
        if ($runResult === null) {
            header('Location: ' . url('admin/autopilot') . '?flash=' . rawurlencode($flash));
            exit;
        }
    }
    // Day 10·6 — unified revenue + automation overview (one screen).
    $ovAnalytics = function_exists('analytics_summary') ? analytics_summary() : [];
    $ovPipe = function_exists('pipeline_analytics_summary') ? pipeline_analytics_summary(14) : [];
    $ovLive = pipeline_live_stats();
    $ovMon = function_exists('monetize_config') ? monetize_config() : [];
    $ovRpm = (float) ($ovMon['target_rpm'] ?? 0);
    $ovViewsToday = (int) ($ovAnalytics['views']['today'] ?? 0);
    $ovViewsTotal = (int) ($ovAnalytics['views']['total'] ?? 0);
    $overview = [
        'success_rate' => (int) ($ovPipe['success_rate'] ?? 0),
        'runs' => (int) ($ovPipe['run_count'] ?? 0),
        'published_today' => (int) ($ovLive['published_today'] ?? 0),
        'issues_today' => (int) ($ovLive['issues_today'] ?? 0),
        'subscribers' => (int) ($ovAnalytics['subscribes']['total'] ?? 0),
        'views_today' => $ovViewsToday,
        'views_total' => $ovViewsTotal,
        'rpm' => $ovRpm,
        'est_rev_today' => $ovRpm > 0 ? round($ovViewsToday / 1000 * $ovRpm, 2) : 0.0,
        'est_rev_total' => $ovRpm > 0 ? round($ovViewsTotal / 1000 * $ovRpm, 2) : 0.0,
        'adsense' => function_exists('adsense_enabled') && adsense_enabled(),
        'open_alerts' => function_exists('pipeline_alert_summary') ? (int) (pipeline_alert_summary()['open'] ?? 0) : 0,
    ];
    render_page('admin/autopilot', [
        'site' => $site,
        'categories' => $categories,
        'config' => pipeline_config(),
        'live' => $ovLive,
        'overview' => $overview,
        'allCategories' => function_exists('get_categories') ? get_categories() : [],
        'pausedCategories' => function_exists('paused_categories') ? paused_categories() : [],
        'runs' => pipeline_runs(15),
        'runResult' => $runResult,
        'flash' => $flash,
        'aiReady' => ai_provider_status(),
        'diag' => pipeline_logging_diag(),
        'cliPath' => __DIR__ . '/cli/run-daily.php',
    ]);
    exit;
}

if ($route === 'admin/auto-publish') {
    require_admin();
    $flash = (string) ($_GET['flash'] ?? '');
    $runResult = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'run') {
            @set_time_limit(300);
            $runResult = run_auto_publish_and_assemble(12);
            $flash = '完成：发布 ' . $runResult['publish']['ok'] . ' 篇文章 · 组装 ' . $runResult['assemble']['issues'] . ' 份早报。';
        } elseif ($action === 'publish_only') {
            @set_time_limit(180);
            $runResult = ['publish' => publish_approved_drafts(12), 'assemble' => null];
            $flash = '已发布 ' . $runResult['publish']['ok'] . ' 篇已批准文章。';
        } elseif ($action === 'assemble_only') {
            @set_time_limit(120);
            $runResult = ['publish' => null, 'assemble' => assemble_daily_newsletters()];
            $flash = '已组装 ' . $runResult['assemble']['issues'] . ' 份今日早报。';
        }
    }
    render_page('admin/auto-publish', [
        'site' => $site,
        'categories' => $categories,
        'adminCategories' => admin_categories(),
        'summary' => auto_publish_summary(),
        'runResult' => $runResult,
        'flash' => $flash,
    ]);
    exit;
}

// The review desk: what is waiting for a person, best first.
if ($route === 'admin/review-queue') {
    require_admin();
    $flash = (string) ($_GET['flash'] ?? '');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'reject') {
            $flash = (string) record_human_decision((int) ($_POST['id'] ?? 0), 'rejected')['message'];
            $undo = (int) ($_POST['id'] ?? 0);
        } elseif ($action === 'restore') {
            $id = (int) ($_POST['id'] ?? 0);
            $result = restore_rejected_draft($id);
            header('Location: ' . url($result['ok'] ? 'admin/review/' . $id : 'admin/review-queue') . '?flash=' . rawurlencode($result['message']));
            exit;
        } elseif (in_array($action, ['auto-mode', 'auto-try', 'seen'], true) && (!user_has_role(['admin']) || is_cross_site_post())) {
            http_response_code(403);
            exit;
        } elseif ($action === 'auto-mode') {
            $mode = is_string($_POST['mode'] ?? null) ? $_POST['mode'] : '';
            $ok = set_auto_publish_mode($mode);
            $flash = $ok ? '自动发布：' . AUTO_MODES[$mode] . '。' : '没有保存，请再试一次。';
            if (($_POST['ajax'] ?? '') === '1') {
                $auto = auto_publish_panel();
                ob_start();
                require APP_BASE_PATH . '/views/admin/partials/auto-publish.php';
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => $ok, 'mode' => $auto['mode'], 'html' => ob_get_clean(), 'message' => $flash], JSON_UNESCAPED_UNICODE);
                exit;
            }
        } elseif ($action === 'auto-try') {
            header('Content-Type: application/json; charset=utf-8');
            session_write_close();
            @set_time_limit(120);
            echo json_encode(auto_publish_rehearsal((int) ($_POST['id'] ?? 0), ($_POST['quick'] ?? '') === '1'), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        } elseif ($action === 'seen') {
            $flash = mark_article_reviewed((int) ($_POST['id'] ?? 0)) ? '已加上「人工审核」标记，谷歌也可以收录了。' : '没有保存，请再试一次。';
        } elseif ($action === 'settings') {
            $flash = save_review_settings($_POST);
        } elseif ($action === 'test-mail' && user_has_role(['admin']) && !is_cross_site_post()) {
            @set_time_limit(120);
            $flash = send_review_news(true);
        }
        header('Location: ' . url('admin/review-queue') . '?flash=' . rawurlencode($flash) . (empty($undo) ? '' : '&undo=' . $undo));
        exit;
    }
    move_review_mail_to_admin();
    $desk = review_desk();
    [$picks, $others] = review_desk_split($desk);
    render_page('admin/review-queue', [
        'opinions' => review_opinion_counts(),
        'auto' => auto_publish_panel(),
        'checks' => auto_publish_checks(array_column($desk, 'draft_id')),
        'plan' => review_plan(),
        'site' => $site,
        'categories' => $categories,
        'adminCategories' => admin_categories(),
        'picks' => $picks,
        'others' => $others,
        'returned' => returned_drafts([], 1, 5),
        'undo' => (int) ($_GET['undo'] ?? 0),
        'approvedToday' => reviewed_today_count(),
        'summary' => auto_review_summary(),
        'reviewMail' => review_mail_settings(),
        'editorName' => editor_name(),
        'flash' => $flash,
        'aiReady' => ai_provider_status(),
    ]);
    exit;
}

// 代审: the people who review while the admin has no time, their invitations, and periods away.
if ($route === 'admin/reviewers' || $route === 'admin/reviewers/invite' || $route === 'admin/reviewers/letter') {
    require_admin();
    header('Cache-Control: private, no-store');
    $posted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    if (!user_has_role(['admin']) || ($posted && is_cross_site_post())) {
        http_response_code(403);
        render_page('403', compact('site', 'categories'));
        exit;
    }
    move_review_mail_to_admin();
    $field = static fn (string $key): string => is_string($_REQUEST[$key] ?? null) ? trim($_REQUEST[$key]) : '';
    $picked = static fn (string $key): array => array_values(array_filter((array) ($_REQUEST[$key] ?? []), 'is_string'));
    $letter = ['subject' => mb_substr((string) preg_replace('/\s+/u', ' ', $field('subject')), 0, 180, 'UTF-8'), 'zh' => review_letter_text($field('zh'), 2000), 'en' => review_letter_text($field('en'), 3000)];
    $error = '';

    if ($route === 'admin/reviewers/letter') {
        header('Content-Type: application/json; charset=utf-8');
        session_write_close();
        @set_time_limit(120);
        $items = array_intersect_key(review_items(), array_flip($picked('items')));
        echo json_encode($posted && $items ? ['ok' => true] + write_review_letter($items, false, $field('note')) : ['ok' => false], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($route === 'admin/reviewers/invite') {
        $items = review_items();
        $people = review_people(true);
        if ($posted) {
            @set_time_limit(180);
            $chosenItems = array_intersect_key($items, array_flip($picked('items')));
            $chosenPeople = array_slice(array_intersect_key($people, array_flip($picked('people'))), 0, 20, true);
            if (!$chosenPeople) {
                $error = '请至少选一个人。';
            } elseif (!$chosenItems) {
                $error = '请至少选一篇稿件。';
            } elseif ($field('op') === 'write') {
                $letter = write_review_letter($chosenItems, false, $field('note'));
            } elseif (($error = review_letter_problem($letter)) === '') {
                $sent = $failed = [];
                foreach ($chosenPeople as $person) {
                    if (send_review_invite($person, array_keys($chosenItems), $chosenItems, $letter, $field('can_publish') === '1')) {
                        $sent[] = $person['name'];
                    } else {
                        $failed[] = $person['name'];
                    }
                }
                $flash = ($sent ? '已发给 ' . implode('、', $sent) . '，密码 ' . GUEST_HOURS . ' 小时内有效。' : '') . ($failed ? '没有发给 ' . implode('、', $failed) . '，请在下面的记录里重新发送。' : '');
                header('Location: ' . url('admin/reviewers') . '?flash=' . rawurlencode($flash) . ($failed ? '&bad=1' : '') . '#invites', true, 303);
                exit;
            }
        }
        $defaults = array_slice(array_keys($items), 0, 5);
        render_page('admin/reviewer-invite', [
            'site' => $site, 'categories' => $categories, 'error' => $error, 'people' => $people, 'items' => $items, 'letter' => $letter, 'note' => $field('note'),
            'chosenPeople' => $picked('people') ?: (count($people) === 1 ? array_map('strval', array_keys($people)) : []), 'chosenItems' => $picked('items') ?: ($posted ? [] : $defaults), 'canPublish' => $field('can_publish') === '1',
        ]);
        exit;
    }

    if ($posted) {
        $id = (int) $field('id');
        $flash = '';
        switch ($field('op')) {
            case 'add':
                $error = save_review_person($field('name'), $field('email'));
                $flash = '已加入「' . $field('name') . '」。';
                break;
            case 'edit':
                $error = save_review_person($field('name'), $field('email'), $id);
                $flash = '已保存。';
                break;
            case 'pause':
            case 'resume':
                reviewers_run('UPDATE review_people SET paused = ? WHERE id = ?', [(int) ($field('op') === 'pause'), $id]);
                $flash = $field('op') === 'pause' ? '已暂停。暂停期间不会收到邀请，已有的链接也打不开。' : '已恢复，可以再邀请了。';
                break;
            case 'remove':
                remove_review_person($id);
                $flash = '已移除，这个人的链接马上失效。以前的意见会保留。';
                break;
            case 'revoke':
                reviewers_run('UPDATE review_invites SET revoked_at = ? WHERE id = ? AND revoked_at = 0', [time(), $id]);
                $flash = '已收回，链接和密码马上失效。';
                break;
            case 'resend':
                $error = resend_review_invite($id);
                $flash = '已重新发送，附上了新密码。旧链接失效了。';
                break;
            case 'plan':
                $days = (int) $field('days');
                $from = $field('from');
                $until = $days > 0 && ($start = strtotime($from . ' 12:00:00 UTC')) ? gmdate('Y-m-d', $start + ($days - 1) * 86400) : $field('to');
                $error = save_review_plan($picked('people'), $from, $until, $field('can_publish') === '1', $field('note'));
                $flash = '已安排好。开始后一小时内会自动发出第一封邀请，以后有新稿时每人每天最多一封，用同一个链接和密码。';
                break;
            case 'plan-end':
                end_review_plan();
                $flash = '代审已结束，这次安排发出的链接都失效了。';
                break;
        }
        if ($error === '') {
            header('Location: ' . url('admin/reviewers') . '?flash=' . rawurlencode($flash), true, 303);
            exit;
        }
    }
    render_page('admin/reviewers', [
        'site' => $site, 'categories' => $categories, 'error' => $error, 'flash' => $field('flash'), 'flashBad' => $field('bad') === '1', 'op' => $posted ? $field('op') : '',
        'people' => review_people(), 'plan' => review_plan(), 'invites' => review_invites(), 'waiting' => count(review_items()),
        'form' => ['id' => (int) $field('id'), 'name' => $field('name'), 'email' => $field('email'), 'note' => $field('note'), 'from' => $field('from') ?: digest_now()->format('Y-m-d'), 'to' => $field('to'), 'days' => $field('days') ?: '7', 'people' => $picked('people'), 'can_publish' => $field('can_publish') === '1'],
    ]);
    exit;
}

// The guest reviewers' own pages: a link from the email plus a temporary password. No admin session involved.
if (preg_match('#^guest-review/([a-f0-9]{32})(?:/(draft|issue|post)-(\d+))?$#', $route, $matches)) {
    $invite = guest_invite($matches[1]);
    $base = 'guest-review/' . $matches[1];
    $posted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    $field = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    $go = static function (string $path): void {
        header('Cache-Control: private, no-store');
        header('Location: ' . url($path), true, 303);
        exit;
    };
    if (in_array($_GET['lang'] ?? '', ['zh', 'en'], true)) {
        setcookie('mt_guest_lang', $_GET['lang'], ['expires' => time() + 90 * 86400, 'path' => '/guest-review', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
        $go($route);
    }
    if ($posted && is_cross_site_post()) {
        http_response_code(403);
        exit;
    }
    if (!$invite || !guest_invite_open($invite)) {
        http_response_code($invite ? 410 : 404);
        render_guest('closed', ['invite' => $invite, 'base' => $base]);
        exit;
    }
    if ($posted && in_array($field('op'), ['decline', 'stop'], true)) {
        reviewers_run('UPDATE review_invites SET declined_at = ? WHERE id = ?', [time(), $invite['id']]);
        if ($field('op') === 'stop') {
            reviewers_run('UPDATE review_people SET paused = 1 WHERE id = ?', [$invite['person_id']]);
        }
        $go($base);
    }
    if (!guest_is_unlocked($invite)) {
        $problem = '';
        if ($posted && $field('op') === 'unlock' && ($problem = guest_unlock($invite, $field('password'))) === '') {
            $go($route);
        }
        if ($problem !== '') {
            http_response_code(422);
        }
        render_guest('unlock', ['invite' => $invite, 'base' => $base, 'action' => $route, 'problem' => $problem, 'count' => count(guest_items($invite))]);
        exit;
    }
    $items = guest_items($invite);
    $open = array_filter($items, static fn (array $i): bool => $i['waiting'] && !$i['mine']);
    if (empty($matches[2])) {
        render_guest('home', ['invite' => $invite, 'base' => $base, 'items' => $items, 'open' => $open]);
        exit;
    }
    $ref = $matches[2] . ':' . (int) $matches[3];
    if (!isset($items[$ref])) {
        $go($base);
    }
    $item = $items[$ref];
    $message = null;
    $input = null;
    if ($posted) {
        @set_time_limit(180);
        $op = $field('op');
        if ($op === 'save') {
            $result = guest_save_text($invite, $item, $_POST);
            if ($result['ok']) {
                $go($route . '?saved=1');
            }
            $input = $_POST; // keep what was typed
        } else {
            $verdict = $field('verdict');
            $note = $field('note');
            $decides = in_array($verdict, ['published', 'returned'], true);
            if (!isset(REVIEW_VERDICTS[$verdict])) {
                $result = ['ok' => false, 'message' => ['请先选一个结论。', 'Please pick one of the options first.']];
            } elseif ($verdict === 'fix' && $note === '') {
                $result = ['ok' => false, 'message' => ['请写一句哪里需要修改。', 'Please tell us what needs to change.']];
            } elseif ($verdict === 'published' && $field('checked') !== '1') {
                $result = ['ok' => false, 'message' => ['发布前请先勾选“我已读完全文”。', 'Before publishing, please tick “I’ve read the whole story”.']];
            } elseif ($decides) {
                $result = guest_decide($invite, $item, $verdict, $note);
            } else {
                save_review_opinion($invite, $item, $verdict, $note);
                $result = ['ok' => true];
            }
            if ($result['ok']) {
                unset($open[$ref]);
                $next = array_key_first($open);
                $go($next === null ? $base . '?finished=1' : $base . '/' . str_replace(':', '-', (string) $next) . '?done=' . $verdict);
            }
        }
        $message = $result['message'];
        http_response_code(422);
    }
    $draft = $item['kind'] === 'draft' ? ai_draft_by_id($item['id']) : null;
    $issue = $item['kind'] === 'issue' ? newsletter_issue_by_id($item['id']) : null;
    $post = $item['kind'] === 'post' ? (reviewers_query('SELECT * FROM social_posts WHERE id = ?', [$item['id']])[0] ?? null) : null;
    if (!$draft && !$issue && !$post) {
        $go($base);
    }
    render_guest('item', [
        'invite' => $invite, 'base' => $base, 'action' => $route, 'item' => $item, 'items' => $items, 'open' => $open, 'message' => $message, 'input' => $input,
        'draft' => $draft, 'issue' => $issue, 'post' => $post, 'review' => $draft ? auto_review_for_draft($item['id']) : null,
        'sources' => $draft ? describe_sources((array) $draft['source_links']) : [],
        'others' => array_values(array_filter(review_opinions($item['kind'], $item['id']), static fn (array $o): bool => (int) $o['person_id'] !== (int) $invite['person_id'])),
    ]);
    exit;
}

// Every draft that was sent back, by the editor or because its time ran out.
if ($route === 'admin/returned') {
    require_admin();
    $filters = [
        'q' => mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 80, 'UTF-8'),
        'channel' => is_string($_GET['channel'] ?? null) ? $_GET['channel'] : '',
        'by' => is_string($_GET['by'] ?? null) ? $_GET['by'] : '',
    ];
    render_page('admin/returned', [
        'site' => $site,
        'categories' => $categories,
        'adminCategories' => admin_categories(),
        'filters' => $filters,
        'returned' => returned_drafts($filters, (int) ($_GET['page'] ?? 1)),
    ]);
    exit;
}

// One draft: read it, fix it, then approve or reject.
if (preg_match('#^admin/review/(\d+)$#', $route, $matches)) {
    require_admin();
    $draftId = (int) $matches[1];
    $flash = (string) ($_GET['flash'] ?? '');
    $error = '';
    $nextDraft = static function () use ($draftId): string {
        foreach (array_merge(...review_desk_split(review_desk())) as $row) {
            if ($row['draft_id'] !== $draftId) {
                return 'admin/review/' . $row['draft_id'];
            }
        }
        return 'admin/review-queue';
    };
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        @set_time_limit(180);
        $op = (string) ($_POST['op'] ?? 'save');
        if ($op === 'reject') {
            $result = record_human_decision($draftId, 'rejected');
            if ($result['ok']) {
                header('Location: ' . url($nextDraft()) . '?flash=' . rawurlencode('已退回上一篇。') . '&undo=' . $draftId);
                exit;
            }
        } else {
            $result = save_reviewed_draft($draftId, $_POST);
            if ($result['ok'] && $op === 'publish') {
                if (empty($_POST['checked'])) {
                    $result = ['ok' => false, 'message' => '改动已保存。发布前请先勾选「我已读完全文，并对照来源核对过」。'];
                } else {
                    $result = approve_and_publish_draft($draftId);
                    if ($result['ok']) {
                        header('Location: ' . url($nextDraft()) . '?flash=' . rawurlencode('已发布「' . (string) ($result['title'] ?? '上一篇') . '」。') . '&done=' . (int) ($result['article_id'] ?? 0));
                        exit;
                    }
                }
            } elseif ($result['ok']) {
                header('Location: ' . url('admin/review/' . $draftId) . '?flash=' . rawurlencode($result['message']));
                exit;
            }
        }
        $error = (string) $result['message'];
    }
    $draft = ai_draft_by_id($draftId);
    if (!$draft) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    render_page('admin/review', [
        'site' => $site,
        'categories' => $categories,
        'draft' => $draft,
        'categoryName' => category_name_by_slug((string) $draft['section_slug']) ?: (string) $draft['section_slug'],
        'fields' => review_draft_fields(draft_is_guide((array) $draft['draft_payload'])),
        'problems' => draft_text_problems((array) $draft['draft_payload']),
        'companies' => company_suggestions((array) $draft['draft_payload']),
        'people' => person_gaps((array) $draft['draft_payload'], (string) (person_sources('ai_drafts', [(int) $draft['id']])[(int) $draft['id']] ?? '')),
        'review' => auto_review_for_draft($draftId),
        'severityLabels' => auto_review_severity_labels(),
        'sources' => describe_sources((array) $draft['source_links']),
        'opinions' => review_opinions('draft', $draftId),
        'autoCheck' => auto_publish_checks([$draftId])[$draftId] ?? null,
        'waiting' => count(review_desk()),
        'approvedToday' => reviewed_today_count(),
        'nextUrl' => url($nextDraft()),
        'undo' => (int) ($_GET['undo'] ?? 0),
        'flash' => $flash,
        'error' => $error,
    ]);
    exit;
}

// Fill in a missing 利好 / 利空 and its reason while the editor reads.
if (preg_match('#^admin/review/(\d+)/signal$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    session_write_close(); // the AI takes a few seconds; don't hold up the editor's other clicks
    @set_time_limit(120);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $draftId = (int) $matches[1];
    $draft = ai_draft_by_id($draftId);
    if ($draft && draft_needs_signal((array) $draft['draft_payload'])) {
        fill_draft_signals($draftId);
        $draft = ai_draft_by_id($draftId);
    }
    $payload = (array) ($draft['draft_payload'] ?? []);
    echo json_encode([
        'ok' => $draft && !draft_needs_signal($payload),
        'signal' => draft_signal($payload),
        'reason' => draft_field_text($payload, 'signal_reason'),
        'quota' => !ai_usage_allowed(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Vouch for an older article (or take that back), so search engines may list it.
if (preg_match('#^admin/articles/(\d+)/reviewed$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $reviewed = ($_POST['reviewed'] ?? '') === '1';
    $ok = mark_article_reviewed((int) $matches[1], $reviewed);
    $flash = !$ok ? '没有保存：只有编辑和管理员可以操作。' : ($reviewed ? '已标记为人工审核，Google 可以收录这篇了。' : '已取消人工审核标记，Google 不再收录这篇。');
    header('Location: ' . url('admin/articles/' . (int) $matches[1] . '/edit') . '?flash=' . rawurlencode($flash));
    exit;
}

if ($route === 'admin/sources') {
    require_admin();
    $filters = [
        'section_slug' => (string) ($_GET['section_slug'] ?? ''),
        'credibility' => (string) ($_GET['credibility'] ?? ''),
        'q' => (string) ($_GET['q'] ?? ''),
    ];
    $flash = '';
    $errors = [];
    $form = ['id' => '', 'name' => '', 'url' => '', 'section_slug' => '', 'credibility' => 'standard', 'notes' => ''];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (($_POST['action'] ?? '') === 'delete') {
            delete_source_profile((int) ($_POST['id'] ?? 0));
            $flash = '已删除来源。';
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            $result = save_source_profile($_POST, $id > 0 ? $id : null);
            if ($result['ok']) {
                $flash = '已保存来源。';
            } else {
                $errors = $result['errors'] ?? [];
                $form = array_replace($form, $_POST);
            }
        }
    }
    render_page('admin/sources', [
        'site' => $site,
        'categories' => $categories,
        'sources' => source_profiles($filters),
        'filters' => $filters,
        'flash' => $flash,
        'errors' => $errors,
        'form' => $form,
        'credibilityOptions' => source_credibility_options(),
    ]);
    exit;
}

if ($route === 'admin/source-templates') {
    require_admin();
    $flash = '';
    $errors = [];
    $form = ['id' => '', 'section_slug' => '', 'name' => '', 'topic_angle' => '', 'source_links' => ''];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (($_POST['action'] ?? '') === 'delete') {
            delete_source_template((int) ($_POST['id'] ?? 0));
            $flash = '已删除模板。';
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            $result = save_source_template($_POST, $id > 0 ? $id : null);
            if ($result['ok']) {
                $flash = '已保存模板。';
            } else {
                $errors = $result['errors'] ?? [];
                $form = array_replace($form, $_POST);
            }
        }
    }
    render_page('admin/source-templates', [
        'site' => $site,
        'categories' => $categories,
        'templates' => source_templates([]),
        'flash' => $flash,
        'errors' => $errors,
        'form' => $form,
        'botSections' => editorial_bot_templates(),
    ]);
    exit;
}

if ($route === 'admin/research-desk') {
    require_admin();
    $filters = [
        'section_slug' => (string) ($_GET['section_slug'] ?? ''),
        'status' => (string) ($_GET['status'] ?? ''),
    ];
    render_page('admin/research-desk', [
        'site' => $site,
        'categories' => $categories,
        'briefs' => research_briefs($filters),
        'filters' => $filters,
        'botSections' => editorial_bot_templates(),
        'flash' => (string) ($_GET['flash'] ?? ''),
    ]);
    exit;
}

if ($route === 'admin/research-desk/new') {
    require_admin();
    $errors = [];
    $form = [
        'section_slug' => (string) ($_GET['section_slug'] ?? 'markets'),
        'topic_angle' => '',
        'source_links' => '',
    ];
    if (!empty($_GET['template_id'])) {
        $template = source_template_by_id((int) $_GET['template_id']);
        if ($template) {
            $form['section_slug'] = (string) $template['section_slug'];
            $form['topic_angle'] = (string) ($template['topic_angle'] ?? '');
            $form['source_links'] = (string) ($template['source_links'] ?? '');
        }
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $result = generate_research_brief($_POST);
        if ($result['ok']) {
            header('Location: ' . url('admin/research-desk/' . $result['id']));
            exit;
        }
        $errors = $result['errors'] ?? [];
        $form = array_replace($form, $_POST);
    }
    render_page('admin/research-desk-form', [
        'site' => $site,
        'categories' => $categories,
        'form' => $form,
        'errors' => $errors,
        'botSections' => editorial_bot_templates(),
        'templates' => source_templates([]),
        'aiProvider' => ai_provider_status(),
        'aiUsage' => ai_usage_summary(),
    ]);
    exit;
}

if (preg_match('#^admin/research-desk/(\d+)$#', $route, $matches)) {
    require_admin();
    $brief = research_brief_by_id((int) $matches[1]);
    if (!$brief) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    render_page('admin/research-brief-detail', [
        'site' => $site,
        'categories' => $categories,
        'brief' => $brief,
        'botSections' => editorial_bot_templates(),
        'flash' => (string) ($_GET['flash'] ?? ''),
    ]);
    exit;
}

if (preg_match('#^admin/research-desk/(\d+)/use$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $brief = research_brief_by_id((int) $matches[1]);
    if (!$brief) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    mark_research_brief_used((int) $matches[1]);
    $payload = $brief['brief_payload'];
    $angle = (string) $brief['topic_angle'];
    $extras = "\n\n[Research brief #" . (int) $brief['id'] . "]\n";
    if (!empty($payload['key_facts'])) {
        $extras .= "Key facts:\n- " . implode("\n- ", (array) $payload['key_facts']) . "\n";
    }
    if (!empty($payload['angles'])) {
        $extras .= "Angles:\n- " . implode("\n- ", (array) $payload['angles']) . "\n";
    }
    $angleWithExtras = trim($angle . $extras);
    $query = http_build_query([
        'topic_angle' => $angleWithExtras,
        'source_links' => implode("\n", (array) $brief['source_links']),
        'section_slug' => $brief['section_slug'],
        'brief_id' => (int) $brief['id'],
    ]);
    header('Location: ' . url('admin/ai-drafts/new') . '?' . $query);
    exit;
}

if (preg_match('#^admin/ai-drafts/(\d+)/convert$#', $route, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $result = convert_ai_draft_to_article((int) $matches[1]);
    if ($result['ok']) {
        header('Location: ' . url('admin/articles/' . $result['article_id'] . '/edit'));
        exit;
    }

    header('Location: ' . url('admin/ai-drafts/' . (int) $matches[1] . '?message=' . rawurlencode($result['message'] ?? '转换失败。')));
    exit;
}

// ===== Reader account routes =====
if ($route === 'account/signup') {
    $error = '';
    $form = ['email' => '', 'display_name' => ''];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $form = [
            'email' => (string) ($_POST['email'] ?? ''),
            'display_name' => (string) ($_POST['display_name'] ?? ''),
        ];
        $result = reader_signup(
            (string) ($_POST['email'] ?? ''),
            (string) ($_POST['password'] ?? ''),
            (string) ($_POST['display_name'] ?? '')
        );
        if ($result['ok']) {
            header('Location: ' . url('account/referral'));
            exit;
        }
        $error = $result['message'];
    }
    render_page('account/signup', [
        'site' => $site,
        'categories' => $categories,
        'error' => $error,
        'oauth' => oauth_provider_status(),
        'form' => $form,
    ]);
    exit;
}

if ($route === 'account/login') {
    $error = (string) ($_GET['error'] ?? '');
    $email = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $email = (string) ($_POST['email'] ?? '');
        $result = reader_login($email, (string) ($_POST['password'] ?? ''));
        if ($result['ok']) {
            header('Location: ' . url('account'));
            exit;
        }
        $error = $result['message'];
    }
    render_page('account/login', [
        'site' => $site,
        'categories' => $categories,
        'error' => $error,
        'oauth' => oauth_provider_status(),
        'email' => $email,
    ]);
    exit;
}

if ($route === 'account/logout') {
    reader_logout();
    header('Location: ' . url());
    exit;
}

if ($route === 'account/profile') {
    require_reader();
    $reader = reader_session();
    $flash = '';
    $error = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $result = update_reader_profile((int) $reader['id'], $_POST);
        if ($result['ok']) {
            $flash = '资料已更新。';
            $reader = reader_session();
        } else {
            $error = $result['message'];
        }
    }
    render_page('account/profile', [
        'site' => $site,
        'categories' => $categories,
        'reader' => $reader,
        'security' => reader_security_summary((int) $reader['id']),
        'flash' => $flash,
        'error' => $error,
    ]);
    exit;
}

if (preg_match('#^account/oauth/([a-z]+)$#', $route, $matches)) {
    $result = oauth_initiate((string) $matches[1]);
    if ($result['ok'] && !empty($result['redirect_url'])) {
        header('Location: ' . $result['redirect_url']);
        exit;
    }
    $msg = $result['message'] ?? '该登录方式暂不可用。';
    header('Location: ' . url('account/login') . '?error=' . rawurlencode($msg));
    exit;
}

if (preg_match('#^account/oauth/([a-z]+)/callback$#', $route, $matches)) {
    $result = oauth_handle_callback((string) $matches[1], $_GET);
    if ($result['ok']) {
        header('Location: ' . url('account'));
        exit;
    }
    $msg = $result['message'] ?? '回调暂未实现。';
    header('Location: ' . url('account/login') . '?error=' . rawurlencode($msg));
    exit;
}

if ($route === 'account') {
    require_reader();
    $reader = reader_session();
    render_page('account/dashboard', [
        'site' => $site,
        'categories' => $categories,
        'reader' => $reader,
        'account' => reader_account_data((int) $reader['id']),
        'referral' => reader_referral_data((int) $reader['id']),
        'savedCount' => count(reader_saved_articles((int) $reader['id'])),
        'recentArticles' => reader_recent_articles((int) $reader['id'], 4),
    ]);
    exit;
}

if ($route === 'account/saved') {
    require_reader();
    $reader = reader_session();
    render_page('account/saved', [
        'site' => $site,
        'categories' => $categories,
        'reader' => $reader,
        'articles' => reader_saved_articles((int) $reader['id']),
        'recentArticles' => reader_recent_articles((int) $reader['id'], 8),
    ]);
    exit;
}

if ($route === 'account/bookmarks/toggle' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_reader();
    $reader = reader_session();
    $slug = (string) ($_POST['slug'] ?? '');
    $result = toggle_saved_article((int) $reader['id'], $slug);
    if (($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    $return = (string) ($_POST['return'] ?? ('article/' . $slug));
    header('Location: ' . url($return));
    exit;
}

if ($route === 'account/preferences') {
    require_reader();
    $reader = reader_session();
    $flash = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $result = save_reader_preferences(
            (int) $reader['id'],
            (array) ($_POST['topics'] ?? []),
            (string) ($_POST['digest_frequency'] ?? 'daily'),
            clean_timezone($_POST['timezone'] ?? '')
        );
        $flash = $result['ok'] ? '已保存偏好。' : ('保存失败：' . ($result['message'] ?? ''));
    }
    render_page('account/preferences', [
        'site' => $site,
        'categories' => $categories,
        'reader' => $reader,
        'account' => reader_account_data((int) $reader['id']),
        'flash' => $flash,
    ]);
    exit;
}

if ($route === 'account/unsubscribe') {
    require_reader();
    $reader = reader_session();
    $flash = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (($_POST['action'] ?? '') === 'resubscribe') {
            resubscribe_reader((int) $reader['id']);
            $flash = '已重新订阅。';
        } else {
            unsubscribe_reader((int) $reader['id']);
            $flash = '已退订邮件订阅。可以随时回来重新订阅。';
        }
    }
    render_page('account/unsubscribe', [
        'site' => $site,
        'categories' => $categories,
        'reader' => $reader,
        'account' => reader_account_data((int) $reader['id']),
        'flash' => $flash,
    ]);
    exit;
}

if ($route === 'account/referral') {
    require_reader();
    $reader = reader_session();
    render_page('account/referral', [
        'site' => $site,
        'categories' => $categories,
        'reader' => $reader,
        'referral' => reader_referral_data((int) $reader['id']),
    ]);
    exit;
}

// ===== Public newsletter archive =====
if ($route === 'newsletter') {
    render_page('newsletter-archive', [
        'site' => $site,
        'categories' => $categories,
        'issues' => newsletter_issues_with_covers(public_newsletter_archive(30)),
    ]);
    exit;
}

if (strpos($route, 'newsletter/') === 0) {
    $slug = basename($route);
    $issue = public_newsletter_issue($slug);
    if (!$issue) {
        $withdrawn = slug_is_withdrawn('issue', rawurldecode($slug));
        http_response_code($withdrawn ? 410 : 404);
        render_page($withdrawn ? 'withdrawn' : '404', compact('site', 'categories'));
        exit;
    }
    render_page('newsletter-issue', [
        'site' => $site,
        'categories' => $categories,
        'issue' => $issue,
    ]);
    exit;
}

// ===== Signed unsubscribe link from emails =====
// From the link in every email: change the zone the newsletter is timed for. Opening the page changes nothing.
if ($route === 'send-time') {
    header('Cache-Control: private, no-store');
    header('Referrer-Policy: no-referrer');
    $email = is_string($_GET['token'] ?? null) ? verify_unsubscribe_token($_GET['token']) : null;
    $saved = false;
    if ($email !== null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $saved = save_subscriber_timezone($email, clean_timezone($_POST['timezone'] ?? ''), true);
    }
    $zone = $email !== null ? subscriber_timezone($email) : null;
    render_page('send-time', ['site' => $site, 'categories' => $categories, 'email' => $zone === null ? null : $email, 'zone' => (string) $zone, 'saved' => $saved]);
    exit;
}

if ($route === 'unsubscribe') {
    $token = (string) ($_GET['token'] ?? '');
    $result = $token !== '' ? unsubscribe_email_by_token($token) : ['ok' => false, 'message' => '缺少退订令牌。'];
    render_page('unsubscribe-result', [
        'site' => $site,
        'categories' => $categories,
        'result' => $result,
    ]);
    exit;
}

// ===== Tags / topic pages =====
if (strpos($route, 'tag/') === 0) {
    $slug = basename($route);
    $tag = find_tag($slug);
    if ($tag === null) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    render_page('tag', [
        'site' => $site,
        'categories' => $categories,
        'tag' => $tag,
        'articles' => articles_by_tag($slug),
    ]);
    exit;
}

if ($route === 'topics') {
    render_page('topics', [
        'site' => $site,
        'categories' => $categories,
        'tags' => all_tags(),
    ]);
    exit;
}

if ($route === 'search') {
    $query = search_query((string) ($_GET['q'] ?? ''));
    $results = $query !== '' ? search_articles($query, 40) : [];
    if ($query !== '') {
        record_search_query($query, count($results));
    }
    render_page('search', [
        'site' => $site,
        'categories' => $categories,
        'query' => $query,
        'results' => $results,
        'fallbackArticles' => array_slice($articles, 0, 8),
        'popularTags' => array_slice(all_tags(), 0, 10),
    ]);
    exit;
}

// ===== W3D7 admin diagnostics, exports, smoke, audit, QA =====
if ($route === 'admin/diagnostics') {
    require_admin();
    render_page('admin/diagnostics', [
        'site' => $site,
        'categories' => $categories,
        'diagnostics' => database_diagnostics(),
        'errorLog' => diagnostics_error_log_tail(80),
        'aiUsage' => ai_usage_summary(),
    ]);
    exit;
}

if ($route === 'admin/launch-cleanup') {
    require_admin();
    $result = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $result = launch_cleanup_execute((array) ($_POST['cleanup'] ?? []), (string) ($_POST['confirm_phrase'] ?? ''));
    }
    render_page('admin/launch-cleanup', [
        'site' => $site,
        'categories' => $categories,
        'options' => launch_cleanup_options(),
        'preview' => launch_cleanup_preview(),
        'result' => $result,
    ]);
    exit;
}

if ($route === 'admin/smoke') {
    require_admin();
    $smokeChecks = admin_smoke_checks();
    if (($_GET['format'] ?? '') === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $passed  = array_filter($smokeChecks, static fn (array $c): bool => (bool) $c['ok']);
        $failed  = array_filter($smokeChecks, static fn (array $c): bool => !(bool) $c['ok']);
        $total   = count($smokeChecks);
        $passCount = count($passed);
        $failCount = count($failed);
        echo json_encode([
            'status'     => $failCount === 0 ? 'ok' : ($failCount <= 2 ? 'degraded' : 'critical'),
            'app'        => 'money-tide',
            'release'    => 'contact-form-brevo',
            'checked_at' => gmdate('c'),
            'summary'    => [
                'total'     => $total,
                'passed'    => $passCount,
                'failed'    => $failCount,
                'pass_rate' => $total > 0 ? round($passCount / $total, 4) : 0.0,
            ],
            'failures' => array_values(array_map(
                static fn (array $c): array => ['name' => $c['name'], 'detail' => $c['detail']],
                $failed
            )),
            'checks' => $smokeChecks,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }
    render_page('admin/smoke', [
        'site' => $site,
        'categories' => $categories,
        'checks' => $smokeChecks,
    ]);
    exit;
}

if ($route === 'admin/backup') {
    require_admin();
    render_page('admin/backup', [
        'site' => $site,
        'categories' => $categories,
        'manifest' => backup_export_manifest(),
        'safetyAudit' => backup_safety_audit(),
        'permissionMatrix' => backup_permission_matrix(),
    ]);
    exit;
}

if ($route === 'admin/content-ops/backfill-alt' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin();
    $result = backfill_missing_image_alt();
    $flash = (string) ($result['message'] ?? '');
    header('Location: ' . url('admin/content-ops') . '?flash=' . rawurlencode($flash));
    exit;
}

if ($route === 'admin/content-ops') {
    require_admin();
    render_page('admin/content-ops', [
        'site' => $site,
        'categories' => $categories,
        'rhythm' => daily_publishing_rhythm(),
        'dailyChecklist' => content_ops_daily_checklist(),
        'weeklyRhythm' => content_ops_weekly_rhythm(),
        'seoHealth' => seo_health_snapshot(),
        'missingAlt' => count_articles_missing_alt(),
        'flash' => (string) ($_GET['flash'] ?? ''),
    ]);
    exit;
}

if ($route === 'admin/week8-checklist') {
    require_admin();
    render_page('admin/week8-checklist', [
        'site' => $site,
        'categories' => $categories,
        'items' => week_eight_qa_checklist(),
        'backlog' => week_nine_backlog(),
        'smokeChecks' => admin_smoke_checks(),
    ]);
    exit;
}

if ($route === 'admin/pipeline-alerts') {
    require_admin();
    $flash = (string) ($_GET['flash'] ?? '');
    $checkResult = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'save_settings') {
            save_pipeline_alert_settings($_POST);
            $flash = '已保存告警设置。';
        } elseif ($action === 'check_now') {
            @set_time_limit(60);
            $found = evaluate_pipeline_health(['context' => ['trigger' => 'manual_check']]);
            $sent = dispatch_pipeline_alerts();
            $flash = '健康检查完成：发现 ' . count($found) . ' 项需关注' . ($sent > 0 ? '，已发送 ' . $sent . ' 条告警邮件' : '') . '。';
            $checkResult = $found;
        } elseif ($action === 'ack') {
            set_pipeline_alert_status((int) ($_POST['id'] ?? 0), 'acknowledged');
            $flash = '已标记为处理中。';
        } elseif ($action === 'resolve') {
            set_pipeline_alert_status((int) ($_POST['id'] ?? 0), 'resolved');
            $flash = '已解决该告警。';
        } elseif ($action === 'reopen') {
            set_pipeline_alert_status((int) ($_POST['id'] ?? 0), 'open');
            $flash = '已重新打开该告警。';
        }
    }
    $statusFilter = (string) ($_GET['status'] ?? '');
    render_page('admin/pipeline-alerts', [
        'site' => $site,
        'categories' => $categories,
        'settings' => pipeline_alert_settings(),
        'summary' => pipeline_alert_summary(),
        'alerts' => pipeline_alerts(['status' => $statusFilter]),
        'levels' => pipeline_alert_levels(),
        'filters' => ['status' => $statusFilter],
        'emailReady' => function_exists('email_provider_status') ? email_provider_status() : ['ready' => false],
        'checkResult' => $checkResult,
        'flash' => $flash,
    ]);
    exit;
}

if ($route === 'admin/pipeline-analytics') {
    require_admin();
    $days = pipeline_analytics_clamp_days((int) ($_GET['days'] ?? 14));
    $summary = pipeline_analytics_summary($days);
    render_page('admin/pipeline-analytics', [
        'site' => $site,
        'categories' => $categories,
        'days' => $days,
        'windows' => pipeline_analytics_windows(),
        'summary' => $summary,
        'insights' => pipeline_analytics_insights($summary),
        'runs' => pipeline_runs(12),
        'config' => pipeline_config(),
        'alertSummary' => function_exists('pipeline_alert_summary') ? pipeline_alert_summary() : ['open' => 0],
    ]);
    exit;
}

if ($route === 'admin/week9-checklist') {
    require_admin();
    $flash = (string) ($_GET['flash'] ?? '');
    $dryRun = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'dry_run') {
            $dryRun = autonomy_dry_run();
            $flash = 'Dry run 完成：' . ($dryRun['message'] ?? '');
        } elseif ($action === 'save_threshold') {
            $value = max(30, min(100, (int) ($_POST['review_threshold'] ?? 80)));
            set_pipeline_setting('review_threshold', (string) $value);
            $flash = '已保存推荐分数线：' . $value . ' 分。';
        }
    }
    $checks = autonomy_health_checks();
    render_page('admin/week9-checklist', [
        'site' => $site,
        'categories' => $categories,
        'checks' => $checks,
        'readiness' => autonomy_readiness($checks),
        'threshold' => autonomy_review_threshold(),
        'config' => pipeline_config(),
        'items' => sprint_one_signoff_checklist(),
        'backlog' => week_ten_backlog(),
        'runs' => pipeline_runs(8),
        'dryRun' => $dryRun,
        'flash' => $flash,
        'aiReady' => ai_provider_status(),
    ]);
    exit;
}

if ($route === 'admin/week10-checklist') {
    require_admin();
    $flash = (string) ($_GET['flash'] ?? '');
    $dryRun = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string) ($_POST['action'] ?? '') === 'dry_run') {
        $dryRun = autonomy_dry_run();
        $flash = '端到端 dry run 完成：' . ($dryRun['message'] ?? '');
    }
    $checks = autonomy_health_checks();
    render_page('admin/week10-checklist', [
        'site' => $site,
        'categories' => $categories,
        'checks' => $checks,
        'readiness' => autonomy_readiness($checks),
        'channels' => function_exists('channel_health') ? channel_health() : [],
        'config' => pipeline_config(),
        'pausedCategories' => function_exists('paused_categories') ? paused_categories() : [],
        'items' => sprint_two_signoff_checklist(),
        'backlog' => week_eleven_backlog(),
        'runs' => pipeline_runs(8),
        'dryRun' => $dryRun,
        'flash' => $flash,
        'aiReady' => ai_provider_status(),
    ]);
    exit;
}

if ($route === 'admin/milestone') {
    require_admin();
    render_page('admin/milestone', [
        'site' => $site,
        'categories' => $categories,
        'journey' => eight_week_journey(),
        'stats' => milestone_stats(),
        'readiness' => launch_readiness_summary(),
        'pillars' => launch_readiness_pillars(),
        'roadmap' => post_milestone_roadmap(),
    ]);
    exit;
}

if ($route === 'admin/exports') {
    require_admin();
    render_page('admin/exports', [
        'site' => $site,
        'categories' => $categories,
    ]);
    exit;
}

if (preg_match('#^admin/exports/([a-z_]+)\.csv$#', $route, $matches)) {
    require_admin();
    if (!diagnostics_export_csv($matches[1])) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    exit;
}

if ($route === 'admin/audit') {
    require_admin();
    $pdo = db();
    $entries = [];
    if ($pdo instanceof PDO) {
        try {
            $statement = $pdo->query('SELECT l.id, l.article_id, l.action, l.from_status, l.to_status, l.note, l.created_at,
                    a.title, a.slug
                FROM article_audit_logs l
                LEFT JOIN articles a ON a.id = l.article_id
                ORDER BY l.created_at DESC LIMIT 200');
            $entries = $statement->fetchAll() ?: [];
        } catch (Throwable $exception) {
        }
    }
    render_page('admin/audit', [
        'site' => $site,
        'categories' => $categories,
        'entries' => $entries,
    ]);
    exit;
}

if ($route === 'admin/qa-checklist') {
    require_admin();
    render_page('admin/qa-checklist', [
        'site' => $site,
        'categories' => $categories,
        'items' => week_three_qa_checklist(),
    ]);
    exit;
}

if ($route === 'home') {
    render_page('home', [
        'site' => $site,
        'categories' => $categories,
        'articles' => $articles,
        'featured' => $featured,
        'channelLatest' => channel_latest_articles(split_channels($categories)[0]),
        'lifeStories' => life_articles(8),
        'deadlines' => life_deadlines(3),
        'issues' => newsletter_issues_with_covers(public_newsletter_archive(4)),
        'mostRead' => most_read_articles(6, 7),
        'popularTags' => array_slice(all_tags(), 0, 8),
    ]);
    exit;
}

if ($route === 'life') {
    render_page('life', [
        'site' => $site,
        'categories' => $categories,
        'stories' => life_articles(60),
        'deadlines' => life_deadlines(6),
    ]);
    exit;
}

if ($route === 'signals') {
    render_page('signals', [
        'site' => $site,
        'categories' => $categories,
        'signals' => signal_articles(24),
    ]);
    exit;
}

if ($route === 'latest') {
    render_page('latest', [
        'site' => $site,
        'categories' => $categories,
        'articles' => $articles,
    ]);
    exit;
}

if ($route === 'subscribe') {
    render_page('subscribe', [
        'site' => $site,
        'categories' => $categories,
    ]);
    exit;
}

if ($route === 'about') {
    render_page('about', [
        'site' => $site,
        'categories' => $categories,
    ]);
    exit;
}

if ($route === 'checklist') {
    $signupError = '';
    $from = is_string($_POST['from'] ?? null) ? $_POST['from'] : ($_GET['from'] ?? '');
    $from = is_string($from) ? $from : '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $signup = checklist_signup($_POST);
        if ($signup['ok']) {
            header('Location: ' . url('checklist/read') . '?k=' . checklist_access_key() . '&welcome=' . ($signup['emailed'] ? 'sent' : 'saved'), true, 303);
            exit;
        }
        $signupError = $signup['message'];
        http_response_code(422);
    } else {
        record_event('checklist_view', ['source' => checklist_source($from), 'path' => 'checklist']);
    }
    render_page('checklist', [
        'site' => $site,
        'categories' => $categories,
        'signupError' => $signupError,
        'from' => $from,
        'hasAccess' => hash_equals(checklist_access_key(), (string) ($_COOKIE['mt_checklist'] ?? '')),
    ]);
    exit;
}

if ($route === 'checklist/read') {
    $key = is_string($_GET['k'] ?? null) ? $_GET['k'] : (string) ($_COOKIE['mt_checklist'] ?? '');
    if (!hash_equals(checklist_access_key(), $key)) {
        header('Location: ' . url('checklist'), true, 302);
        exit;
    }
    setcookie('mt_checklist', $key, [
        'expires' => time() + 365 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => strpos(site_base_url(), 'https://') === 0,
    ]);
    header('X-Robots-Tag: noindex', false);
    render_page('checklist-read', [
        'site' => $site,
        'categories' => $categories,
        'welcome' => in_array($_GET['welcome'] ?? '', ['sent', 'saved'], true) ? $_GET['welcome'] : '',
    ]);
    exit;
}

if ($route === 'advertise') {
    $inquiryResult = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $inquiryResult = send_contact_message(['subject' => '广告合作咨询'] + $_POST);
    }
    render_page('advertise', [
        'site' => $site,
        'categories' => $categories,
        'inquiryResult' => $inquiryResult,
        'priceNote' => monetize_config()['advertise_price_note'],
    ]);
    exit;
}

// Chinese content service for businesses; /services/en is the English version.
if ($route === 'services' || $route === 'services/en') {
    $inquiryResult = null;
    $lang = $route === 'services/en' ? 'en' : 'zh';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $inquiryResult = send_contact_message(['subject' => $lang === 'en' ? '中文内容服务咨询（英文页）' : '中文内容服务咨询'] + $_POST);
    }
    render_page('services', [
        'site' => $site,
        'categories' => $categories,
        'lang' => $lang,
        'inquiryResult' => $inquiryResult,
        'price' => service_price(),
        'payOpen' => payments_open(),
        'payNotice' => isset($_GET['back']) ? 'back' : (in_array($_GET['pay'] ?? '', ['failed', 'price'], true) ? $_GET['pay'] : ''),
    ]);
    exit;
}

// Pay for the service: off to Stripe's page, back to /services/thanks, then the customer's own page.
if ($route === 'services/checkout') {
    $lang = ($_POST['lang'] ?? '') === 'en' ? 'en' : 'zh';
    $back = url($lang === 'en' ? 'services/en' : 'services');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !payments_open()) {
        header('Location: ' . $back);
        exit;
    }
    // The price changed while the page was open: show the new one before charging.
    if ((int) ($_POST['price'] ?? 0) !== service_price()) {
        header('Location: ' . $back . '?pay=price#price', true, 303);
        exit;
    }
    $checkout = create_service_checkout($lang);
    header('Location: ' . ($checkout['ok'] ? $checkout['url'] : $back . '?pay=failed#price'), true, 303);
    exit;
}

if ($route === 'services/thanks') {
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex, nofollow', false);
    $order = finish_service_checkout(is_string($_GET['session_id'] ?? null) ? $_GET['session_id'] : '');
    if ($order) {
        header('Location: ' . url('services/order/' . $order['token']), true, 303);
        exit;
    }
    // Paid, but Stripe couldn't be reached just now: the hourly check picks it up and sends the mail.
    render_page('service-pending', ['site' => $site, 'categories' => $categories]);
    exit;
}

if (preg_match('#^services/order/([a-f0-9]{32})(/billing)?$#', $route, $matches)) {
    header('Cache-Control: private, no-store');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow', false);
    $order = service_order_by('token', $matches[1]);
    if (!$order) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }
    $here = url('services/order/' . $order['token']);
    $isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    if (isset($matches[2])) {
        $target = $isPost ? service_billing_url($order) : $here;
        header('Location: ' . ($target !== '' ? $target : $here . '?notice=manage_fail'), true, 303);
        exit;
    }
    $notice = in_array($_GET['notice'] ?? '', ['saved', 'manage_fail'], true) ? $_GET['notice'] : '';
    if ($isPost) {
        if (save_service_brief($order, $_POST)) {
            header('Location: ' . $here . '?notice=saved', true, 303);
            exit;
        }
        $notice = 'missing';
    }
    render_page('service-order', ['site' => $site, 'categories' => $categories, 'order' => $order, 'notice' => $notice]);
    exit;
}

if ($route === 'editorial-standards') {
    render_page('editorial-standards', [
        'site' => $site,
        'categories' => $categories,
    ]);
    exit;
}

if ($route === 'disclaimer') {
    render_page('disclaimer', [
        'site' => $site,
        'categories' => $categories,
    ]);
    exit;
}

if ($route === 'privacy') {
    render_page('privacy', [
        'site' => $site,
        'categories' => $categories,
    ]);
    exit;
}

// Copyright and take-down requests; /copyright/en is the English version.
if ($route === 'copyright' || $route === 'copyright/en') {
    $lang = $route === 'copyright/en' ? 'en' : 'zh';
    $link = is_string($_GET['url'] ?? null) ? mb_substr(trim($_GET['url']), 0, 500, 'UTF-8') : '';
    render_page('copyright', [
        'site' => $site,
        'categories' => $categories,
        'lang' => $lang,
        'link' => strpos($link, canonical_url()) === 0 ? $link : '',
        'result' => ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? send_copyright_request(['lang' => $lang] + $_POST) : null,
    ]);
    exit;
}

if ($route === 'contact') {
    $contactResult = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $contactResult = function_exists('send_contact_message')
            ? send_contact_message($_POST)
            : ['ok' => false, 'message' => '暂不可用。'];
    }
    render_page('contact', [
        'site' => $site,
        'categories' => $categories,
        'contactResult' => $contactResult,
    ]);
    exit;
}

if (strpos($route, 'category/') === 0) {
    $slug = basename($route);
    $category = find_category($slug);
    if ($category === null) {
        http_response_code(404);
        render_page('404', compact('site', 'categories'));
        exit;
    }

    render_page('category', [
        'site' => $site,
        'categories' => $categories,
        'category' => $category,
        'articles' => filter_articles_by_category($slug),
    ]);
    exit;
}

if (strpos($route, 'article/') === 0) {
    $slug = basename($route);
    $article = find_article($slug);
    if ($article === null) {
        // 410 tells search engines the page is gone for good, so they drop it sooner.
        $withdrawn = slug_is_withdrawn('article', rawurldecode($slug));
        http_response_code($withdrawn ? 410 : 404);
        render_page($withdrawn ? 'withdrawn' : '404', compact('site', 'categories'));
        exit;
    }

    record_event('article_view', ['slug' => $slug, 'path' => 'article/' . $slug]);
    $reader = reader_session();
    if (is_array($reader)) {
        record_recent_read((int) $reader['id'], $slug);
    }
    $fallbackRelated = related_articles($article);

    // Resolve article id for short-format + social image.
    $articleDbId = (int) ($article['id'] ?? 0);
    $pdoArticle = db();
    if ($pdoArticle instanceof PDO) {
        try {
            $idStmt = $pdoArticle->prepare('SELECT id, social_image_path FROM articles WHERE slug = :slug LIMIT 1');
            $idStmt->execute(['slug' => $slug]);
            if ($idRow = $idStmt->fetch()) {
                $articleDbId = (int) $idRow['id'];
                $article['social_image_path'] = $idRow['social_image_path'] ?? '';
            }
        } catch (Throwable $exception) {
        }
    }
    $shortFormat = $articleDbId > 0 ? short_format_for_article($articleDbId) : null;

    render_page('article', [
        'site' => $site,
        'categories' => $categories,
        'article' => $article,
        'schema' => function_exists('article_jsonld') ? article_jsonld($article) : null,
        'related' => personalized_related_articles($article, $fallbackRelated, is_array($reader) ? (int) $reader['id'] : null),
        'tags' => article_tags_by_slug($slug),
        'reader' => $reader,
        'isSaved' => is_array($reader) ? reader_has_saved_article((int) $reader['id'], (int) ($article['id'] ?? 0)) : false,
        'newsletterCta' => newsletter_cta_for_category((string) ($article['category'] ?? '')),
        'monetization' => monetization_settings(),
        'shortFormat' => $shortFormat,
        'socialImage' => function_exists('article_social_image_url') ? article_social_image_url($article) : ($article['hero_image'] ?? ''),
        'articleDbId' => $articleDbId,
        'reactionCounts' => reaction_counts_for_article($articleDbId),
        'reactionsActive' => reactions_by_voter($articleDbId),
    ]);
    exit;
}

http_response_code(404);
render_page('404', compact('site', 'categories'));
