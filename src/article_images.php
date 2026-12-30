<?php

declare(strict_types=1);

/**
 * Article pictures + market signal (利好 / 中性 / 利空).
 *
 * Every article gets a headline picture drawn by FLUX.2 klein on Cloudflare
 * Workers AI (free plan: 10,000 neurons a day, about 104 per picture; the free
 * plan stops at the limit instead of charging). The scene to draw and the
 * signal come from the same AI request that writes the article, so neither
 * costs an extra request. Only older articles need a small batched one.
 *
 * config.php → 'images' => ['cloudflare_account_id' => '…', 'cloudflare_api_token' => '…']
 *
 * Until those are set, or when the daily allowance is used up, articles show a
 * drawing for their channel and are picked up again on a later run.
 */

const ARTICLE_IMAGE_MODEL = '@cf/black-forest-labs/flux-2-klein-4b';
const ARTICLE_IMAGE_MAX_ATTEMPTS = 3;
const ARTICLE_IMAGE_STYLE = 'Stylized open-world video game cover art illustration: hand-painted cel shading, confident dark ink outlines, '
    . 'crisp graphic shapes, glossy highlights, long shadows, strong depth, cinematic wide composition. '
    . 'No text, no letters, no numbers, no logos, no signage, no watermark. Scene: ';

/** Light and colour per picture, so a page full of cards never looks uniform. */
const ARTICLE_IMAGE_PALETTES = [
    'hot coral, magenta, teal and gold sunset light',
    'electric blue and violet night with neon reflections',
    'bright turquoise and peach morning light',
    'deep teal storm sky with amber light breaking through',
    'golden hour orange with long blue shadows',
    'pink dusk sky with cyan city lights',
];

/** Camera per picture. Seven views against six palettes: 42 pictures before a pairing returns. */
const ARTICLE_IMAGE_VIEWS = [
    'wide establishing shot from eye level',
    'dramatic low angle looking up',
    'high aerial view looking down',
    'close-up of the main object with the setting blurred behind it',
    'three-quarter view with strong foreground framing',
    'distant view across water or open ground',
    'view through a doorway, window or archway',
];

/** Drawings per channel in public/assets/img/art. */
const CHANNEL_ART_COUNT = 18;

/** Of the daily pictures, how many are kept for new articles while old ones catch up. */
const ARTICLE_IMAGE_RESERVE = 40;

function article_images_settings(): array
{
    $account = trim((string) app_config('images.cloudflare_account_id', ''));
    $token = trim((string) app_config('images.cloudflare_api_token', ''));
    $problems = [];
    if (!preg_match('/^[a-f0-9]{32}$/i', $account)) {
        $problems[] = 'images.cloudflare_account_id 未设置或格式不对';
    }
    if ($token === '') {
        $problems[] = 'images.cloudflare_api_token 未设置';
    }
    return [
        'account' => $account,
        'token' => $token,
        'daily_limit' => max(0, min(90, (int) app_config('images.daily_limit', 85))),
        'ready' => !$problems,
        'message' => implode('；', $problems),
    ];
}

/**
 * Where pictures are stored. Deploys re-clone the app folder, so this must be
 * outside it: next to config.php, or else beside the app folder.
 */
function article_media_dir(): string
{
    $dir = trim((string) app_config('images.dir', ''));
    if ($dir === '') {
        $configDir = (string) app_config('_config_dir', '');
        $app = realpath(APP_BASE_PATH) ?: APP_BASE_PATH;
        $base = realpath($configDir) ?: $configDir;
        $outside = $base !== '' && strncmp($base . DIRECTORY_SEPARATOR, $app . DIRECTORY_SEPARATOR, strlen($app) + 1) !== 0;
        $dir = ($outside ? $base : dirname($app)) . DIRECTORY_SEPARATOR . 'moneytide-media';
    }
    return rtrim($dir, '/\\');
}

function ensure_article_media_schema(): bool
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
        $pdo->exec('CREATE TABLE IF NOT EXISTS article_media (
            article_id INT UNSIGNED NOT NULL PRIMARY KEY,
            scene VARCHAR(600) NULL,
            mood TINYINT NULL,
            mood_reason VARCHAR(255) NULL,
            key_numbers TEXT NULL,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            last_error VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        return $ensured = true;
    } catch (Throwable $exception) {
        return $ensured = false;
    }
}

/* ── What the AI is asked for ─────────────────────────────────────────────── */

