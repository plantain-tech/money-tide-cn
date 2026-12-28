<?php

declare(strict_types=1);

/**
 * Online payment for the Chinese content service (/services), through Stripe's
 * own checkout page. Card numbers never touch this site.
 *
 * Setup: one key in config.php, 'payments' => ['stripe_secret_key' => 'rk_live_…'].
 *  · no key       → the page offers the free sample only
 *  · a test key   → only a signed-in editor sees the pay button
 *  · a live key   → open to customers
 *
 * Stripe normally reports payments by calling the site. The host's CDN can drop
 * calls from data-centre addresses, so this site asks Stripe instead: when the
 * customer returns, every hour from cron, and when the editor opens /admin/customers.
 */

const STRIPE_API_BASE = 'https://api.stripe.com';
const STRIPE_API_VERSION = '2026-12-16.endive';
const SERVICE_APP_TAG = 'moneytide_content'; // marks our payments if the Stripe account is shared

/** Monthly price in whole US dollars. Changing it never changes existing customers. */
function service_price(): int
{
    $price = (int) pipeline_setting('service_price', '50');
    return $price >= 1 && $price <= 9999 ? $price : 50;
}

function save_service_price(string $value): string
{
    $value = trim($value);
    if (!preg_match('/^\d{1,4}$/', $value) || (int) $value < 1) {
        return '价格要填 1 到 9999 的整数，没有保存。';
    }
    return set_pipeline_setting('service_price', (string) (int) $value)
        ? '已保存：每月 $' . (int) $value . '。网站上的价格已经更新，老客户仍按原价续费。'
        : '保存失败，请再试一次。';
}

function stripe_secret_key(): string
{
    $key = trim((string) app_config('payments.stripe_secret_key', ''));
    return preg_match('/^(?:sk|rk)_(?:test|live)_[A-Za-z0-9_]+$/', $key) ? $key : '';
}

/** 'off', 'test' or 'live'. */
function payments_mode(): string
{
    $key = stripe_secret_key();
    return $key === '' ? 'off' : (preg_match('/^.._live_/', $key) ? 'live' : 'test');
}

/** Can this visitor pay now? In test mode only a signed-in editor can. */
function payments_open(): bool
{
    $mode = payments_mode();
    return $mode === 'live' || ($mode === 'test' && current_user() !== null);
}

/** @return array{ok:bool,status:int,data:array,error:string} */
function stripe_request(string $method, string $path, array $params = []): array
{
    $fail = static fn (string $error, int $status = 0, array $data = []): array => ['ok' => false, 'status' => $status, 'data' => $data, 'error' => $error];
    $key = stripe_secret_key();
    if ($key === '') {
        return $fail('还没有填写 Stripe 密钥。');
    }
    if (!function_exists('curl_init')) {
        return $fail('服务器缺少 cURL。');
    }
    $url = STRIPE_API_BASE . '/v1/' . $path;
    $headers = ['Authorization: Bearer ' . $key, 'Stripe-Version: ' . STRIPE_API_VERSION];
    $options = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 20];
    if ($method === 'POST') {
        $headers[] = 'Idempotency-Key: ' . bin2hex(random_bytes(16));
        $options += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($params)];
    } elseif ($params) {
        $url .= '?' . http_build_query($params);
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, $options + [CURLOPT_HTTPHEADER => $headers]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($body)) {
        return $fail('连不上 Stripe，请稍后再试。');
    }
    $data = json_decode($body, true);
    if (!is_array($data)) {
        return $fail('Stripe 的回复无法读取。', $status);
    }
    if ($status < 200 || $status >= 300) {
        $detail = mb_substr((string) ($data['error']['message'] ?? ''), 0, 240, 'UTF-8');
        $text = match (true) {
            $status === 401 => 'Stripe 密钥不正确或已停用。',
            $status === 403 => 'Stripe 密钥的权限不够。',
            default => 'Stripe 拒绝了请求（' . $status . '）。',
        };
        return $fail(trim($text . ' ' . $detail), $status, $data);
    }
    return ['ok' => true, 'status' => $status, 'data' => $data, 'error' => ''];
}

