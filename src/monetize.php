<?php

declare(strict_types=1);

/**
 * Day 10·5 — Monetization rails: disclosed affiliate-link injection + native
 * sponsor slots. Config lives in the existing monetization_settings key/value
 * table (so no new schema), managed at /admin/monetization.
 *
 * Compliance first: affiliate links are auto-disclosed (a notice + a visible ↗
 * mark + rel="sponsored nofollow"), and sponsor slots carry a clear「赞助 /
 * Sponsored」label. Nothing is hidden — this is the compliant version of the
 * owner's "passive income" goal.
 */

function monetize_config(): array
{
    $s = function_exists('monetization_settings') ? monetization_settings() : [];
    $rules = [];
    $raw = (string) ($s['affiliate_rules'] ?? '');
    if ($raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            foreach ($decoded as $r) {
                $kw = trim((string) ($r['keyword'] ?? ''));
                $url = trim((string) ($r['url'] ?? ''));
                if ($kw !== '' && filter_var($url, FILTER_VALIDATE_URL)) {
                    $rules[] = ['keyword' => $kw, 'url' => $url, 'label' => trim((string) ($r['label'] ?? ''))];
                }
            }
        }
    }
    return [
        'affiliate_rules' => $rules,
        'affiliate_enabled' => ($s['affiliate_enabled'] ?? '1') === '1',
        'affiliate_max' => max(1, min(10, (int) ($s['affiliate_max'] ?? 3))),
        'affiliate_disclosure' => trim((string) ($s['affiliate_disclosure'] ?? '本文含合作推广链接，通过链接购买我们可能获得佣金，不影响内容独立性。')),
        'sponsor_enabled' => ($s['sponsor_enabled'] ?? '0') === '1',
        'sponsor_label' => trim((string) ($s['sponsor_label'] ?? '赞助 · Sponsored')),
        'sponsor_name' => trim((string) ($s['sponsor_name'] ?? '')),
        'sponsor_blurb' => trim((string) ($s['sponsor_blurb'] ?? '')),
        'sponsor_url' => trim((string) ($s['sponsor_url'] ?? '')),
        'sponsor_cta' => trim((string) ($s['sponsor_cta'] ?? '了解更多')),
        // Day 10·6 — compliant AdSense + RPM target for revenue estimates.
        'adsense_enabled' => ($s['adsense_enabled'] ?? '0') === '1',
        'adsense_client' => trim((string) ($s['adsense_client'] ?? '')),
        'adsense_slot_article' => trim((string) ($s['adsense_slot_article'] ?? '')),
        'target_rpm' => max(0.0, (float) ($s['target_rpm'] ?? 0)),
        // Interstitial (blocking modal on article/newsletter open) — house/sponsor
        // ad only, NEVER AdSense code (that would violate AdSense policy).
        'interstitial_enabled' => ($s['interstitial_enabled'] ?? '0') === '1',
        'interstitial_delay' => max(0, min(30, (int) ($s['interstitial_delay'] ?? 8))),
        'interstitial_freq' => in_array((string) ($s['interstitial_freq'] ?? 'session'), ['always', 'session', 'daily'], true) ? (string) ($s['interstitial_freq'] ?? 'session') : 'session',
        'interstitial_title' => trim((string) ($s['interstitial_title'] ?? '')),
        'interstitial_text' => trim((string) ($s['interstitial_text'] ?? '')),
        'interstitial_image' => trim((string) ($s['interstitial_image'] ?? '')),
        'interstitial_url' => trim((string) ($s['interstitial_url'] ?? '')),
        'interstitial_cta' => trim((string) ($s['interstitial_cta'] ?? '打开')) ?: '打开',
        'interstitial_brand' => trim((string) ($s['interstitial_brand'] ?? '')),
        // Public /advertise page: shown as-is; empty = "contact us for a quote".
        'advertise_price_note' => trim((string) ($s['advertise_price_note'] ?? '')),
    ];
}

/** Interstitial click label: brand if set, otherwise the ad title. */
function monetize_interstitial_label(array $c): string
{
    return $c['interstitial_brand'] !== '' ? $c['interstitial_brand'] : $c['interstitial_title'];
}