function article_media_prompt_rule(): string
{
    return article_scene_prompt_rule()
        . "Also return `market_signal`: exactly one of \"good\", \"neutral\" or \"bad\", judging whether the news itself is favourable for the "
        . "companies, market or economy it covers; use \"neutral\" when mixed or unclear. "
        . "Also return `signal_reason`: one plain Simplified-Chinese sentence (max 40 characters) saying why, based only on the facts in "
        . "the article, with no advice to buy or sell. ";
}

function article_scene_prompt_rule(): string
{
    return "Also return `image_scene`: ONE English sentence (max 45 words) describing an illustration for this story: "
        . "a concrete place with objects and scenery that tell the story at a glance. No people's faces or named people, no brand names, "
        . "no logos, no flags, no written words or numbers, nothing violent. For tragic or sensitive news use a calm symbolic scene. "
        . "Every scene must look different from the others, even for the same company or topic: choose a new place AND a new main object "
        . "taken from what is specific to this story, and avoid stock choices such as a glowing chip, server racks, a robot arm, a pile of coins or a skyline. "
        . recent_scenes_prompt();
}

/** The latest scenes, so the next one is not drawn again in another article. */
function recent_scenes_prompt(int $max = 16): string
{
    $scenes = [];
    try {
        $pdo = db();
        if ($pdo instanceof PDO && ensure_article_media_schema()) {
            // Drafts first: those from the same run are not published yet.
            foreach ($pdo->query('SELECT draft_payload FROM ai_drafts ORDER BY id DESC LIMIT 12')->fetchAll(PDO::FETCH_COLUMN) ?: [] as $json) {
                $payload = json_decode((string) $json, true);
                $scenes[] = article_scene_clean(is_array($payload) ? ($payload['image_scene'] ?? '') : '');
            }
            array_push($scenes, ...($pdo->query('SELECT scene FROM article_media WHERE scene IS NOT NULL ORDER BY article_id DESC LIMIT 16')->fetchAll(PDO::FETCH_COLUMN) ?: []));
        }
    } catch (Throwable $exception) {
    }
    $scenes = array_slice(array_unique(array_filter(array_map(
        static fn ($scene): string => implode(' ', array_slice(explode(' ', (string) $scene), 0, 14)),
        $scenes
    ))), 0, $max);
    return $scenes ? 'Already used recently, do not repeat or closely resemble: ' . implode(' | ', $scenes) . '. ' : '';
}

/** Extra for newly written articles only: the numbers strip needs the full text. */
function article_numbers_prompt_rule(): string
{
    return "Also return `key_numbers`: 0-4 objects {\"value\",\"label\"} with the most telling figures. Copy each value exactly as it "
        . "appears in your article body (e.g. 2500亿美元, 34%); label is Simplified Chinese, max 18 characters, saying what it measures. ";
}

/** Keep only figures that appear word for word in the article text. */
function article_numbers_clean($numbers, string $body): array
{
    $squash = static fn (string $text): string => (string) preg_replace('/\s+/u', '', $text);
    $haystack = $squash($body);
    $out = [];
    foreach (is_array($numbers) ? $numbers : [] as $row) {
        $value = is_array($row) && is_scalar($row['value'] ?? null) ? trim((string) $row['value']) : '';
        $label = is_array($row) && is_scalar($row['label'] ?? null) ? trim((string) $row['label']) : '';
        if ($value === '' || $label === '' || !preg_match('/\d/', $value) || mb_strlen($value, 'UTF-8') > 14 || isset($out[$value])
            || mb_strpos($haystack, $squash($value), 0, 'UTF-8') === false) {
            continue;
        }
        $out[$value] = ['value' => $value, 'label' => mb_substr($label, 0, 24, 'UTF-8')];
    }
    return array_slice(array_values($out), 0, 4);
}

function article_key_numbers(int $articleId): array
{
    if ($articleId <= 0 || !ensure_article_media_schema()) {
        return [];
    }
    try {
        $statement = db()->prepare('SELECT key_numbers FROM article_media WHERE article_id = :id');
        $statement->execute(['id' => $articleId]);
        $rows = json_decode((string) $statement->fetchColumn(), true);
        return is_array($rows) ? $rows : [];
    } catch (Throwable $exception) {
        return [];
    }
}

function article_mood_value($signal): ?int
{
    $map = ['good' => 1, 'neutral' => 0, 'bad' => -1, 'positive' => 1, 'negative' => -1, 'bullish' => 1, 'bearish' => -1, 'mixed' => 0,
        '利好' => 1, '中性' => 0, '利空' => -1];
    $signal = strtolower(trim(is_scalar($signal) ? (string) $signal : ''));
    return $map[$signal] ?? null;
}

function article_mood_label(?int $mood): string
{
    return $mood === null ? '' : ['-1' => '利空', '0' => '中性', '1' => '利好'][(string) $mood];
}