function ensure_service_orders_schema(): bool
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
        $pdo->exec("CREATE TABLE IF NOT EXISTS service_orders (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            token CHAR(32) NOT NULL,
            session_id VARCHAR(190) NOT NULL,
            customer_id VARCHAR(80) NOT NULL DEFAULT '',
            subscription_id VARCHAR(80) NOT NULL DEFAULT '',
            live TINYINT NOT NULL DEFAULT 0,
            lang VARCHAR(5) NOT NULL DEFAULT 'zh',
            email VARCHAR(190) NOT NULL DEFAULT '',
            business VARCHAR(190) NOT NULL DEFAULT '',
            amount INT NOT NULL DEFAULT 0,
            currency VARCHAR(3) NOT NULL DEFAULT 'usd',
            status VARCHAR(24) NOT NULL DEFAULT 'pending',
            cancel_at_end TINYINT NOT NULL DEFAULT 0,
            paid_until DATETIME NULL,
            topics TEXT NULL,
            website VARCHAR(255) NOT NULL DEFAULT '',
            rules TEXT NULL,
            mail_sent TINYINT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uniq_order_session (session_id),
            UNIQUE KEY uniq_order_token (token)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        return $ensured = true;
    } catch (Throwable $exception) {
        return $ensured = false;
    }
}

/** Start Stripe's payment page. Returns ['ok', 'url'] or ['ok' => false, 'error']. */
function create_service_checkout(string $lang): array
{
    $en = $lang === 'en';
    // Never take money we could not record.
    if (!ensure_service_orders_schema()) {
        return ['ok' => false, 'error' => 'database'];
    }
    $price = service_price();
    $meta = ['app' => SERVICE_APP_TAG, 'lang' => $en ? 'en' : 'zh'];
    $result = stripe_request('POST', 'checkout/sessions', [
        'mode' => 'subscription',
        'locale' => $en ? 'en' : 'zh',
        'line_items' => [[
            'quantity' => 1,
            'price_data' => [
                'currency' => 'usd',
                'unit_amount' => $price * 100,
                'recurring' => ['interval' => 'month'],
                'product_data' => $en
                    ? ['name' => 'Money Tide: Chinese content', 'description' => '4 Chinese articles a month, each with a short social post.']
                    : ['name' => '钱潮中文内容服务', 'description' => '每月 4 篇中文文章，每篇配一段社交短文。'],
            ],
        ]],
        'custom_fields' => [[
            'key' => 'business',
            'type' => 'text',
            'label' => ['type' => 'custom', 'custom' => $en ? 'Business name' : '公司名称'],
            'text' => ['maximum_length' => 120],
        ]],
        'custom_text' => ['submit' => ['message' => $en
            ? 'Renews at $' . $price . ' every month until you cancel. Cancel online any time.'
            : '每月自动续费 $' . $price . '，直到您取消。随时可以在网上取消。']],
        'metadata' => $meta,
        'subscription_data' => ['metadata' => $meta],
        'success_url' => canonical_url('services/thanks') . '?session_id={CHECKOUT_SESSION_ID}',
        'cancel_url' => canonical_url($en ? 'services/en' : 'services') . '?back=1#price',
    ]);
    $target = (string) ($result['data']['url'] ?? '');
    if (!$result['ok'] || !preg_match('#^https?://#', $target)) {
        error_log('Stripe checkout: ' . $result['error']);
        return ['ok' => false, 'error' => $result['error']];
    }
    return ['ok' => true, 'url' => $target];
}

/** What the subscription says now: status, end of the paid month, cancelled or not. */
function service_subscription_facts(array $subscription): array
{
    $end = (int) ($subscription['items']['data'][0]['current_period_end'] ?? ($subscription['current_period_end'] ?? 0));
    return [
        'status' => mb_substr((string) ($subscription['status'] ?? 'pending'), 0, 24),
        'cancel_at_end' => !empty($subscription['cancel_at_period_end']) || !empty($subscription['cancel_at']) ? 1 : 0,
        'paid_until' => $end > 0 ? date('Y-m-d H:i:s', $end) : null,
    ];
}