function monetize_interstitial_enabled(): bool
{
    $c = monetize_config();
    return $c['interstitial_enabled'] && $c['interstitial_title'] !== '' && $c['interstitial_text'] !== '';
}

/**
 * Full-screen interstitial markup (hidden; JS shows it, runs the close-delay
 * countdown, and applies the frequency cap). Sponsor/house ad only.
 */
function monetize_interstitial_html(): string
{
    if (!monetize_interstitial_enabled()) {
        return '';
    }
    $c = monetize_config();
    $hasUrl = filter_var($c['interstitial_url'], FILTER_VALIDATE_URL) !== false;
    $img = $c['interstitial_image'] !== ''
        ? '<img class="interstitial-img" src="' . e($c['interstitial_image']) . '" alt="" loading="lazy">'
        : '';
    $cta = $hasUrl
        ? '<a class="interstitial-cta" data-ad-click="sponsor_click" data-ad-label="' . e(monetize_interstitial_label($c)) . '" href="' . e($c['interstitial_url']) . '" rel="sponsored nofollow noopener" target="_blank">' . e($c['interstitial_cta']) . ' →</a>'
        : '';
    $brand = $c['interstitial_brand'] !== '' ? '<span class="interstitial-brand">' . e($c['interstitial_brand']) . '</span>' : '<span></span>';
    return '<div class="interstitial" data-interstitial data-delay="' . e((string) $c['interstitial_delay']) . '" data-freq="' . e($c['interstitial_freq']) . '" hidden>'
        . '<div class="interstitial-backdrop"></div>'
        . '<div class="interstitial-card" role="dialog" aria-modal="true" aria-label="赞助内容">'
        . '<button class="interstitial-close" type="button" data-interstitial-close hidden aria-label="关闭广告">关闭 ✕</button>'
        . '<span class="interstitial-timer" data-interstitial-timer aria-hidden="true"></span>'
        . '<span class="interstitial-tag">赞助 · Sponsored</span>'
        . $img
        . '<h3 class="interstitial-title">' . e($c['interstitial_title']) . '</h3>'
        . '<p class="interstitial-text">' . e($c['interstitial_text']) . '</p>'
        . '<div class="interstitial-foot">' . $brand . $cta . '</div>'
        . '</div></div>';
}

/** AdSense is "on" only when explicitly enabled AND a real publisher id is set. */
function adsense_enabled(): bool
{
    $c = monetize_config();
    return $c['adsense_enabled'] && strncmp($c['adsense_client'], 'ca-pub-', 7) === 0;
}

/**
 * Ads may load only on an article or newsletter issue that a person has reviewed.
 * AdSense forbids ads on pages without real content (login, sign-up, contact,
 * search, errors) and on automated content nobody checked.
 */
function adsense_page_allowed(string $path, bool $noindex): bool
{
    return !$noindex && http_response_code() === 200 && preg_match('#^(article|newsletter)/[^/]+$#', $path) === 1;
}

/** The loader script — only on pages adsense_page_allowed() accepts (see layout). */
function adsense_head_script(): string
{
    if (!adsense_enabled()) {
        return '';
    }
    $client = monetize_config()['adsense_client'];
    return '<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client='
        . e($client) . '" crossorigin="anonymous"></script>';
}

/**
 * Render an AdSense unit — ONLY from approved in-content slots (article body).
 * Always wrapped + labeled "广告 / Advertisement" for policy compliance. Returns
 * '' unless enabled and a slot id is configured, so ads never appear elsewhere.
 */
function adsense_slot_html(string $variant = 'article'): string
{
    if (!adsense_enabled()) {
        return '';
    }
    $c = monetize_config();
    $slot = $c['adsense_slot_article'];
    if ($slot === '') {
        return '';
    }
    return '<div class="ad-zone" data-ad-zone="' . e($variant) . '">'
        . '<span class="ad-zone-label">广告 · Advertisement</span>'
        . '<ins class="adsbygoogle" style="display:block" data-ad-client="' . e($c['adsense_client']) . '"'
        . ' data-ad-slot="' . e($slot) . '" data-ad-format="auto" data-full-width-responsive="true"></ins>'
        . '<script>(adsbygoogle = window.adsbygoogle || []).push({});</script>'
        . '</div>';
}