function article_scene_clean($scene): string
{
    $scene = trim((string) preg_replace('/\s+/u', ' ', is_scalar($scene) ? (string) $scene : ''));
    return mb_substr($scene, 0, 500, 'UTF-8');
}

/** Store the scene + signal that came with an article (from its AI payload). */
function save_article_media_note(int $articleId, array $payload, string $body = ''): void
{
    if ($articleId <= 0 || !ensure_article_media_schema()) {
        return;
    }
    $scene = article_scene_clean($payload['image_scene'] ?? '');
    $mood = article_mood_value($payload['market_signal'] ?? '');
    $reason = mb_substr(trim(is_scalar($payload['signal_reason'] ?? '') ? (string) ($payload['signal_reason'] ?? '') : ''), 0, 120, 'UTF-8');
    $numbers = $body !== '' ? article_numbers_clean($payload['key_numbers'] ?? [], $body) : [];
    if ($scene === '' && $mood === null) {
        return;
    }
    try {
        $pdo = db();
        $channel = $pdo->prepare('SELECT c.slug FROM articles a INNER JOIN categories c ON c.id = a.category_id WHERE a.id = :id');
        $channel->execute(['id' => $articleId]);
        if (is_life_channel((string) $channel->fetchColumn())) {
            $mood = null; // 利好 / 利空 is for market news
        }
        $exists = $pdo->prepare('SELECT 1 FROM article_media WHERE article_id = :id');
        $exists->execute(['id' => $articleId]);
        $sql = $exists->fetchColumn()
            ? 'UPDATE article_media SET scene = :scene, mood = :mood, mood_reason = :reason, key_numbers = :numbers WHERE article_id = :id'
            : 'INSERT INTO article_media (article_id, scene, mood, mood_reason, key_numbers) VALUES (:id, :scene, :mood, :reason, :numbers)';
        $pdo->prepare($sql)->execute([
            'id' => $articleId,
            'scene' => $scene !== '' ? $scene : null,
            'mood' => $mood,
            'reason' => $mood !== null && $reason !== '' ? $reason : null,
            'numbers' => $numbers ? json_encode($numbers, JSON_UNESCAPED_UNICODE) : null,
        ]);
    } catch (Throwable $exception) {
    }
}

/**
 * Scenes + signals for older articles that were written before this existed:
 * ten per request on the light (Flash-Lite) tier.
 */