/** Save a finished checkout. Safe to call many times; returns the order, or null if it isn't ours. */
function record_service_order(array $session): ?array
{
    if (($session['metadata']['app'] ?? '') !== SERVICE_APP_TAG || ($session['status'] ?? '') !== 'complete'
        || !ensure_service_orders_schema()) {
        return null;
    }
    $subscription = $session['subscription'] ?? '';
    $facts = is_array($subscription) ? service_subscription_facts($subscription) : ['status' => 'pending', 'cancel_at_end' => 0, 'paid_until' => null];
    // Some bank payments take days to clear: not a customer yet.
    if (($session['payment_status'] ?? '') === 'unpaid') {
        $facts['status'] = 'pending';
    }
    $business = '';
    foreach ((array) ($session['custom_fields'] ?? []) as $field) {
        if (($field['key'] ?? '') === 'business') {
            $business = trim((string) ($field['text']['value'] ?? ''));
        }
    }
    $customer = $session['customer'] ?? '';
    $sessionId = (string) $session['id'];
    try {
        db()->prepare('INSERT IGNORE INTO service_orders
            (token, session_id, customer_id, subscription_id, live, lang, email, business, amount, currency, created_at)
            VALUES (:token, :session_id, :customer_id, :subscription_id, :live, :lang, :email, :business, :amount, :currency, :created_at)')
            ->execute([
                'token' => bin2hex(random_bytes(16)),
                'session_id' => $sessionId,
                'customer_id' => (string) (is_array($customer) ? ($customer['id'] ?? '') : $customer),
                'subscription_id' => (string) (is_array($subscription) ? ($subscription['id'] ?? '') : $subscription),
                'live' => !empty($session['livemode']) ? 1 : 0,
                'lang' => ($session['metadata']['lang'] ?? '') === 'en' ? 'en' : 'zh',
                'email' => mb_substr((string) ($session['customer_details']['email'] ?? ''), 0, 190),
                'business' => mb_substr($business !== '' ? $business : (string) ($session['customer_details']['name'] ?? ''), 0, 190),
                'amount' => (int) ($session['amount_total'] ?? 0),
                'currency' => mb_substr((string) ($session['currency'] ?? 'usd'), 0, 3),
                'created_at' => date('Y-m-d H:i:s', (int) ($session['created'] ?? time())),
            ]);
        $order = service_order_by('session_id', $sessionId);
        if (!$order) {
            return null;
        }
        if (is_array($subscription)) {
            save_service_order_facts((int) $order['id'], $facts);
        }
        $order = service_order_by('session_id', $sessionId);
        send_service_order_mail($order);
        return $order;
    } catch (Throwable $exception) {
        error_log('Service order: ' . $exception->getMessage());
        return null;
    }
}

function save_service_order_facts(int $id, array $facts): void
{
    db()->prepare('UPDATE service_orders SET status = :status, cancel_at_end = :cancel_at_end, paid_until = :paid_until WHERE id = :id')
        ->execute($facts + ['id' => $id]);
}

function service_order_by(string $column, string $value): ?array
{
    if (!in_array($column, ['token', 'session_id'], true) || $value === '' || !ensure_service_orders_schema()) {
        return null;
    }
    try {
        $statement = db()->prepare("SELECT * FROM service_orders WHERE $column = :v LIMIT 1");
        $statement->execute(['v' => $value]);
        return $statement->fetch() ?: null;
    } catch (Throwable $exception) {
        return null;
    }
}

/** The customer comes back from Stripe with the checkout id. */
function finish_service_checkout(string $sessionId): ?array
{
    if (!preg_match('/^cs_(?:test|live)_[A-Za-z0-9]{8,150}$/', $sessionId)) {
        return null;
    }
    $result = stripe_request('GET', 'checkout/sessions/' . $sessionId, ['expand' => ['subscription']]);
    return $result['ok'] ? record_service_order($result['data']) : service_order_by('session_id', $sessionId);
}

/** Welcome mail to the customer, notice to the editor. Once per order; retried hourly if it fails. */
function send_service_order_mail(array $order): void
{
    if (!empty($order['mail_sent']) || !in_array($order['status'], ['active', 'trialing'], true) || $order['email'] === '') {
        return;
    }
    // Claim it first, so the return page and the hourly run can't both send.
    $claim = db()->prepare('UPDATE service_orders SET mail_sent = 1 WHERE id = :id AND mail_sent = 0');
    $claim->execute(['id' => $order['id']]);
    if ($claim->rowCount() < 1) {
        return;
    }
    $en = $order['lang'] === 'en';
    $money = '$' . number_format($order['amount'] / 100, $order['amount'] % 100 ? 2 : 0);
    $editor = review_mail_settings()['email'];
    $button = static fn (string $path, string $text): string => '<p><a href="' . e(canonical_url($path))
        . '" style="display:inline-block;background:#08070f;color:#fff;padding:13px 20px;text-decoration:none;font-weight:700">' . e($text) . '</a></p>';
    $open = '<div style="font-family:system-ui,sans-serif;max-width:560px;line-height:1.7;color:#08070f">';
    $path = 'services/order/' . $order['token'];
    $sent = send_email_via_provider(
        $order['email'],
        $en ? 'Your Money Tide order: tell us your topics' : '钱潮：已收到付款，请告诉我们文章主题',
        $open . ($en
            ? '<h2>Thank you. Your payment is complete.</h2><p>' . e($money) . ' a month, renewing until you cancel.</p><p>Next, tell us what your Chinese-speaking customers ask most. We start writing from there.</p>' . $button($path, 'Tell us your topics') . '<p style="color:#5d5c69;font-size:14px">Keep this email. The same link lets you change your card, download invoices or cancel. Don’t forward it.</p>'
            : '<h2>谢谢，付款已完成。</h2><p>每月 ' . e($money) . '，自动续费，直到您取消。</p><p>下一步，请告诉我们华人客户最常问什么，我们就从这里开始写。</p>' . $button($path, '填写文章主题') . '<p style="color:#5d5c69;font-size:14px">请保留这封邮件。以后换卡、下载发票或取消，都用这个链接。请不要转发给别人。</p>')
            . '</div>',
        $editor
    );
    if (empty($sent['ok'])) {
        db()->prepare('UPDATE service_orders SET mail_sent = 0 WHERE id = :id')->execute(['id' => $order['id']]);
        return;
    }
    if ($editor !== '') {
        send_email_via_provider($editor, ($order['live'] ? '' : '【测试】') . '新客户：' . ($order['business'] ?: $order['email']) . '，每月 ' . $money,
            $open . '<h2>' . ($order['live'] ? '有新客户付款了' : '测试付款成功') . '</h2><p>' . e($order['business']) . '<br>' . e($order['email']) . '<br>每月 ' . e($money) . '</p>' . $button('admin/customers', '查看客户') . '</div>', $order['email']);
    }
}

/**
 * Ask Stripe for new payments and for changes to existing ones.
 * @return array{ok:bool,message:string}
 */
function sync_service_orders(): array
{
    if (payments_mode() === 'off') {
        return ['ok' => false, 'message' => '网上收款：未开通。'];
    }
    if (!ensure_service_orders_schema()) {
        return ['ok' => false, 'message' => '网上收款：数据库暂时不可用。'];
    }
    $live = payments_mode() === 'live' ? 1 : 0;
    $marker = 'stripe_synced_' . $live;
    $started = time();
    // Two days of overlap: a checkout can be paid up to 24 hours after it was opened.
    $since = max(0, (int) pipeline_setting($marker, '0') - 2 * 86400);
    $new = 0;
    $after = '';
    for ($page = 0; $page < 20; $page++) {
        $result = stripe_request('GET', 'checkout/sessions', ['limit' => 100, 'status' => 'complete', 'expand' => ['data.subscription']]
            + ($since > 0 ? ['created' => ['gte' => $since]] : []) + ($after !== '' ? ['starting_after' => $after] : []));
        if (!$result['ok']) {
            return ['ok' => false, 'message' => '网上收款：' . $result['error']];
        }
        $rows = (array) ($result['data']['data'] ?? []);
        foreach ($rows as $session) {
            $known = service_order_by('session_id', (string) ($session['id'] ?? '')) !== null;
            if (record_service_order((array) $session) && !$known) {
                $new++;
            }
        }
        if (empty($result['data']['has_more']) || !$rows) {
            break;
        }
        $after = (string) end($rows)['id'];
    }
    // Renewals, failed cards and cancellations.
    $statement = db()->prepare("SELECT * FROM service_orders WHERE live = :live AND subscription_id <> '' AND status NOT IN ('canceled', 'incomplete_expired')");
    $statement->execute(['live' => $live]);
    $failed = 0;
    foreach ($statement->fetchAll() ?: [] as $order) {
        $result = stripe_request('GET', 'subscriptions/' . rawurlencode($order['subscription_id']));
        if (!$result['ok']) {
            $failed++;
            continue;
        }
        $facts = service_subscription_facts($result['data']);
        save_service_order_facts((int) $order['id'], $facts);
        send_service_order_mail($facts + $order);
    }
    if ($failed > 0) {
        return ['ok' => false, 'message' => '网上收款：有 ' . $failed . ' 位客户的状态没查到，下次再试。'];
    }
    set_pipeline_setting($marker, (string) $started);
    return ['ok' => true, 'message' => '网上收款：已核对' . ($live ? '' : '（测试模式）') . '，新客户 ' . $new . ' 位。'];
}

/** Stripe's own page for changing the card, invoices and cancelling. */
function service_billing_url(array $order): string
{
    if ($order['customer_id'] === '' || (int) $order['live'] !== (payments_mode() === 'live' ? 1 : 0)) {
        return '';
    }
    $setting = 'stripe_portal_' . (int) $order['live'];
    $config = pipeline_setting($setting, '');
    for ($try = 0; $try < 2; $try++) {
        if ($config === '') {
            $made = stripe_request('POST', 'billing_portal/configurations', ['features' => [
                'subscription_cancel' => ['enabled' => 'true', 'mode' => 'at_period_end'],
                'payment_method_update' => ['enabled' => 'true'],
                'invoice_history' => ['enabled' => 'true'],
            ]]);
            $config = (string) ($made['data']['id'] ?? '');
            if (!$made['ok'] || $config === '') {
                error_log('Stripe portal: ' . $made['error']);
                return '';
            }
            set_pipeline_setting($setting, $config);
        }
        $session = stripe_request('POST', 'billing_portal/sessions', [
            'customer' => $order['customer_id'],
            'configuration' => $config,
            'locale' => $order['lang'] === 'en' ? 'en' : 'zh',
            'return_url' => canonical_url('services/order/' . $order['token']),
        ]);
        if ($session['ok']) {
            return (string) ($session['data']['url'] ?? '');
        }
        $config = ''; // deleted in Stripe, or the account changed: make a new one, once
    }
    return '';
}

function save_service_brief(array $order, array $input): bool
{
    $text = static fn (string $key, int $max): string => is_string($input[$key] ?? null) ? mb_substr(trim($input[$key]), 0, $max, 'UTF-8') : '';
    $brief = ['topics' => $text('topics', 4000), 'website' => $text('website', 255), 'rules' => $text('rules', 2000)];
    if ($brief['topics'] === '') {
        return false;
    }
    try {
        db()->prepare('UPDATE service_orders SET topics = :topics, website = :website, rules = :rules WHERE id = :id')
            ->execute($brief + ['id' => $order['id']]);
    } catch (Throwable $exception) {
        return false;
    }
    $editor = review_mail_settings()['email'];
    if ($editor !== '' && $brief['topics'] !== (string) $order['topics']) {
        send_email_via_provider($editor, '客户填好了主题：' . ($order['business'] ?: $order['email']),
            '<div style="font-family:system-ui,sans-serif;max-width:560px;line-height:1.7"><h2>' . e($order['business'] ?: $order['email']) . '</h2><p style="white-space:pre-wrap">' . e($brief['topics']) . '</p>'
            . ($brief['website'] !== '' ? '<p>网站：' . e($brief['website']) . '</p>' : '') . ($brief['rules'] !== '' ? '<p>不能写：' . e($brief['rules']) . '</p>' : '')
            . '<p><a href="' . e(canonical_url('admin/customers')) . '">查看客户</a></p></div>', $order['email']);
    }
    return true;
}

function service_orders(): array
{
    if (!ensure_service_orders_schema()) {
        return [];
    }
    try {
        return db()->query('SELECT * FROM service_orders ORDER BY live DESC, created_at DESC, id DESC LIMIT 200')->fetchAll() ?: [];
    } catch (Throwable $exception) {
        return [];
    }
}

/** [label, tone] for a status. Tone: good, wait, bad, off. */
function service_order_state(array $order, bool $en = false): array
{
    $until = $order['paid_until'] ? date($en ? 'M j, Y' : 'Y年n月j日', strtotime((string) $order['paid_until'])) : '';
    return match (true) {
        in_array($order['status'], ['active', 'trialing'], true) && (int) $order['cancel_at_end'] === 1
            => [$en ? 'Cancelled, runs until ' . $until : '已取消，用到 ' . $until, 'off'],
        in_array($order['status'], ['active', 'trialing'], true)
            => [$en ? 'Active, renews ' . $until : '付款正常，' . $until . ' 续费', 'good'],
        in_array($order['status'], ['past_due', 'unpaid'], true) => [$en ? 'Card payment failed' : '续费扣款失败', 'bad'],
        in_array($order['status'], ['canceled', 'incomplete_expired'], true) => [$en ? 'Ended' : '已结束', 'off'],
        default => [$en ? 'Payment processing' : '付款处理中', 'wait'],
    };
}