function monetize_affiliate_rules(): array
{
    static $cache = null;
    if ($cache === null) {
        $cfg = monetize_config();
        $cache = $cfg['affiliate_enabled'] ? $cfg['affiliate_rules'] : [];
    }
    return $cache;
}

function monetize_affiliate_max(): int
{
    static $max = null;
    if ($max === null) {
        $max = monetize_config()['affiliate_max'];
    }
    return $max;
}

/** Fresh state for one article render. */
function monetize_new_state(): array
{
    return ['used' => [], 'count' => 0];
}

/** True if any affiliate keyword appears in the body (to show top disclosure). */
function monetize_body_has_affiliate(array $paragraphs): bool
{
    $rules = monetize_affiliate_rules();
    if (!$rules) {
        return false;
    }
    $joined = implode("\n", array_map('strval', $paragraphs));
    foreach ($rules as $r) {
        if ($r['keyword'] !== '' && mb_strpos($joined, $r['keyword']) !== false) {
            return true;
        }
    }
    return false;
}

/**
 * Escape a paragraph and inject affiliate anchors on the FIRST occurrence of
 * each keyword (each keyword once per article, capped by affiliate_max).
 * $state is passed by reference across the body loop.
 */
function monetize_render_paragraph(string $paragraph, array &$state): string
{
    $html = e($paragraph);
    $rules = monetize_affiliate_rules();
    if (!$rules) {
        return $html;
    }
    $max = monetize_affiliate_max();
    foreach ($rules as $r) {
        if ($state['count'] >= $max) {
            break;
        }
        $kw = $r['keyword'];
        if ($kw === '' || isset($state['used'][$kw])) {
            continue;
        }
        $needle = e($kw);
        $pos = mb_strpos($html, $needle);
        if ($pos === false) {
            continue;
        }
        $anchor = '<a href="' . e($r['url']) . '" rel="sponsored nofollow noopener" target="_blank" class="affiliate-link"'
            . ' data-ad-click="affiliate_click" data-ad-label="' . e($kw) . '"'
            . ' title="' . e($r['label'] !== '' ? $r['label'] : '合作推广链接') . '">'
            . $needle . '<span class="affiliate-mark" aria-hidden="true">↗</span></a>';
        $html = mb_substr($html, 0, $pos) . $anchor . mb_substr($html, $pos + mb_strlen($needle));
        $state['used'][$kw] = true;
        $state['count']++;
    }
    return $html;
}

function monetize_affiliate_disclosure(): string
{
    return monetize_config()['affiliate_disclosure'];
}

function monetize_sponsor_enabled(): bool
{
    $c = monetize_config();
    return $c['sponsor_enabled'] && $c['sponsor_name'] !== '' && $c['sponsor_blurb'] !== '';
}

function monetize_sponsor(): array
{
    return monetize_config();
}

/**
 * Sponsor slot HTML (used by article view + newsletter). $placement names the
 * email edition ('digest' / 'newsletter') in the click report.
 */
function monetize_sponsor_html(string $variant = 'article', string $placement = 'newsletter'): string
{
    if (!monetize_sponsor_enabled()) {
        return '';
    }
    $c = monetize_config();
    if ($variant === 'email') {
        $c['sponsor_url'] = monetize_tracked_url($c['sponsor_url'], $c['sponsor_name'], $placement);
        return monetize_sponsor_email_markup($c);
    }
    return monetize_sponsor_web_markup($c);
}

/** Placeholder sponsor for previews and the /advertise page. Never emailed. */
function monetize_sample_sponsor(): array
{
    return [
        'sponsor_label' => '赞助 · Sponsored',
        'sponsor_name' => '您的品牌名称',
        'sponsor_blurb' => '这里是一到两句话的介绍：您为谁解决什么问题，读者点进去能得到什么。',
        'sponsor_url' => canonical_url('advertise'),
        'sponsor_cta' => '了解更多',
    ];
}