function fill_article_media_notes(int $newest = 400, int $batch = 10): int
{
    if (!ensure_article_media_schema()
        || (function_exists('ai_usage_allowed') && !ai_usage_allowed())
        || (function_exists('gemini_all_exhausted') && gemini_all_exhausted())) {
        return 0;
    }
    try {
        $rows = db()->query("SELECT a.id, a.title, a.brief, m.article_id
            FROM (SELECT id, title, brief, published_at FROM articles WHERE status = 'published' ORDER BY published_at DESC, id DESC LIMIT " . max(1, $newest) . ") a
            LEFT JOIN article_media m ON m.article_id = a.id ORDER BY a.published_at DESC, a.id DESC")->fetchAll() ?: [];
    } catch (Throwable $exception) {
        return 0;
    }
    $todo = array_slice(array_values(array_filter($rows, static fn (array $row): bool => empty($row['article_id']))), 0, $batch);
    if (!$todo) {
        return 0;
    }
    $list = '';
    foreach ($todo as $row) {
        $list .= '[' . (int) $row['id'] . '] ' . $row['title'] . ' — ' . mb_substr((string) $row['brief'], 0, 160, 'UTF-8') . "\n";
    }
    $prompt = "Here are published Chinese financial news articles, each starting with its [id].\n" . $list . "\nFor every article: "
        . article_media_prompt_rule()
        . "\nReturn strict JSON only: {\"items\":[{\"id\":123,\"image_scene\":\"…\",\"market_signal\":\"good|neutral|bad\",\"signal_reason\":\"…\"}]}";
    if (function_exists('ai_task_tier')) {
        ai_task_tier('light');
    }
    $model = function_exists('ai_current_provider') && ai_current_provider() === 'gemini' ? 'gemini-flash-lite-latest' : (string) app_config('ai.model', 'gemma4:31b-cloud');
    [$raw, $error, $status] = ai_http_post('https://ollama.com/api/chat', [
        'model' => $model,
        'stream' => false,
        'format' => 'json',
        'messages' => [['role' => 'user', 'content' => $prompt]],
    ], (string) app_config('ai.ollama_api_key', ''), 90);
    $ok = $raw !== false && $status < 400;
    if (function_exists('log_ai_usage')) {
        log_ai_usage(ai_current_provider(), $model, 'article-media', strlen($prompt), $ok ? 'ok' : 'error', $ok ? '' : (string) $error);
    }
    if (!$ok) {
        return 0;
    }
    $reply = json_decode((string) $raw, true);
    $data = robust_json_decode((string) ($reply['message']['content'] ?? ''));
    $wanted = array_fill_keys(array_map(static fn (array $row): int => (int) $row['id'], $todo), true);
    $saved = 0;
    db_live();
    foreach ((array) ($data['items'] ?? []) as $item) {
        $id = is_array($item) ? (int) ($item['id'] ?? 0) : 0;
        if (isset($wanted[$id])) {
            save_article_media_note($id, $item);
            unset($wanted[$id]);
            $saved++;
        }
    }
    return $saved;
}

/* ── Drawing ──────────────────────────────────────────────────────────────── */

/** Read a setting straight from the database: pipeline_setting() caches per process. */
function article_images_state(string $key): string
{
    ensure_pipeline_schema();
    try {
        $statement = db()->prepare('SELECT setting_value FROM pipeline_settings WHERE setting_key = :k');
        $statement->execute(['k' => $key]);
        return (string) $statement->fetchColumn();
    } catch (Throwable $exception) {
        return '';
    }
}

/** Pictures made today; Cloudflare's allowance resets at 00:00 UTC. */
function article_images_used_today(): int
{
    $data = json_decode(article_images_state('article_images_day'), true);
    return is_array($data) && ($data['day'] ?? '') === gmdate('Y-m-d') ? (int) ($data['used'] ?? 0) : 0;
}

function article_images_count_use(?int $set = null): void
{
    set_pipeline_setting('article_images_day', json_encode([
        'day' => gmdate('Y-m-d'),
        'used' => $set ?? article_images_used_today() + 1,
    ]));
}

/** @return array{ok:bool,bytes?:string,error?:string,stop?:bool} stop = do not try more this run */
function cloudflare_draw(string $prompt, int $seed): array
{
    $settings = article_images_settings();
    if (!$settings['ready']) {
        return ['ok' => false, 'error' => $settings['message'], 'stop' => true];
    }
    $base = rtrim((string) app_config('images.endpoint', 'https://api.cloudflare.com/client/v4'), '/');
    $ch = curl_init($base . '/accounts/' . $settings['account'] . '/ai/run/' . ARTICLE_IMAGE_MODEL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $settings['token']],
        CURLOPT_POSTFIELDS => ['prompt' => $prompt, 'width' => '1024', 'height' => '576', 'seed' => (string) $seed], // array = multipart/form-data
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 45,
    ]);
    $raw = curl_exec($ch);
    $netError = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    $data = is_string($raw) ? json_decode($raw, true) : null;
    $image = is_array($data) ? (string) ($data['result']['image'] ?? '') : '';
    $bytes = $image !== '' ? base64_decode($image, true) : false;
    if ($status === 200 && is_string($bytes) && $bytes !== '') {
        return ['ok' => true, 'bytes' => $bytes];
    }
    $message = is_array($data) ? (string) ($data['errors'][0]['message'] ?? '') : '';
    $spent = $status === 429 || stripos($message, 'neurons') !== false;
    return [
        'ok' => false,
        'error' => mb_substr('Cloudflare HTTP ' . $status . ' ' . ($message !== '' ? $message : $netError), 0, 250, 'UTF-8'),
        // Out of allowance, bad key or service trouble: none is this article's fault.
        'stop' => $spent || in_array($status, [0, 401, 403, 404], true) || $status >= 500,
        'spent' => $spent && stripos($message, 'neurons') !== false,
    ];
}

/** Save as WebP plus a small copy for cards. Returns the public path or ''. */
function store_article_image(int $articleId, string $bytes): string
{
    $info = @getimagesizefromstring($bytes);
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!$info || !isset($types[$info['mime']])) {
        return '';
    }
    $dir = article_media_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return '';
    }
    $name = 'a' . $articleId . '-' . substr(sha1($bytes), 0, 8);
    $image = function_exists('imagewebp') ? @imagecreatefromstring($bytes) : false;
    if (!$image) {
        $file = $name . '.' . $types[$info['mime']];
        return @file_put_contents($dir . '/' . $file, $bytes) ? 'media/' . $file : '';
    }
    imagepalettetotruecolor($image);
    $small = imagescale($image, 640);
    // The small copy goes first: cards derive its address from the full one.
    $ok = $small && imagewebp($small, $dir . '/' . $name . '-s.webp', 78) && imagewebp($image, $dir . '/' . $name . '.webp', 82);
    return $ok ? 'media/' . $name . '.webp' : '';
}

function draw_article_image(int $articleId, string $scene): array
{
    if (article_images_used_today() >= article_images_settings()['daily_limit']) {
        return ['ok' => false, 'error' => '今日图片额度已用完', 'stop' => true];
    }
    $palette = ARTICLE_IMAGE_PALETTES[$articleId % count(ARTICLE_IMAGE_PALETTES)];
    $view = ARTICLE_IMAGE_VIEWS[$articleId % count(ARTICLE_IMAGE_VIEWS)];
    $result = cloudflare_draw(ARTICLE_IMAGE_STYLE . rtrim($scene, '. ') . '. Camera: ' . $view . '. Colours: ' . $palette . '.', $articleId);
    db_live();
    if (!$result['ok']) {
        if (!empty($result['spent'])) {
            article_images_count_use(9999); // allowance gone: wait for the next UTC day
        }
        note_article_image_error($articleId, (string) $result['error'], empty($result['stop']));
        return $result;
    }
    article_images_count_use();
    $path = store_article_image($articleId, $result['bytes']);
    if ($path === '') {
        note_article_image_error($articleId, '图片无法保存到 ' . article_media_dir(), false);
        return ['ok' => false, 'error' => '图片无法保存到 ' . article_media_dir(), 'stop' => true];
    }
    try {
        // Never replace a picture an editor chose; leave updated_at alone.
        db()->prepare("UPDATE articles SET hero_image_path = :path, updated_at = updated_at
            WHERE id = :id AND (hero_image_path IS NULL OR hero_image_path = '')")->execute(['path' => $path, 'id' => $articleId]);
    } catch (Throwable $exception) {
        return ['ok' => false, 'error' => $exception->getMessage(), 'stop' => true];
    }
    return ['ok' => true, 'path' => $path];
}

function note_article_image_error(int $articleId, string $error, bool $countAttempt): void
{
    try {
        db()->prepare('UPDATE article_media SET last_error = :error' . ($countAttempt ? ', attempts = attempts + 1' : '') . ' WHERE article_id = :id')
            ->execute(['error' => mb_substr($error, 0, 250, 'UTF-8'), 'id' => $articleId]);
    } catch (Throwable $exception) {
    }
}

/** Seconds of drawing allowed while publishing (more in cron than in a browser). */
function draw_article_image_on_publish(int $articleId, array $payload): void
{
    static $spent = 0.0;
    $scene = article_scene_clean($payload['image_scene'] ?? '');
    if ($scene === '' || !article_images_settings()['ready'] || $spent > (PHP_SAPI === 'cli' ? 120 : 15)) {
        return; // the next scheduled run picks it up
    }
    $start = microtime(true);
    $result = draw_article_image($articleId, $scene);
    $spent += !empty($result['stop']) ? 9999 : microtime(true) - $start;
}

/**
 * Catch-up run for scheduled jobs: newest articles without a picture first.
 * @return array{made:int,noted:int,left:int,message:string}
 */
function run_article_images(int $max = 12, int $seconds = 100, int $newest = 400): array
{
    $out = ['made' => 0, 'noted' => 0, 'left' => 0, 'message' => ''];
    if (!ensure_article_media_schema()) {
        $out['message'] = '数据库未连接';
        return $out;
    }
    $lock = article_images_state('article_images_lock');
    if ($lock !== '' && time() - (int) $lock < 600) {
        $out['message'] = '另一个任务正在生成图片';
        return $out;
    }
    set_pipeline_setting('article_images_lock', (string) time());
    $start = microtime(true);
    try {
        $out['noted'] = fill_article_media_notes();
        $settings = article_images_settings();
        $recent = (string) db()->query("SELECT published_at FROM articles WHERE status = 'published' ORDER BY published_at DESC LIMIT 1 OFFSET 59")->fetchColumn();
        $rows = db()->query("SELECT a.id, a.published_at, m.scene FROM (
                SELECT id, hero_image_path, published_at FROM articles WHERE status = 'published' ORDER BY published_at DESC, id DESC LIMIT " . max(1, $newest) . "
            ) a INNER JOIN article_media m ON m.article_id = a.id
            WHERE (a.hero_image_path IS NULL OR a.hero_image_path = '') AND m.scene IS NOT NULL AND m.attempts < " . ARTICLE_IMAGE_MAX_ATTEMPTS . '
            ORDER BY a.published_at DESC, a.id DESC')->fetchAll() ?: [];
        $out['left'] = count($rows);
        if (!$settings['ready']) {
            $out['message'] = $rows ? $settings['message'] : '';
        } else {
            foreach (array_slice($rows, 0, $max) as $row) {
                if (microtime(true) - $start > $seconds) {
                    break;
                }
                if ((string) $row['published_at'] < $recent && article_images_used_today() >= $settings['daily_limit'] - ARTICLE_IMAGE_RESERVE) {
                    break; // older articles wait for tomorrow
                }
                $result = draw_article_image((int) $row['id'], (string) $row['scene']);
                if ($result['ok']) {
                    $out['made']++;
                    $out['left']--;
                } else {
                    $out['message'] = (string) $result['error'];
                    if (!empty($result['stop'])) {
                        break;
                    }
                }
            }
        }
    } catch (Throwable $exception) {
        $out['message'] = $exception->getMessage();
    }
    set_pipeline_setting('article_images_lock', '');
    return $out;
}

function article_images_report(array $r): string
{
    return '图片：新增 ' . $r['made'] . ' 张 · 待生成 ' . $r['left'] . ($r['noted'] ? ' · 补充说明 ' . $r['noted'] . ' 篇' : '')
        . ($r['message'] !== '' ? ' · ' . $r['message'] : '');
}

/* ── Serving ──────────────────────────────────────────────────────────────── */

function serve_article_media(string $file): void
{
    $types = ['webp' => 'image/webp', 'jpg' => 'image/jpeg', 'png' => 'image/png'];
    $path = article_media_dir() . '/' . $file;
    if (!preg_match('/^a\d+-[0-9a-f]{8}(-s)?\.(webp|jpg|png)$/', $file, $m) || !is_file($path)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        echo 'Not found';
        return;
    }
    // The name contains a hash of the content, so browsers can keep it for good. The host's own
    // copies last a day at most, so that a withdrawn picture really disappears.
    header_remove('Set-Cookie');
    header_remove('Pragma');
    header_remove('Expires');
    header('Content-Type: ' . $types[$m[2]]);
    header('Cache-Control: public, max-age=31536000, s-maxage=86400, immutable');
    header('Content-Length: ' . filesize($path));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        readfile($path);
    }
}