function monetize_sponsor_email_markup(array $c): string
{
    $cta = filter_var($c['sponsor_url'], FILTER_VALIDATE_URL) !== false
        ? '<p style="margin:10px 0 0;"><a href="' . e($c['sponsor_url']) . '" style="color:#2554ff;font-weight:700;text-decoration:none;">' . e($c['sponsor_cta']) . ' →</a></p>'
        : '';
    return '<table cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 24px;border:1px solid #d8d0bd;background:#faf7ef;"><tr><td style="padding:14px 16px;">'
        . '<p style="margin:0 0 6px;font-size:12px;color:#7a5200;font-weight:700;">' . e($c['sponsor_label']) . '</p>'
        . '<p style="margin:0 0 4px;font-size:16px;font-weight:700;color:#0a0a0a;">' . e($c['sponsor_name']) . '</p>'
        . '<p style="margin:0;color:#444;font-size:14px;line-height:1.6;">' . e($c['sponsor_blurb']) . '</p>'
        . $cta . '</td></tr></table>';
}

function monetize_sponsor_web_markup(array $c, bool $track = true): string
{
    $data = $track ? ' data-ad-click="sponsor_click" data-ad-label="' . e($c['sponsor_name']) . '"' : '';
    $cta = filter_var($c['sponsor_url'], FILTER_VALIDATE_URL) !== false
        ? '<a class="sponsor-cta"' . $data . ' href="' . e($c['sponsor_url']) . '" rel="sponsored nofollow noopener" target="_blank">' . e($c['sponsor_cta']) . ' <span aria-hidden="true">→</span></a>'
        : '';
    return '<aside class="sponsor-slot" aria-label="赞助内容">'
        . '<span class="sponsor-tag">' . e($c['sponsor_label']) . '</span>'
        . '<div class="sponsor-body"><strong>' . e($c['sponsor_name']) . '</strong><p>' . e($c['sponsor_blurb']) . '</p></div>'
        . $cta
        . '</aside>';
}

/* ── Click tracking ─────────────────────────────────────────────────────────
 * Website: links stay direct; app.js reports the click to /api/analytics/event.
 * Email: no JS, so the link goes through /go. The target is signed, so /go can
 * never be used as an open redirect, and links in old emails keep pointing at
 * the sponsor who paid for that edition after the slot changes hands. */

/** Random per-site signing key, created on first use. '' when there is no DB. */
function monetize_link_secret(): string
{
    static $secret = null;
    if ($secret !== null) {
        return $secret;
    }
    $secret = pipeline_setting('ad_link_secret', '');
    if ($secret === '') {
        $new = bin2hex(random_bytes(32));
        $secret = set_pipeline_setting('ad_link_secret', $new) ? $new : '';
    }
    return $secret;
}

function monetize_link_signature(string $url, string $label, string $placement, string $secret): string
{
    return substr(hash_hmac('sha256', $url . "\n" . $label . "\n" . $placement, $secret), 0, 32);
}

/** Signed, counted link for emails. Falls back to the plain URL if unsignable. */
function monetize_tracked_url(string $url, string $label, string $placement): string
{
    $secret = monetize_link_secret();
    if ($secret === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return $url;
    }
    return site_base_url() . '/go?' . http_build_query([
        'u' => $url,
        'l' => $label,
        'p' => $placement,
        's' => monetize_link_signature($url, $label, $placement, $secret),
    ]);
}

/** Verified [url, label, placement] for a /go request, or null. */
function monetize_resolve_tracked_url(array $query): ?array
{
    $get = static fn (string $k): string => is_string($query[$k] ?? null) ? $query[$k] : '';
    [$url, $label, $placement, $sig] = [$get('u'), $get('l'), $get('p'), $get('s')];
    $secret = monetize_link_secret();
    if ($secret === '' || $sig === '' || !preg_match('#^https?://#i', $url)
        || !hash_equals(monetize_link_signature($url, $label, $placement, $secret), $sig)) {
        return null;
    }
    return ['url' => $url, 'label' => $label, 'placement' => $placement];
}

/** Only labels that are configured right now may be reported from the browser. */
function monetize_is_known_label(string $type, string $label): bool
{
    if ($label === '') {
        return false;
    }
    $c = monetize_config();
    if ($type === 'affiliate_click') {
        return in_array($label, array_column($c['affiliate_rules'], 'keyword'), true);
    }
    return in_array($label, [$c['sponsor_name'], monetize_interstitial_label($c)], true);
}