/** Channel drawing number $n (any integer; it wraps around). */
function channel_art_path(string $categorySlug, int $n = 0): string
{
    if (isset(LIFE_ART[$categorySlug])) {
        return 'assets/img/art/' . LIFE_ART[$categorySlug][abs($n) % count(LIFE_ART[$categorySlug])] . '.webp';
    }
    $slug = in_array($categorySlug, ['markets', 'business', 'tech', 'crypto', 'policy', 'world', 'wealth', 'global-china'], true) ? $categorySlug : 'world';
    return 'assets/img/art/' . $slug . '-' . (abs($n) % CHANNEL_ART_COUNT + 1) . '.webp';
}

/**
 * Drawing used until an article has its own picture. A channel's drawings are
 * dealt out in publishing order, so neighbouring stories never share one and an
 * article keeps the same drawing on every page.
 */
function article_art_path(int $articleId, string $categorySlug): string
{
    static $turn = null;
    if ($turn === null) {
        $turn = $count = [];
        try {
            $pdo = db();
            foreach ($pdo instanceof PDO ? ($pdo->query("SELECT id, category_id FROM articles WHERE status = 'published' ORDER BY published_at, id")->fetchAll() ?: []) : [] as $row) {
                $turn[(int) $row['id']] = $count[$row['category_id']] = ($count[$row['category_id']] ?? -1) + 1;
            }
        } catch (Throwable $exception) {
        }
    }
    return channel_art_path($categorySlug, $turn[$articleId] ?? $articleId);
}

/** Pictures already on this page; pass one to add it. */
function page_pictures(string $add = ''): array
{
    static $shown = [];
    if ($add !== '') {
        $shown[$add] = true;
    }
    return $shown;
}

/** The first of these pictures that is not on the page yet, else a channel drawing that is not. */
function unused_picture(array $pictures, string $categorySlug, int $start = 0): string
{
    for ($i = 0; $i < CHANNEL_ART_COUNT; $i++) {
        $pictures[] = canonical_url(channel_art_path($categorySlug, $start + $i));
    }
    foreach ($pictures as $picture) {
        if (!isset(page_pictures()[$picture])) {
            page_pictures($picture);
            return $picture;
        }
    }
    return $pictures[0];
}

/** Small version of a picture for cards; other addresses come back unchanged. */
function image_thumb(string $url): string
{
    return (string) preg_replace('#(/media/a\d+-[0-9a-f]{8}|/assets/img/art/[a-z-]+-\d+)\.webp$#', '$1-s.webp', $url);
}

/* ── Signals on the public site ───────────────────────────────────────────── */

/** mood + reason for an article id; the newest 300 are loaded in one query. */
function article_mood(int $articleId): array
{
    static $cache = null;
    $none = ['mood' => null, 'reason' => ''];
    if ($articleId <= 0 || !ensure_article_media_schema()) {
        return $none;
    }
    $read = static function (string $where) use (&$cache): void {
        try {
            foreach (db()->query('SELECT article_id, mood, mood_reason FROM article_media ' . $where)->fetchAll() ?: [] as $row) {
                $cache[(int) $row['article_id']] = [
                    'mood' => $row['mood'] === null ? null : (int) $row['mood'],
                    'reason' => (string) ($row['mood_reason'] ?? ''),
                ];
            }
        } catch (Throwable $exception) {
        }
    };
    if ($cache === null) {
        $cache = [];
        $read('ORDER BY article_id DESC LIMIT 300');
    }
    if (!isset($cache[$articleId])) {
        $cache[$articleId] = $none;
        $read('WHERE article_id = ' . $articleId);
    }
    return $cache[$articleId];
}

/** Marked articles from the last $hours, newest first. */
function signal_articles(int $hours = 24): array
{
    static $cache = [];
    if (isset($cache[$hours])) {
        return $cache[$hours];
    }
    $cache[$hours] = [];
    if (!ensure_article_media_schema()) {
        return [];
    }
    try {
        $statement = db()->prepare("SELECT a.id, a.slug, a.title, a.published_at, a.hero_image_path,
                c.slug AS category, c.name AS category_name, m.mood, m.mood_reason
            FROM articles a
            INNER JOIN article_media m ON m.article_id = a.id
            INNER JOIN categories c ON c.id = a.category_id
            WHERE a.status = 'published' AND m.mood IS NOT NULL AND a.published_at >= :since
            ORDER BY a.published_at DESC, a.id DESC LIMIT 300");
        $statement->execute(['since' => date('Y-m-d H:i:s', time() - $hours * 3600)]);
        foreach ($statement->fetchAll() ?: [] as $row) {
            $cache[$hours][] = [
                'id' => (int) $row['id'],
                'slug' => (string) $row['slug'],
                'title' => (string) $row['title'],
                'category' => (string) $row['category'],
                'category_name' => (string) $row['category_name'],
                'published_at_full' => (string) $row['published_at'],
                'hero_image' => article_media_url($row),
                'mood' => (int) $row['mood'],
                'reason' => (string) ($row['mood_reason'] ?? ''),
            ];
        }
    } catch (Throwable $exception) {
    }
    return $cache[$hours];
}

/** Editor correction of the mark: 1, 0, -1 or null (no mark). */
function set_article_mood(int $articleId, ?int $mood, string $reason): void
{
    if ($articleId <= 0 || !ensure_article_media_schema()) {
        return;
    }
    $reason = mb_substr(trim($reason), 0, 120, 'UTF-8');
    try {
        $pdo = db();
        $exists = $pdo->prepare('SELECT 1 FROM article_media WHERE article_id = :id');
        $exists->execute(['id' => $articleId]);
        if (!$exists->fetchColumn()) {
            if ($mood === null) {
                return; // leave the row out so the catch-up job still writes a scene
            }
            $pdo->prepare('INSERT INTO article_media (article_id) VALUES (:id)')->execute(['id' => $articleId]);
        }
        $pdo->prepare('UPDATE article_media SET mood = :mood, mood_reason = :reason WHERE article_id = :id')
            ->execute(['mood' => $mood, 'reason' => $reason !== '' ? $reason : null, 'id' => $articleId]);
    } catch (Throwable $exception) {
    }
}

/** Counts per channel: ['good' => n, 'bad' => n, 'channels' => [slug => [good, bad]]]. */
function signal_tally(int $hours = 24): array
{
    $tally = ['good' => 0, 'bad' => 0, 'channels' => []];
    foreach (signal_articles($hours) as $row) {
        $key = $row['mood'] > 0 ? 'good' : ($row['mood'] < 0 ? 'bad' : '');
        if ($key === '') {
            continue;
        }
        $tally['channels'][$row['category']] ??= ['good' => 0, 'bad' => 0];
        $tally['channels'][$row['category']][$key]++;
        $tally[$key]++;
    }
    return $tally;
}

/**
 * 今日市场情绪, 0–100, from numbers readers can see on the page:
 * the four stock indexes' moves, the VIX, and today's good/bad news.
 * Null when there is no market data, so nothing is ever made up.
 *
 * parts: how many points each of the three moved the score from 50.
 * facts: the real numbers behind the points, as [text, move, colour class, text].
 * state: live (last trade under 3 minutes old) | late (trading, but the source is behind) | closed.
 */
function market_mood(?array $market = null): ?array
{
    static $page = false;
    if ($market === null) {
        return $page !== false ? $page : ($page = market_mood(market_snapshot(false)));
    }
    $number = static function ($value): ?float {
        $value = str_replace([',', '%', '+', '−'], ['', '', '', '-'], trim((string) $value));
        return is_numeric($value) ? (float) $value : null;
    };
    $moves = [];
    $newest = $trading = 0;
    foreach (['sp500', 'nasdaq', 'dow', 'hsi'] as $key) {
        $pct = $number($market[$key]['pct'] ?? '');
        if ($pct !== null && $number($market[$key]['price'] ?? '') !== null) {
            $moves[] = $pct;
            $time = (int) ($market[$key]['time'] ?? 0);
            $newest = max($newest, $time);
            $trading = empty($market[$key]['closed']) ? max($trading, $time) : $trading;
        }
    }
    if (count($moves) < 2) {
        return null;
    }
    $clamp = static fn (float $value, float $max): float => max(-$max, min($max, $value));
    $arrow = static fn (float $pct): string => (round($pct, 2) > 0 ? '▲' : (round($pct, 2) < 0 ? '▼' : '')) . sprintf('%.2f%%', abs($pct));
    $average = array_sum($moves) / count($moves);
    $parts = ['index' => $clamp($average * 15, 25)];
    $facts = ['index' => ['平均', $arrow($average), round($average, 2) <=> 0.0, '']];
    // VIX measures fear, so a high or rising VIX takes points away: its level against 20, then today's move.
    $vix = $number($market['vix']['price'] ?? '');
    if ($vix !== null) {
        $rise = $number($market['vix']['pct'] ?? '');
        $parts['vix'] = $clamp($clamp((20 - $vix) * 1.5, 15) - ($rise ?? 0) * 0.5, 15);
        $level = $vix < 15 ? '平静' : ($vix < 20 ? '偏平静' : ($vix < 25 ? '偏紧张' : ($vix < 30 ? '紧张' : '高度紧张')));
        $turn = $rise === null || abs($rise) < 1 ? '' : ($rise > 0 ? '，恐慌在升温' : '，恐慌在降温');
        $facts['vix'] = [number_format($vix, 2), $rise === null ? '' : $arrow($rise), 0.0 <=> round($rise ?? 0, 2), $level . $turn];
    }
    [$good, $bad] = signal_balance();
    if ($good + $bad >= 4) {
        $parts['news'] = ($good - $bad) / ($good + $bad) * 10;
        $facts['news'] = ['24 小时内利好 ' . $good . ' 条，利空 ' . $bad . ' 条', '', 0, ''];
    }
    $score = (int) round(max(0, min(100, 50 + array_sum($parts))));
    $label = $score < 25 ? '悲观' : ($score < 45 ? '谨慎' : ($score <= 55 ? '中性' : ($score < 75 ? '偏乐观' : '乐观')));
    $lag = time() - $trading;
    $state = $trading === 0 || $lag > 1800 ? 'closed' : ($lag <= 180 ? 'live' : 'late');
    return [
        'score' => $score,
        'label' => $label,
        'tone' => $score < 45 ? 'low' : ($score <= 55 ? 'mid' : 'high'),
        'parts' => array_map(static fn (float $part): float => round($part, 1), $parts),
        'facts' => array_map(static fn (array $f): array => [$f[0], $f[1], $f[2] > 0 ? 'is-up' : ($f[2] < 0 ? 'is-down' : ''), $f[3]], $facts),
        'state' => $state,
        'note' => ['live' => '实时', 'closed' => '休市中', 'late' => '盘中，约晚 ' . max(5, (int) round($lag / 300) * 5) . ' 分钟'][$state],
        'time' => $newest,
    ];
}

/** [good, bad] news counts of the last 24 hours. */
function signal_balance(): array
{
    $count = [1 => 0, -1 => 0];
    if (ensure_article_media_schema()) {
        try {
            $statement = db()->prepare("SELECT m.mood, COUNT(*) AS n FROM article_media m INNER JOIN articles a ON a.id = m.article_id
                WHERE a.status = 'published' AND m.mood <> 0 AND a.published_at >= :since GROUP BY m.mood");
            $statement->execute(['since' => date('Y-m-d H:i:s', time() - 86400)]);
            foreach ($statement->fetchAll() ?: [] as $row) {
                $count[(int) $row['mood']] = (int) $row['n'];
            }
        } catch (Throwable $exception) {
        }
    }
    return [$count[1], $count[-1]];
}