/** Ad clicks per link over the last 30 days, for /admin/monetization. */
function monetize_click_stats(): array
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return [];
    }
    ensure_analytics_table();
    try {
        return $pdo->query("SELECT event_type, source AS label, COUNT(*) AS d30,
                SUM(created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS d7,
                SUM(path LIKE 'email/%') AS email
            FROM analytics_events
            WHERE event_type IN ('affiliate_click', 'sponsor_click')
              AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY event_type, source
            ORDER BY d30 DESC, label ASC
            LIMIT 30")->fetchAll() ?: [];
    } catch (Throwable $exception) {
        return [];
    }
}

/**
 * Save affiliate + sponsor config into monetization_settings (separate from the
 * premium settings saver). Affiliate rules come in as one per line:
 *   keyword | https://aff.url | optional label
 */
function save_monetize_config(array $input): void
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return;
    }
    if (function_exists('ensure_monetization_schema')) {
        ensure_monetization_schema();
    }
    $rules = [];
    foreach (preg_split('/\R/u', (string) ($input['affiliate_rules'] ?? '')) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $parts = array_map('trim', explode('|', $line));
        $kw = $parts[0] ?? '';
        $url = $parts[1] ?? '';
        if ($kw !== '' && filter_var($url, FILTER_VALIDATE_URL)) {
            $rules[] = ['keyword' => $kw, 'url' => $url, 'label' => $parts[2] ?? ''];
        }
    }
    $values = [
        'affiliate_enabled' => !empty($input['affiliate_enabled']) ? '1' : '0',
        'affiliate_max' => (string) max(1, min(10, (int) ($input['affiliate_max'] ?? 3))),
        'affiliate_rules' => json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'affiliate_disclosure' => trim((string) ($input['affiliate_disclosure'] ?? '')),
        'sponsor_enabled' => !empty($input['sponsor_enabled']) ? '1' : '0',
        'sponsor_label' => trim((string) ($input['sponsor_label'] ?? '赞助 · Sponsored')),
        'sponsor_name' => trim((string) ($input['sponsor_name'] ?? '')),
        'sponsor_blurb' => trim((string) ($input['sponsor_blurb'] ?? '')),
        'sponsor_url' => trim((string) ($input['sponsor_url'] ?? '')),
        'sponsor_cta' => trim((string) ($input['sponsor_cta'] ?? '了解更多')) ?: '了解更多',
        'adsense_enabled' => !empty($input['adsense_enabled']) ? '1' : '0',
        'adsense_client' => trim((string) ($input['adsense_client'] ?? '')),
        'adsense_slot_article' => trim((string) ($input['adsense_slot_article'] ?? '')),
        'target_rpm' => (string) max(0.0, (float) ($input['target_rpm'] ?? 0)),
        'interstitial_enabled' => !empty($input['interstitial_enabled']) ? '1' : '0',
        'interstitial_delay' => (string) max(0, min(30, (int) ($input['interstitial_delay'] ?? 8))),
        'interstitial_freq' => in_array((string) ($input['interstitial_freq'] ?? 'session'), ['always', 'session', 'daily'], true) ? (string) $input['interstitial_freq'] : 'session',
        'interstitial_title' => trim((string) ($input['interstitial_title'] ?? '')),
        'interstitial_text' => trim((string) ($input['interstitial_text'] ?? '')),
        'interstitial_image' => trim((string) ($input['interstitial_image'] ?? '')),
        'interstitial_url' => trim((string) ($input['interstitial_url'] ?? '')),
        'interstitial_cta' => trim((string) ($input['interstitial_cta'] ?? '打开')) ?: '打开',
        'interstitial_brand' => trim((string) ($input['interstitial_brand'] ?? '')),
        'advertise_price_note' => trim((string) ($input['advertise_price_note'] ?? '')),
    ];
    try {
        $stmt = $pdo->prepare('INSERT INTO monetization_settings (setting_key, setting_value) VALUES (:k, :v)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        foreach ($values as $k => $v) {
            $stmt->execute(['k' => $k, 'v' => $v]);
        }
    } catch (Throwable $exception) {
    }
}

/** Re-flatten stored rules into the textarea format for the admin form. */
function monetize_rules_textarea(): string
{
    $lines = [];
    foreach (monetize_config()['affiliate_rules'] as $r) {
        $lines[] = $r['keyword'] . ' | ' . $r['url'] . ($r['label'] !== '' ? ' | ' . $r['label'] : '');
    }
    return implode("\n", $lines);
}
