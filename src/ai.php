<?php

declare(strict_types=1);

/**
 * Shared editorial rule injected into every AI content prompt: keep the original
 * English name in parentheses after the Chinese for proper nouns (people,
 * companies, places, buildings, products, organizations, etc.) on first mention.
 * e.g. 凯文·沃什 (Kevin Warsh)、苹果 (Apple)、蒂姆·库克 (Tim Cook)。
 */
function ai_proper_noun_rule(): string
{
    return "\n\n【硬性格式要求 · 专有名词中英对照（必须遵守）】"
        . "你输出的每一处人名、公司名、机构名、地名、建筑名、产品名、动物名等专有名词，"
        . "在首次出现时，中文译名后面【必须】紧跟一个英文圆括号，括号里写它的英文原名。"
        . "请严格照下面示例的格式输出：\n"
        . "  · 蒂姆·库克 (Tim Cook)\n"
        . "  · 苹果 (Apple)\n"
        . "  · 美联储 (Federal Reserve)\n"
        . "  · 黄仁勋 (Jensen Huang)\n"
        . "  · 英伟达 (Nvidia)\n"
        . "  · 凯文·沃什 (Kevin Warsh)\n"
        . "如果你只写了中文名而没有附上英文原名，就属于错误输出，必须修正。"
        . "同一个名词在同一段文字里重复出现时，只在第一次标注英文即可，之后可省略。"
        . "本身已是英文或数字缩写的词（如 GDP、ETF、iPhone、AI、IPO）保持原样，不要再加括号。"
        . "人名的英文必须照抄素材里的拼写；素材里没有英文原名的人，只写中文，绝不猜测。外国人第一次出现时写全名（名·姓）。"
        . "不要写股票代码，网站会自动加上。"
        . (function_exists('ai_number_fidelity_rule') ? ai_number_fidelity_rule() : '');
}

function editorial_bot_template_defaults(): array
{
    return [
        'markets' => ['name' => 'Markets Bot', 'prompt' => 'Focus on price action, macro data, rates, USD, risk appetite, and asset allocation impact.'],
        'business' => ['name' => 'Business Bot', 'prompt' => 'Focus on company strategy, business models, competition, management moves, and profitability.'],
        'tech' => ['name' => 'Tech Bot', 'prompt' => 'Focus on AI, semiconductors, platforms, cloud, product launches, and supply chains.'],
        'crypto' => ['name' => 'Crypto Bot', 'prompt' => 'Focus on BTC/ETH, regulation, exchanges, on-chain context, stablecoins, and risk.'],
        'policy' => ['name' => 'Policy Bot', 'prompt' => 'Focus on regulation, central banks, fiscal policy, trade, industrial policy, and market transmission.'],
        'world' => ['name' => 'World Bot', 'prompt' => 'Focus on global events, geopolitics, supply chains, FX, and cross-market impact.'],
        'wealth' => ['name' => 'Wealth Bot', 'prompt' => 'Focus on savings, funds, insurance, pensions, consumption, and household cash flow.'],
        'global-china' => ['name' => 'Global China Bot', 'prompt' => 'Focus on Chinese companies going global, cross-border commerce, EVs, brands, channels, compliance, and pricing power.'],
    ] + array_map(static fn (array $c): array => ['name' => $c['name'] . '编辑', 'prompt' => '美国和加拿大的实用指南：' . $c['for'] . '。'], LIFE_CHANNELS);
}

function editorial_bot_templates(): array
{
    $defaults = editorial_bot_template_defaults();
    ensure_ai_prompt_templates_table();
    $pdo = db();
    if ($pdo instanceof PDO) {
        try {
            $rows = $pdo->query('SELECT section_slug, name, prompt FROM ai_prompt_templates')->fetchAll();
            foreach ($rows as $row) {
                $slug = (string) $row['section_slug'];
                $defaults[$slug] = [
                    'name' => (string) ($row['name'] ?: $defaults[$slug]['name'] ?? $slug),
                    'prompt' => (string) ($row['prompt'] ?: $defaults[$slug]['prompt'] ?? ''),
                ];
            }
        } catch (Throwable $exception) {
        }
    }
    if (function_exists('ai_bot_profiles')) {
        foreach (ai_bot_profiles(true) as $slug => $bot) {
            $defaults[$slug] = [
                'name' => (string) $bot['name'],
                'prompt' => (string) $bot['prompt_template'],
            ];
        }
    }
    return $defaults;
}

function save_editorial_template(string $sectionSlug, string $name, string $prompt): array
{
    $sectionSlug = trim($sectionSlug);
    $name = trim($name);
    $prompt = trim($prompt);
    if ($sectionSlug === '' || $name === '' || $prompt === '') {
        return ['ok' => false, 'errors' => ['栏目、名称、提示词都不能为空。']];
    }
    ensure_ai_prompt_templates_table();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return ['ok' => false, 'errors' => ['数据库未连接。']];
    }
    try {
        $statement = $pdo->prepare('INSERT INTO ai_prompt_templates (section_slug, name, prompt)
            VALUES (:section_slug, :name, :prompt)
            ON DUPLICATE KEY UPDATE name = VALUES(name), prompt = VALUES(prompt)');
        $statement->execute([
            'section_slug' => $sectionSlug,
            'name' => $name,
            'prompt' => $prompt,
        ]);
        return ['ok' => true];
    } catch (Throwable $exception) {
        return ['ok' => false, 'errors' => ['保存失败：' . $exception->getMessage()]];
    }
}

function reset_editorial_template(string $sectionSlug): bool
{
    ensure_ai_prompt_templates_table();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return false;
    }
    try {
        $statement = $pdo->prepare('DELETE FROM ai_prompt_templates WHERE section_slug = :slug');
        return $statement->execute(['slug' => $sectionSlug]);
    } catch (Throwable $exception) {
        return false;
    }
}

function ai_draft_form_defaults(): array
{
    return [
        'section_slug' => 'markets',
        'topic_angle' => '',
        'target_reader' => 'Chinese-speaking readers who follow global markets',
        'urgency' => 'normal',
        'source_links' => '',
    ];
}

function ai_provider_status(): array
{
    $provider = (string) app_config('ai.provider', 'ollama_cloud');
    $model = (string) app_config('ai.model', 'gemma4:31b-cloud');

    if ($provider === 'ollama_cloud') {
        $ready = (string) app_config('ai.ollama_api_key', '') !== '';
        return [
            'provider' => $provider,
            'label' => 'Ollama Cloud',
            'model' => $model,
            'ready' => $ready,
            'message' => $ready ? 'Ollama Cloud is configured.' : 'OLLAMA_API_KEY is not configured.',
        ];
    }

    if ($provider === 'gemini') {
        $ready = trim((string) app_config('ai.gemini_api_key', '')) !== '';
        return [
            'provider' => $provider,
            'label' => 'Google Gemini',
            'model' => gemini_model(),
            'ready' => $ready,
            'message' => $ready ? 'Gemini is configured.' : 'GEMINI_API_KEY is not configured (config.php → ai.gemini_api_key).',
        ];
    }

    if ($provider === 'openai') {
        $ready = (string) app_config('ai.api_key', '') !== '';
        return [
            'provider' => $provider,
            'label' => 'OpenAI',
            'model' => $model,
            'ready' => $ready,
            'message' => $ready ? 'OpenAI is configured.' : 'OPENAI_API_KEY is not configured.',
        ];
    }

    return [
        'provider' => $provider,
        'label' => $provider,
        'model' => $model,
        'ready' => false,
        'message' => 'Unknown AI provider: ' . $provider,
    ];
}

function ai_drafts(array $filters = []): array
{
    ensure_ai_drafts_table();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return [];
    }

    $sql = 'SELECT id, section_slug, prompt_name, status, source_links, draft_payload, created_at FROM ai_drafts WHERE 1 = 1';
    $params = [];
    if (!empty($filters['status'])) {
        if (is_array($filters['status'])) {
            $placeholders = [];
            foreach (array_values($filters['status']) as $i => $val) {
                $key = 's' . $i;
                $placeholders[] = ':' . $key;
                $params[$key] = (string) $val;
            }
            $sql .= ' AND status IN (' . implode(',', $placeholders) . ')';
        } else {
            $sql .= ' AND status = :status';
            $params['status'] = $filters['status'];
        }
    }
    if (!empty($filters['section_slug'])) {
        $sql .= ' AND section_slug = :section_slug';
        $params['section_slug'] = $filters['section_slug'];
    }
    $sql .= ' ORDER BY created_at DESC, id DESC LIMIT 100';

    try {
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        return array_map('hydrate_ai_draft', $statement->fetchAll());
    } catch (Throwable $exception) {
        return [];
    }
}

function ai_draft_by_id(int $id): ?array
{
    ensure_ai_drafts_table();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return null;
    }

    try {
        $statement = $pdo->prepare('SELECT id, section_slug, prompt_name, status, source_links, draft_payload, created_at FROM ai_drafts WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);
        $draft = $statement->fetch();
        return $draft ? hydrate_ai_draft($draft) : null;
    } catch (Throwable $exception) {
        return null;
    }
}

function hydrate_ai_draft(array $draft): array
{
    $draft['source_links'] = json_decode((string) ($draft['source_links'] ?? '[]'), true) ?: [];
    $draft['draft_payload'] = json_decode((string) ($draft['draft_payload'] ?? '{}'), true) ?: [];
    return $draft;
}

function generate_ai_draft(array $input): array
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return ['ok' => false, 'errors' => ['Database is not connected.']];
    }

    $form = array_replace(ai_draft_form_defaults(), $input);
    $sources = normalize_source_links((string) $form['source_links']);
    $templates = editorial_bot_templates();
    $sectionSlug = (string) $form['section_slug'];
    $errors = [];

    if (!isset($templates[$sectionSlug])) {
        $errors[] = 'Choose a valid section.';
    }
    if (trim((string) $form['topic_angle']) === '') {
        $errors[] = 'Topic angle is required.';
    }
    if (!$sources) {
        $errors[] = 'At least one source link is required.';
    }
    if ($errors) {
        return ['ok' => false, 'errors' => $errors, 'form' => $form];
    }

    $provider = ai_provider_status();
    if (!$provider['ready']) {
        return ['ok' => false, 'errors' => [$provider['message']], 'form' => $form];
    }
    if (!ai_usage_allowed()) {
        return ['ok' => false, 'errors' => ['Daily AI draft limit reached. Try tomorrow or raise AI_DAILY_LIMIT.'], 'form' => $form];
    }

    $template = $templates[$sectionSlug];
    $prompt = build_ai_draft_prompt($form, $sources, $template);
    ai_task_tier('heavy');
    $guide = in_life_group($sectionSlug);
    $response = call_ai_draft_api($prompt, $guide);
    log_ai_usage($provider['provider'], $provider['model'], $sectionSlug, strlen($prompt), $response['ok'] ? 'ok' : 'error', $response['ok'] ? '' : $response['message']);
    if (!$response['ok']) {
        return ['ok' => false, 'errors' => [$response['message']], 'form' => $form];
    }

    if ($guide) {
        $response['payload'] = life_payload($response['payload'], (string) ($form['material'] ?? $form['topic_angle']));
    }
    $draftId = save_ai_draft_record($sectionSlug, $template['name'], $sources, $response['payload']);
    if ($draftId <= 0) {
        $saveError = last_ai_draft_save_error();
        return ['ok' => false, 'errors' => ['AI draft was generated, but the database save failed. ' . ($saveError !== '' ? $saveError : 'Please try once more; if it repeats, check the AI usage log for the save error.')], 'form' => $form];
    }

    return ['ok' => true, 'id' => $draftId];
}

function normalize_source_links(string $value): array
{
    $lines = preg_split('/\R+/u', trim($value)) ?: [];
    $links = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line !== '' && filter_var($line, FILTER_VALIDATE_URL)) {
            $links[] = $line;
        }
    }
    return array_values(array_unique($links));
}

function build_ai_draft_prompt(array $form, array $sources, array $template): string
{
    if (in_life_group((string) $form['section_slug'])) {
        return life_draft_prompt($form, $sources);
    }
    $trendHint = function_exists('trend_hint_for_prompt') ? trend_hint_for_prompt() : '';
    $trendBlock = $trendHint !== ''
        ? "Trending across mainstream coverage in the last 2 weeks: {$trendHint}.\n"
        : '';

    return "You are {$template['name']} for Money Tide, a Chinese financial news product.\n"
        . "Section mission: {$template['prompt']}\n"
        . "Topic angle: {$form['topic_angle']}\n"
        . "Target reader: {$form['target_reader']}\n"
        . "Urgency: {$form['urgency']}\n"
        . "Source links:\n- " . implode("\n- ", $sources) . "\n\n"
        . $trendBlock
        . "Write in Simplified Chinese. Do not invent facts, numbers, quotes, or source details. "
        . "Keep editor verification reminders, source concerns, and risk notes in source_notes or risk_notes only. "
        . "Do not add editor notes, AI-assisted labels, or disclaimers at the end of the article body. "
        . "Never mention the material you were given (no 「素材」, no 「（注：…）」) in any reader-facing field, and leave no "
        . "untranslated English words except names, tickers and common abbreviations. "
        . "Also return `tags`: 3-6 short topic tags for this article, no duplicates. Use the common ENGLISH "
        . "name for proper nouns (e.g. Apple, Nvidia, Bitcoin, Fed) and concise Simplified Chinese for themes "
        . "(e.g. 人工智能, 关税, 财报). Tags must be specific to THIS article; only lean into the trending "
        . "topics above when genuinely relevant. "
        . "Also return `image_alt`: ONE concise Simplified-Chinese sentence (≤ 100 characters) that works as the "
        . "hero image's alt text for accessibility and SEO — describe the most likely visual subject/scene of "
        . "this story (people, place, product, chart). Do not start with 「图」「图片」「配图」, do not wrap it in "
        . "quotes, and do not just repeat the title verbatim. "
        . article_media_prompt_rule()
        . article_numbers_prompt_rule()
        . "Return fields that can become a CMS article draft."
        . ai_proper_noun_rule();
}

function call_ai_draft_api(string $prompt, bool $guide = false): array
{
    $provider = (string) app_config('ai.provider', 'ollama_cloud');
    if ($provider !== 'openai') {
        return call_ollama_cloud_draft_api($prompt, $guide);
    }
    return call_openai_draft_api($prompt, (string) app_config('ai.api_key', ''));
}

function call_ollama_cloud_draft_api(string $prompt, bool $guide = false): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'message' => 'Server cURL is not enabled.'];
    }

    $apiKey = (string) app_config('ai.ollama_api_key', '');
    $model = (string) app_config('ai.model', 'gemma4:31b-cloud');
    $jsonInstruction = "\n\nReturn strict JSON only. No Markdown. Required keys: title, dek, brief, why_it_matters, body, body_outline, social_headline, newsletter_blurb, source_notes, risk_notes, tags, image_alt, image_scene, market_signal, signal_reason, key_numbers, disclaimer. body, body_outline, source_notes, risk_notes, and tags must be arrays of strings (tags: 3-6 short, de-duplicated topic tags). image_alt must be a single short Simplified-Chinese string describing the hero image.";
    if ($guide) {
        $jsonInstruction = str_replace('market_signal, signal_reason,', 'guide_region, guide_who, guide_steps, guide_deadline, guide_deadline_label,', $jsonInstruction)
            . ' guide_steps must be an array of strings.';
    }
    $payload = [
        'model' => $model,
        'stream' => false,
        'format' => 'json',
        'messages' => [
            ['role' => 'system', 'content' => 'You are a careful Chinese financial news editorial assistant. Return strict JSON only.'],
            ['role' => 'user', 'content' => $prompt . $jsonInstruction],
        ],
    ];

    [$raw, $error, $status] = ai_http_post('https://ollama.com/api/chat', $payload, $apiKey, 90);

    if ($raw === false || $status >= 400) {
        return ['ok' => false, 'message' => 'AI 没有回应：' . ($error ?: 'HTTP ' . $status)];
    }

    $decoded = json_decode((string) $raw, true);
    $content = (string) ($decoded['message']['content'] ?? '');
    $draft = robust_json_decode($content);
    if (!is_array($draft)) {
        return ['ok' => false, 'message' => 'Ollama Cloud returned invalid JSON. Raw: ' . substr($content, 0, 200)];
    }

    return ['ok' => true, 'payload' => normalize_ai_payload($draft)];
}

function call_openai_draft_api(string $prompt, string $apiKey): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'message' => 'Server cURL is not enabled.'];
    }

    $model = (string) app_config('ai.model', 'gpt-4.1-mini');
    $payload = [
        'model' => $model,
        'input' => $prompt,
        'text' => [
            'format' => [
                'type' => 'json_schema',
                'name' => 'money_tide_ai_draft',
                'strict' => true,
                'schema' => ai_draft_json_schema(),
            ],
        ],
    ];

    [$raw, $error, $status] = ai_http_post('https://api.openai.com/v1/responses', $payload, $apiKey, 60);

    if ($raw === false || $status >= 400) {
        return ['ok' => false, 'message' => 'OpenAI API failed: ' . ($error ?: 'HTTP ' . $status)];
    }

    $decoded = json_decode((string) $raw, true);
    $text = extract_response_text(is_array($decoded) ? $decoded : []);
    $draft = robust_json_decode($text);
    if (!is_array($draft)) {
        return ['ok' => false, 'message' => 'OpenAI returned invalid JSON. Raw: ' . substr($text, 0, 200)];
    }

    return ['ok' => true, 'payload' => normalize_ai_payload($draft)];
}

function normalize_ai_payload(array $draft): array
{
    $defaults = [
        'title' => '',
        'dek' => '',
        'brief' => '',
        'why_it_matters' => '',
        'body' => [],
        'body_outline' => [],
        'social_headline' => '',
        'newsletter_blurb' => '',
        'source_notes' => [],
        'risk_notes' => [],
        'tags' => [],
        'disclaimer' => 'This is for information only and is not investment advice.',
    ];
    $draft = array_replace($defaults, $draft);
    foreach (['body', 'body_outline', 'source_notes', 'risk_notes', 'tags'] as $field) {
        if (!is_array($draft[$field])) {
            $draft[$field] = [(string) $draft[$field]];
        }
    }
    return $draft;
}

function ai_draft_json_schema(): array
{
    return [
        'type' => 'object',
        'additionalProperties' => false,
        'required' => ['title', 'dek', 'brief', 'why_it_matters', 'body', 'body_outline', 'social_headline', 'newsletter_blurb', 'source_notes', 'risk_notes', 'tags', 'image_scene', 'market_signal', 'signal_reason', 'key_numbers', 'disclaimer'],
        'properties' => [
            'title' => ['type' => 'string'],
            'dek' => ['type' => 'string'],
            'brief' => ['type' => 'string'],
            'why_it_matters' => ['type' => 'string'],
            'body' => ['type' => 'array', 'items' => ['type' => 'string']],
            'body_outline' => ['type' => 'array', 'items' => ['type' => 'string']],
            'social_headline' => ['type' => 'string'],
            'newsletter_blurb' => ['type' => 'string'],
            'source_notes' => ['type' => 'array', 'items' => ['type' => 'string']],
            'risk_notes' => ['type' => 'array', 'items' => ['type' => 'string']],
            'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
            'image_scene' => ['type' => 'string'],
            'market_signal' => ['type' => 'string', 'enum' => ['good', 'neutral', 'bad']],
            'signal_reason' => ['type' => 'string'],
            'key_numbers' => ['type' => 'array', 'items' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['value', 'label'],
                'properties' => ['value' => ['type' => 'string'], 'label' => ['type' => 'string']],
            ]],
            'disclaimer' => ['type' => 'string'],
        ],
    ];
}

/**
 * Gemini support (Dec 2026: Ollama Cloud ended free usage → HTTP 402).
 * Every AI call site builds an Ollama-style chat payload and posts it via
 * ai_http_post(). When ai.provider = 'gemini', that payload is translated to
 * Google's generateContent API and the reply is wrapped back into Ollama's
 * {"message":{"content":…}} shape, so no call site needs Gemini-specific code.
 *
 * config.php → 'ai' => ['provider' => 'gemini', 'gemini_api_key' => '…',
 *                       'gemini_model' => a model to try before GEMINI_MODELS (optional)]
 */
function ai_current_provider(): string
{
    return (string) app_config('ai.provider', 'ollama_cloud');
}

/**
 * Every Gemini model with a free tier, strongest first. Each has its own free
 * daily allowance: when one is used up, the next takes over, and all start again
 * at midnight Pacific. '-latest' names follow Google's newest Flash by themselves;
 * a new family (as Helium was) has to be added here.
 */
const GEMINI_MODELS = [
    'gemini-helium' => 'Gemini Helium',
    'gemini-4-hydrogen' => 'Gemini 4 Hydrogen',
    'gemini-3.8-flash' => 'Gemini 3.8 Flash',
    'gemini-flash-latest' => 'Gemini Flash 最新版',
    'gemini-3.6-flash' => 'Gemini 3.6 Flash',
    'gemini-3-flash-preview' => 'Gemini 3 Flash',
    'gemini-flash-lite-latest' => 'Gemini Flash-Lite 最新版',
    'gemini-3.1-flash-lite' => 'Gemini 3.1 Flash-Lite',
    'gemini-2.5-flash-lite' => 'Gemini 2.5 Flash-Lite',
];

/** The order to try models in. Small jobs (captions, title ideas) start on Flash-Lite, to save the strong ones for articles. */
function gemini_order(string $tier = 'heavy', bool $web = false): array
{
    $all = array_keys(GEMINI_MODELS);
    $own = trim((string) app_config('ai.gemini_model', ''));
    if ($own !== '' && !in_array($own, $all, true)) {
        array_unshift($all, $own);
    }
    $isLite = static fn (string $m): bool => str_contains($m, 'lite');
    if ($tier === 'light') {
        return array_merge(array_values(array_filter($all, $isLite)), array_reverse(array_values(array_filter($all, static fn (string $m): bool => !$isLite($m)))));
    }
    // A page waits for its answer, and the web server gives up after about a minute: too short for these two.
    return $web ? array_values(array_filter($all, static fn (string $m): bool => !gemini_is_slow($m))) : $all;
}

function gemini_is_slow(string $model): bool
{
    return (bool) preg_match('/^gemini-(?:helium|4)/', $model);
}

/** The model the next article goes to: the strongest with free requests left. */
function gemini_model(): string
{
    $order = gemini_order();
    return array_values(array_diff($order, array_keys(gemini_exhausted_models())))[0] ?? end($order);
}

/** What each model did today: ['models' => [name => [ok, busy, answered]], 'last' => [model, answered, at]]. */
function gemini_today(): array
{
    $data = json_decode((string) pipeline_setting('gemini_today', ''), true);
    $data = is_array($data) ? $data : [];
    if (($data['day'] ?? '') !== gemini_quota_day()) {
        $data = ['day' => gemini_quota_day(), 'models' => [], 'last' => $data['last'] ?? []];
    }
    return $data;
}

/** Record one reply ($answered = the version Google says replied), or that the model was too busy. */
function gemini_note(string $model, bool $ok, string $answered = ''): void
{
    db_live(); // the call may have outlasted the connection
    $data = gemini_today();
    $now = $data['models'][$model] ?? ['ok' => 0];
    if ($ok) {
        $now = ['ok' => (int) $now['ok'] + 1, 'answered' => $answered];
        $data['last'] = ['model' => $model, 'answered' => $answered, 'at' => time()];
    } else {
        $now['busy'] = time();
    }
    $data['models'][$model] = $now;
    set_pipeline_setting('gemini_today', (string) json_encode($data));
}

/** For the bar at the top of the admin: the model in use, the ones after it, and the last real answer. */
function ai_engine_state(): array
{
    $today = gemini_today();
    $out = gemini_exhausted_models();
    $current = gemini_model();
    $models = [];
    foreach (gemini_order() as $model) {
        if (($out[$model] ?? '') === 'missing') {
            continue; // Google does not offer it to this key
        }
        $did = $today['models'][$model] ?? [];
        $models[] = [
            'name' => GEMINI_MODELS[$model] ?? $model,
            'state' => isset($out[$model]) ? 'used' : ($model === $current ? 'now' : 'next'),
            'busy' => time() - (int) ($did['busy'] ?? 0) < 900,
            'count' => (int) ($did['ok'] ?? 0),
            'version' => str_ends_with($model, '-latest') ? (string) ($did['answered'] ?? '') : '',
        ];
    }
    $last = $today['last'];
    return [
        'current' => GEMINI_MODELS[$current] ?? $current,
        'all_used' => gemini_all_exhausted(),
        'backup' => str_contains($current, 'lite'),
        'models' => $models,
        'last' => $last ? ['version' => $last['answered'] !== '' ? $last['answered'] : $last['model'], 'at' => $last['at']] : null,
    ];
}

/** POST a chat payload. Returns [raw|false, errorText, httpStatus]. */
function ai_http_post(string $endpoint, array $payload, string $bearer, int $timeout = 90): array
{
    if (ai_current_provider() === 'gemini' && str_contains($endpoint, 'ollama.com/api/chat')) {
        $result = gemini_chat_as_ollama($payload, $timeout);
        ai_task_tier('heavy'); // tier is per-call: callers opt into 'light' right before calling
        return $result;
    }
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $bearer],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_TIMEOUT => $timeout,
    ]);
    $raw = curl_exec($ch);
    $error = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($status === 402) {
        $error = trim($error . ' 402 Payment Required — AI 服务商要求付费/额度已用完');
    }
    return [$raw, $error, $status];
}

/** 'heavy' (writing), 'judge' (picking and checking: the same models, thinking less) or 'light' (small jobs). */
function ai_task_tier(?string $set = null): string
{
    static $tier = 'heavy';
    if ($set !== null) {
        $tier = in_array($set, ['light', 'judge'], true) ? $set : 'heavy';
    }
    return $tier;
}

/** Google's free quota resets at midnight Pacific time. */
function gemini_quota_day(): string
{
    try {
        return (new DateTimeImmutable('now', new DateTimeZone('America/Los_Angeles')))->format('Y-m-d');
    } catch (Throwable $exception) {
        return gmdate('Y-m-d');
    }
}

/** Models not to call again today: 'used' = free requests gone, 'missing' = not offered to this key. @return array<string, string> */
function gemini_exhausted_models(): array
{
    if (!function_exists('pipeline_setting')) {
        return [];
    }
    $data = json_decode((string) pipeline_setting('gemini_exhausted', ''), true);
    if (!is_array($data) || ($data['day'] ?? '') !== gemini_quota_day()) {
        return [];
    }
    return array_fill_keys(array_map('strval', (array) ($data['models'] ?? [])), 'used') + array_fill_keys(array_map('strval', (array) ($data['missing'] ?? [])), 'missing');
}

/** When the free requests come back, on a Beijing clock: midnight Pacific. */
function gemini_reset_time(): string
{
    return (new DateTimeImmutable('tomorrow', new DateTimeZone('America/Los_Angeles')))->setTimezone(new DateTimeZone('Asia/Shanghai'))->format('H:i');
}

function gemini_mark_exhausted(string $model, string $why = 'used'): void
{
    if (!function_exists('set_pipeline_setting')) {
        return;
    }
    $out = [$model => $why] + gemini_exhausted_models();
    set_pipeline_setting('gemini_exhausted', json_encode(['day' => gemini_quota_day(), 'models' => array_keys($out, 'used', true), 'missing' => array_keys($out, 'missing', true)]));
}

/** True when every Gemini model we would try is out of daily quota. */
function gemini_all_exhausted(): bool
{
    if (ai_current_provider() !== 'gemini') {
        return false;
    }
    return !array_diff(gemini_order(), array_keys(gemini_exhausted_models()));
}

/**
 * Model test only: send the next calls to this one model, with no fallback to
 * others. Pass '' to go back to normal.
 */
function gemini_only(?string $model = null): string
{
    static $only = '';
    if ($model !== null) {
        $only = $model;
    }
    return $only;
}

/** What the last answer used: model version, tokens in, tokens out (thinking included). */
function gemini_last_answer(?array $set = null): array
{
    static $last = [];
    if ($set !== null) {
        $last = $set;
    }
    return $last;
}

/**
 * The newer models ignore temperature. Gemini 4 and Helium think hard unless told
 * otherwise, which takes minutes; on a page every model has to be quick.
 */
function gemini_request_body(array $body, string $model, string $tier, bool $thinking = true, bool $web = false): array
{
    if (preg_match('/^gemini-(?:helium|4|3\.[68])/', $model)) {
        unset($body['generationConfig']['temperature']);
        if ($thinking && ($web || gemini_is_slow($model))) {
            $body['generationConfig']['thinkingConfig'] = ['thinkingLevel' => $web || $tier !== 'heavy' ? 'low' : 'medium'];
        }
    }
    if (empty($body['generationConfig'])) {
        unset($body['generationConfig']);
    }
    return $body;
}

function gemini_chat_as_ollama(array $payload, int $timeout = 90): array
{
    gemini_last_answer([]);
    $key = trim((string) app_config('ai.gemini_api_key', ''));
    if ($key === '') {
        return [false, 'GEMINI_API_KEY 未配置（config.php → ai.gemini_api_key）', 0];
    }
    $system = [];
    $contents = [];
    foreach ((array) ($payload['messages'] ?? []) as $msg) {
        $role = (string) ($msg['role'] ?? 'user');
        $text = (string) ($msg['content'] ?? '');
        if ($role === 'system') {
            $system[] = $text;
            continue;
        }
        $contents[] = ['role' => $role === 'assistant' ? 'model' : 'user', 'parts' => [['text' => $text]]];
    }
    $body = ['contents' => $contents, 'generationConfig' => ['temperature' => 0.5]];
    if ($system) {
        $body['systemInstruction'] = ['parts' => [['text' => implode("\n\n", $system)]]];
    }
    if (($payload['format'] ?? '') === 'json') {
        $body['generationConfig']['responseMimeType'] = 'application/json';
    }
    // Free-tier strategy:
    //  · Start with the strongest model (gemini_order) and move down only when
    //    one cannot answer.
    //  · 429 per day: its free requests are gone until midnight Pacific. Saved, so
    //    later runs skip it. 404: not offered to this key; skipped for the day too.
    //  · Busy or too slow (429 per minute, 5xx, timeout): the next model takes this
    //    call; after two in a row the model rests for ten minutes.
    //  · The strong models allow 5 requests a minute, so theirs are spaced out.
    static $fails = [];
    static $restUntil = [];
    static $lastCallAt = [];
    static $noThinking = [];
    $web = PHP_SAPI !== 'cli';
    $tier = ai_task_tier();
    $only = gemini_only();
    $models = $only !== '' ? [$only] : gemini_order($tier, $web);
    $giveUpAt = microtime(true) + ($only !== '' ? 600 : ($web ? 55 : 330));
    $exhausted = gemini_exhausted_models();
    $tries = [];

    $raw = false;
    $error = '';
    $status = 0;
    $transient = false;
    foreach ([0, 10] as $round => $wait) {
        if ($round > 0) {
            if (!$transient || $giveUpAt - microtime(true) < $wait + 15) {
                break; // nothing worth retrying, or no time left for it
            }
            sleep($wait);
            $transient = false;
        }
        $ready = array_values(array_diff($models, array_keys($exhausted)));
        $rested = array_filter($ready, static fn (string $m): bool => ($restUntil[$m] ?? 0) < time());
        foreach ($rested ?: $ready as $model) {
            $spacing = $web || str_contains($model, 'lite') ? 4.0 : 12.5;
            $gap = microtime(true) - ($lastCallAt[$model] ?? 0.0);
            if ($gap < $spacing) {
                usleep((int) (($spacing - $gap) * 1000000));
            }
            $left = (int) ($giveUpAt - microtime(true));
            if ($left < 10) {
                break 2;
            }
            // On a page, leave time for a second model; in the background, let the slow ones finish.
            $limit = min($left, $only !== '' ? 240 : ($web ? 35 : (gemini_is_slow($model) ? 150 : $timeout)));
            $lastCallAt[$model] = microtime(true);
            $send = static function (array $body) use ($model, $key, $limit): array {
                $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent');
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST => true,
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $key],
                    CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
                    CURLOPT_TIMEOUT => $limit,
                ]);
                $answer = [curl_exec($ch), curl_error($ch), (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE)];
                curl_close($ch);
                return $answer;
            };
            [$raw, $error, $status] = $send(gemini_request_body($body, $model, $tier, !isset($noThinking[$model]), $web));
            if ($status === 400 && !isset($noThinking[$model]) && is_string($raw) && stripos($raw, 'thinking') !== false) {
                $noThinking[$model] = true; // this model does not know the setting: ask again without it
                [$raw, $error, $status] = $send(gemini_request_body($body, $model, $tier, false, $web));
            }
            $tries[] = $raw === false ? 'timeout' : (string) $status;
            gemini_last_answer(['tries' => implode(', ', $tries)]);
            if ($raw !== false && $status < 400) {
                $fails[$model] = 0;
                gemini_note($model, true, (string) (json_decode($raw, true)['modelVersion'] ?? ''));
                break 2;
            }
            if ($status === 404 || ($status === 429 && is_string($raw) && stripos($raw, 'PerDay') !== false)) {
                db_live();
                gemini_mark_exhausted($model, $status === 404 ? 'missing' : 'used');
                $exhausted = gemini_exhausted_models();
                continue;
            }
            if ($raw === false || in_array($status, [429, 500, 502, 503, 504], true)) {
                $transient = true;
                gemini_note($model, false);
                if (($fails[$model] = ($fails[$model] ?? 0) + 1) >= 2) {
                    $restUntil[$model] = time() + 600;
                }
                continue;
            }
            // Refused for another reason: the next model may still accept it.
        }
    }
    if (!array_diff($models, array_keys($exhausted))) {
        return [false, ($only !== '' ? $only . ' 今天的免费次数用完了' : 'Gemini 今天的免费次数都用完了') . '（北京时间 ' . gemini_reset_time() . ' 重置）。', 429];
    }
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    if ($raw === false || $status >= 400) {
        $apiMsg = is_array($decoded) ? (string) ($decoded['error']['message'] ?? '') : '';
        return [false, 'Gemini HTTP ' . $status . ($apiMsg !== '' ? ': ' . mb_substr($apiMsg, 0, 220, 'UTF-8') : '') . ($error !== '' ? ' ' . $error : ''), $status ?: 500];
    }
    $usage = (array) ($decoded['usageMetadata'] ?? []);
    gemini_last_answer(['tries' => implode(', ', $tries), 'model' => (string) ($decoded['modelVersion'] ?? ''), 'in' => (int) ($usage['promptTokenCount'] ?? 0),
        'out' => (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0)]);
    $text = '';
    foreach ((array) ($decoded['candidates'][0]['content']['parts'] ?? []) as $part) {
        if (!empty($part['thought'])) {
            continue;
        }
        $text .= (string) ($part['text'] ?? '');
    }
    $text = trim($text);
    if ($text === '') {
        $why = (string) ($decoded['candidates'][0]['finishReason'] ?? ($decoded['promptFeedback']['blockReason'] ?? 'empty'));
        return [false, 'Gemini 返回空内容（' . $why . '）', 502];
    }
    // Strip ```json fences if the model added them.
    if (preg_match('/^```[a-zA-Z]*\s*(.*?)\s*```$/s', $text, $m)) {
        $text = $m[1];
    }
    return [json_encode(['message' => ['content' => $text]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '', 200];
}

function extract_response_text(array $response): string
{
    if (isset($response['output_text'])) {
        return (string) $response['output_text'];
    }
    foreach (($response['output'] ?? []) as $item) {
        foreach (($item['content'] ?? []) as $content) {
            if (isset($content['text'])) {
                return (string) $content['text'];
            }
        }
    }
    return '';
}

function save_ai_draft_record(string $sectionSlug, string $promptName, array $sources, array $payload): int
{
    set_last_ai_draft_save_error('');
    db(true);
    ensure_ai_drafts_table();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        set_last_ai_draft_save_error('Database is not connected.');
        return 0;
    }

    $sourceLinksJson = json_encode($sources, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    person_source((string) (person_link_sources([0 => $sources])[0] ?? ''));
    $payload = company_names_draft($payload);
    person_learn((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), person_source());
    person_source('');
    $draftPayloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($sourceLinksJson === false || $draftPayloadJson === false) {
        set_last_ai_draft_save_error('Generated draft could not be encoded as JSON.');
        return 0;
    }

    $insert = static function () use ($pdo, $sectionSlug, $promptName, $sourceLinksJson, $draftPayloadJson): int {
        $statement = $pdo->prepare('INSERT INTO ai_drafts (section_slug, prompt_name, source_links, draft_payload, status)
            VALUES (:section_slug, :prompt_name, :source_links, :draft_payload, "generated")');
        $statement->execute([
            'section_slug' => $sectionSlug,
            'prompt_name' => $promptName,
            'source_links' => $sourceLinksJson,
            'draft_payload' => $draftPayloadJson,
        ]);
        return (int) $pdo->lastInsertId();
    };

    try {
        return $insert();
    } catch (Throwable $exception) {
        ensure_ai_drafts_table();
        try {
            return $insert();
        } catch (Throwable $retryException) {
            $message = 'AI draft save failed: ' . $retryException->getMessage();
            set_last_ai_draft_save_error($message);
            log_ai_usage('system', 'database', $sectionSlug, 0, 'error', $message . ' Schema: ' . ai_drafts_schema_summary());
        }
        return 0;
    }
}

function set_last_ai_draft_save_error(string $message): void
{
    $GLOBALS['money_tide_last_ai_draft_save_error'] = substr($message, 0, 500);
}

function last_ai_draft_save_error(): string
{
    return (string) ($GLOBALS['money_tide_last_ai_draft_save_error'] ?? '');
}

function update_ai_draft_status(int $id, string $status): bool
{
    $allowed = ['idea', 'briefed', 'generated', 'needs_review', 'reviewed', 'approved', 'converted', 'rejected', 'accepted'];
    if (!in_array($status, $allowed, true)) {
        return false;
    }
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return false;
    }
    try {
        $statement = $pdo->prepare('UPDATE ai_drafts SET status = :status WHERE id = :id');
        return $statement->execute(['status' => $status, 'id' => $id]);
    } catch (Throwable $exception) {
        return false;
    }
}

function convert_ai_draft_to_article(int $id): array
{
    $draft = ai_draft_by_id($id);
    if (!$draft) {
        return ['ok' => false, 'message' => 'AI draft not found.'];
    }

    $categoryId = category_id_by_slug((string) $draft['section_slug']);
    if ($categoryId <= 0) {
        return ['ok' => false, 'message' => 'Matching section not found.'];
    }

    $payload = $draft['draft_payload'];
    $body = $payload['body'] ?? [];
    if (!is_array($body)) {
        $body = [(string) $body];
    }

    $result = save_article([
        'category_id' => $categoryId,
        'status' => 'draft',
        'title' => (string) ($payload['title'] ?? 'AI Draft'),
        'slug' => unique_article_slug(slugify((string) ($payload['title'] ?? 'AI Draft'))),
        'dek' => (string) ($payload['dek'] ?? ''),
        'brief' => (string) ($payload['brief'] ?? ''),
        'why_it_matters' => (string) ($payload['why_it_matters'] ?? ''),
        'body' => implode("\n\n", $body),
        'read_time_minutes' => 4,
        'tags' => function_exists('derive_article_tags') ? derive_article_tags($payload, (string) $draft['section_slug']) : '',
        'published_at' => '',
    ]);

    if ($result['ok']) {
        update_ai_draft_status($id, 'accepted');
        save_article_review((int) $result['id'], null, describe_sources((array) $draft['source_links']));
        return ['ok' => true, 'article_id' => $result['id']];
    }
    return ['ok' => false, 'message' => implode(' ', $result['errors'] ?? ['Conversion failed.'])];
}

function category_id_by_slug(string $slug): int
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return 0;
    }
    try {
        $statement = $pdo->prepare('SELECT id FROM categories WHERE slug = :slug LIMIT 1');
        $statement->execute(['slug' => $slug]);
        return (int) $statement->fetchColumn();
    } catch (Throwable $exception) {
        return 0;
    }
}

function ensure_ai_usage_table(): void
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS ai_usage_logs (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            provider VARCHAR(60) NOT NULL,
            model VARCHAR(120) NOT NULL,
            section_slug VARCHAR(120) NULL,
            prompt_chars INT UNSIGNED NOT NULL DEFAULT 0,
            status ENUM('ok', 'error') NOT NULL,
            error_message VARCHAR(500) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ai_usage_created (created_at),
            INDEX idx_ai_usage_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $exception) {
    }
}

function ensure_ai_drafts_table(): void
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS ai_drafts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            section_slug VARCHAR(120) NOT NULL,
            prompt_name VARCHAR(120) NOT NULL,
            source_links LONGTEXT NULL,
            draft_payload LONGTEXT NOT NULL,
            status ENUM('generated', 'reviewed', 'accepted', 'rejected') NOT NULL DEFAULT 'generated',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $exception) {
    }
    try {
        $pdo->exec('ALTER TABLE ai_drafts MODIFY source_links LONGTEXT NULL');
    } catch (Throwable $exception) {
    }
    try {
        $pdo->exec('ALTER TABLE ai_drafts MODIFY draft_payload LONGTEXT NOT NULL');
    } catch (Throwable $exception) {
    }
}

function ai_drafts_schema_summary(): string
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return 'database unavailable';
    }
    try {
        $statement = $pdo->query('SHOW COLUMNS FROM ai_drafts');
        $columns = [];
        foreach ($statement->fetchAll() as $column) {
            $columns[] = (string) ($column['Field'] ?? '') . ':' . (string) ($column['Type'] ?? '');
        }
        return substr(implode(', ', $columns), 0, 500);
    } catch (Throwable $exception) {
        return 'schema unavailable: ' . $exception->getMessage();
    }
}

function ai_usage_allowed(): bool
{
    ensure_ai_usage_table();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return false;
    }
    if (function_exists('gemini_all_exhausted') && gemini_all_exhausted()) {
        return false; // Gemini free quota used up for today — don't burn calls
    }
    $limit = max(1, (int) app_config('ai.daily_limit', 10));
    try {
        $count = (int) $pdo->query("SELECT COUNT(*) FROM ai_usage_logs WHERE created_at >= CURDATE()")->fetchColumn();
        return $count < $limit;
    } catch (Throwable $exception) {
        return true;
    }
}

function log_ai_usage(string $provider, string $model, string $sectionSlug, int $promptChars, string $status, string $errorMessage = ''): void
{
    ensure_ai_usage_table();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return;
    }
    if ($provider === 'gemini' && $status === 'ok') {
        $model = (gemini_last_answer()['model'] ?? '') ?: $model; // a fallback may have answered
    }
    try {
        $statement = $pdo->prepare('INSERT INTO ai_usage_logs (provider, model, section_slug, prompt_chars, status, error_message)
            VALUES (:provider, :model, :section_slug, :prompt_chars, :status, :error_message)');
        $statement->execute([
            'provider' => $provider,
            'model' => $model,
            'section_slug' => $sectionSlug,
            'prompt_chars' => $promptChars,
            'status' => $status === 'ok' ? 'ok' : 'error',
            'error_message' => substr($errorMessage, 0, 500),
        ]);
    } catch (Throwable $exception) {
    }
}

function ai_usage_summary(): array
{
    ensure_ai_usage_table();
    $pdo = db();
    $limit = max(1, (int) app_config('ai.daily_limit', 10));
    $used = 0;
    if ($pdo instanceof PDO) {
        try {
            $used = (int) $pdo->query("SELECT COUNT(*) FROM ai_usage_logs WHERE created_at >= CURDATE()")->fetchColumn();
        } catch (Throwable $exception) {
        }
    }
    return ['used_today' => $used, 'daily_limit' => $limit, 'remaining_today' => max(0, $limit - $used)];
}

function ai_rewrite_targets(): array
{
    return [
        'title' => ['label' => '标题 / Headline', 'scalar' => true, 'hint' => '中文标题，10-22 字，钩子明确，不夸大。'],
        'dek' => ['label' => '副标题 / Dek', 'scalar' => true, 'hint' => '一句副标题，补充关键背景。'],
        'brief' => ['label' => '一句话看懂', 'scalar' => true, 'hint' => '一句话告诉读者本文核心结论。'],
        'why_it_matters' => ['label' => '为什么重要', 'scalar' => true, 'hint' => '解释这件事的影响和读者关切。'],
        'social_headline' => ['label' => '社交标题', 'scalar' => true, 'hint' => '微博/X 等社交平台标题，吸引点击但不标题党。'],
        'newsletter_blurb' => ['label' => 'Newsletter blurb', 'scalar' => true, 'hint' => '邮件 newsletter 推荐语，2-3 句。'],
        'body' => ['label' => '正文', 'scalar' => false, 'hint' => '完整正文，3-6 段，每段一个观点。'],
        'seo_title' => ['label' => 'SEO 标题', 'scalar' => true, 'hint' => '50-60 字符，含核心关键词，不夸大。'],
        'seo_description' => ['label' => 'SEO 描述', 'scalar' => true, 'hint' => '140-160 字符，独立成句，含核心信息和动作召唤。'],
        'tags' => ['label' => '标签', 'scalar' => false, 'hint' => '3-6 个中文标签（每个 2-6 字）。'],
    ];
}

function ai_tone_presets(): array
{
    return [
        'concise' => [
            'label' => '更精炼',
            'instruction' => '在保持事实和结论不变的前提下，把每段精简 20-30%。删除冗余形容词，保留具体数字和动作。',
        ],
        'conversational' => [
            'label' => '更口语化',
            'instruction' => '把语气改成更口语、更对话式的中文。保留所有事实，但让读者读起来像朋友在解释。',
        ],
        'professional' => [
            'label' => '更专业',
            'instruction' => '把语气调整为更克制、更专业的财经媒体风格。删去口语化表达，使用更精确的术语，但避免行话堆砌。',
        ],
    ];
}

function ai_seo_targets(): array
{
    return [
        'seo_title' => ['label' => 'SEO 标题', 'hint' => '50-60 字符，含核心关键词，有点击意愿但不夸大。'],
        'seo_description' => ['label' => 'SEO 描述', 'hint' => '140-160 字符，独立成句，包含核心信息和动作召唤。'],
        'tags' => ['label' => '标签', 'hint' => '3-6 个中文标签，每个 2-6 字，便于按话题检索。'],
    ];
}

function ai_rewrite_section(int $draftId, string $target, string $instruction = ''): array
{
    $targets = ai_rewrite_targets();
    if (!isset($targets[$target])) {
        return ['ok' => false, 'message' => '未知改写目标。'];
    }

    $draft = ai_draft_by_id($draftId);
    if (!$draft) {
        return ['ok' => false, 'message' => 'AI 草稿不存在。'];
    }

    $provider = ai_provider_status();
    if (!$provider['ready']) {
        return ['ok' => false, 'message' => $provider['message']];
    }
    if (!ai_usage_allowed()) {
        return ['ok' => false, 'message' => '今日 AI 额度已用完。'];
    }

    $payload = $draft['draft_payload'];
    $original = $payload[$target] ?? '';
    $isArray = !$targets[$target]['scalar'];
    if ($isArray && is_array($original)) {
        $originalText = implode("\n\n", array_map('strval', $original));
    } else {
        $originalText = is_array($original) ? implode(' ', $original) : (string) $original;
    }

    $sectionSlug = (string) $draft['section_slug'];
    $template = editorial_bot_templates()[$sectionSlug] ?? ['name' => $sectionSlug, 'prompt' => ''];
    $prompt = build_ai_rewrite_prompt($template, $target, $targets[$target], $payload, $originalText, $instruction);
    $response = call_ai_rewrite_api($prompt, $target, $isArray);
    log_ai_usage($provider['provider'], $provider['model'], $sectionSlug, strlen($prompt), $response['ok'] ? 'ok' : 'error', $response['ok'] ? '' : ($response['message'] ?? ''));
    if (!$response['ok']) {
        return ['ok' => false, 'message' => $response['message'] ?? 'AI 改写失败。'];
    }

    $newValue = $response['value'];
    if ($isArray && !is_array($newValue)) {
        $newValue = preg_split('/\R{2,}/u', trim((string) $newValue)) ?: [];
    }
    if (!$isArray && is_array($newValue)) {
        $newValue = implode(' ', array_map('strval', $newValue));
    }

    $newPayload = $payload;
    $newPayload[$target] = $newValue;
    record_draft_version($draftId, $payload, 'rewrite:' . $target . ($instruction !== '' ? ':' . substr($instruction, 0, 80) : ''));
    persist_ai_draft_payload($draftId, $newPayload);

    return ['ok' => true, 'value' => $newValue];
}

function build_ai_rewrite_prompt(array $template, string $target, array $targetMeta, array $payload, string $originalText, string $instruction): string
{
    $context = "Article context:\n"
        . "- title: " . (string) ($payload['title'] ?? '') . "\n"
        . "- dek: " . (string) ($payload['dek'] ?? '') . "\n"
        . "- brief: " . (string) ($payload['brief'] ?? '') . "\n";

    $extra = $instruction !== '' ? "\nEditor instruction: " . $instruction . "\n" : "";

    return "You are {$template['name']} for Money Tide, a Chinese financial news product.\n"
        . "Section mission: {$template['prompt']}\n"
        . $context
        . "\nRewrite ONLY the {$target} field in Simplified Chinese.\n"
        . "Style guide: {$targetMeta['hint']}\n"
        . "Do not invent facts, numbers, or quotes. Do not add editor notes or AI-assisted disclaimers."
        . $extra
        . ai_proper_noun_rule()
        . "\n\nOriginal {$target}:\n" . $originalText . "\n";
}

function call_ai_rewrite_api(string $prompt, string $target, bool $isArray): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'message' => 'Server cURL is not enabled.'];
    }
    $provider = (string) app_config('ai.provider', 'ollama_cloud');
    $apiKey = $provider === 'openai'
        ? (string) app_config('ai.api_key', '')
        : (string) app_config('ai.ollama_api_key', '');
    $model = (string) app_config('ai.model', 'gemma4:31b-cloud');

    $jsonInstruction = $isArray
        ? "\n\nReturn strict JSON only. No Markdown. Required shape: {\"value\": [\"paragraph one\", \"paragraph two\"]}."
        : "\n\nReturn strict JSON only. No Markdown. Required shape: {\"value\": \"...\"}.";

    $payload = [
        'model' => $model,
        'stream' => false,
        'format' => 'json',
        'messages' => [
            ['role' => 'system', 'content' => 'You are a careful Chinese financial news editorial assistant. Return strict JSON only.'],
            ['role' => 'user', 'content' => $prompt . $jsonInstruction],
        ],
    ];

    $endpoint = $provider === 'openai' ? 'https://api.openai.com/v1/responses' : 'https://ollama.com/api/chat';

    if ($provider === 'openai') {
        $payload = [
            'model' => $model,
            'input' => $prompt . $jsonInstruction,
            'text' => [
                'format' => [
                    'type' => 'json_schema',
                    'name' => 'money_tide_rewrite',
                    'strict' => true,
                    'schema' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['value'],
                        'properties' => [
                            'value' => $isArray
                                ? ['type' => 'array', 'items' => ['type' => 'string']]
                                : ['type' => 'string'],
                        ],
                    ],
                ],
            ],
        ];
    }

    [$raw, $error, $status] = ai_http_post($endpoint, $payload, $apiKey, 90);

    if ($raw === false || $status >= 400) {
        return ['ok' => false, 'message' => 'AI rewrite API failed: ' . ($error ?: 'HTTP ' . $status)];
    }

    $decoded = json_decode((string) $raw, true);
    if ($provider === 'openai') {
        $text = extract_response_text(is_array($decoded) ? $decoded : []);
    } else {
        $text = (string) ($decoded['message']['content'] ?? '');
    }
    $parsed = json_decode((string) $text, true);
    if (!is_array($parsed) || !array_key_exists('value', $parsed)) {
        return ['ok' => false, 'message' => 'AI 返回的 JSON 无效。'];
    }
    return ['ok' => true, 'value' => $parsed['value']];
}

function persist_ai_draft_payload(int $draftId, array $payload): bool
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return false;
    }
    try {
        person_source((string) (person_sources('ai_drafts', [$draftId])[$draftId] ?? ''));
        $named = company_names_draft($payload);
        person_source('');
        $json = json_encode($named, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $statement = $pdo->prepare('UPDATE ai_drafts SET draft_payload = :payload WHERE id = :id');
        return $statement->execute(['payload' => $json, 'id' => $draftId]);
    } catch (Throwable $exception) {
        return false;
    }
}

function record_draft_version(int $draftId, array $payload, string $source): int
{
    ensure_ai_draft_versions_table();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return 0;
    }
    try {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $statement = $pdo->prepare('INSERT INTO ai_draft_versions (draft_id, payload, source) VALUES (:draft_id, :payload, :source)');
        $statement->execute(['draft_id' => $draftId, 'payload' => $json, 'source' => $source]);
        return (int) $pdo->lastInsertId();
    } catch (Throwable $exception) {
        return 0;
    }
}

function ai_draft_versions(int $draftId): array
{
    ensure_ai_draft_versions_table();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return [];
    }
    try {
        $statement = $pdo->prepare('SELECT id, draft_id, source, created_at FROM ai_draft_versions WHERE draft_id = :id ORDER BY created_at DESC, id DESC LIMIT 30');
        $statement->execute(['id' => $draftId]);
        return $statement->fetchAll();
    } catch (Throwable $exception) {
        return [];
    }
}

function restore_ai_draft_version(int $versionId): array
{
    ensure_ai_draft_versions_table();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return ['ok' => false, 'message' => '数据库未连接。'];
    }
    try {
        $statement = $pdo->prepare('SELECT draft_id, payload FROM ai_draft_versions WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $versionId]);
        $row = $statement->fetch();
        if (!$row) {
            return ['ok' => false, 'message' => '版本不存在。'];
        }
        $draftId = (int) $row['draft_id'];
        $current = ai_draft_by_id($draftId);
        if ($current) {
            record_draft_version($draftId, $current['draft_payload'], 'restore-from:' . $versionId);
        }
        $payload = json_decode((string) $row['payload'], true);
        if (!is_array($payload)) {
            return ['ok' => false, 'message' => '版本数据已损坏。'];
        }
        persist_ai_draft_payload($draftId, $payload);
        return ['ok' => true, 'draft_id' => $draftId];
    } catch (Throwable $exception) {
        return ['ok' => false, 'message' => '恢复失败：' . $exception->getMessage()];
    }
}

function ai_draft_check_keys(): array
{
    return [
        'source_links_open' => '来源链接已逐一打开',
        'numbers_verified' => '数字与日期与来源一致',
        'quotes_attributed' => '引语已注明出处',
        'facts_verified' => '关键事实已交叉核查',
        'tone_appropriate' => '口吻克制，未夸大或预测',
        'no_unsupported_speculation' => '没有无来源的推测',
        'disclaimer_present' => '免责声明会随发布添加',
    ];
}

function ai_draft_checks(int $draftId): array
{
    ensure_ai_draft_checks_table();
    $pdo = db();
    $state = [];
    foreach (ai_draft_check_keys() as $key => $label) {
        $state[$key] = ['key' => $key, 'label' => $label, 'passed' => false, 'updated_at' => null];
    }
    if (!$pdo instanceof PDO) {
        return array_values($state);
    }
    try {
        $statement = $pdo->prepare('SELECT check_key, passed, updated_at FROM ai_draft_checks WHERE draft_id = :id');
        $statement->execute(['id' => $draftId]);
        foreach ($statement->fetchAll() as $row) {
            $key = (string) $row['check_key'];
            if (isset($state[$key])) {
                $state[$key]['passed'] = (bool) (int) $row['passed'];
                $state[$key]['updated_at'] = (string) $row['updated_at'];
            }
        }
    } catch (Throwable $exception) {
    }
    return array_values($state);
}

function update_ai_draft_check(int $draftId, string $key, bool $passed): bool
{
    if (!array_key_exists($key, ai_draft_check_keys())) {
        return false;
    }
    ensure_ai_draft_checks_table();
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return false;
    }
    try {
        $statement = $pdo->prepare('INSERT INTO ai_draft_checks (draft_id, check_key, passed)
            VALUES (:draft_id, :check_key, :passed)
            ON DUPLICATE KEY UPDATE passed = VALUES(passed), updated_at = CURRENT_TIMESTAMP');
        return $statement->execute([
            'draft_id' => $draftId,
            'check_key' => $key,
            'passed' => $passed ? 1 : 0,
        ]);
    } catch (Throwable $exception) {
        return false;
    }
}

function ensure_ai_draft_versions_table(): void
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS ai_draft_versions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            draft_id INT UNSIGNED NOT NULL,
            payload LONGTEXT NOT NULL,
            source VARCHAR(255) NOT NULL DEFAULT 'edit',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ai_draft_versions_draft (draft_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $exception) {
    }
}

function ensure_ai_draft_checks_table(): void
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS ai_draft_checks (
            draft_id INT UNSIGNED NOT NULL,
            check_key VARCHAR(64) NOT NULL,
            passed TINYINT(1) NOT NULL DEFAULT 0,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (draft_id, check_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $exception) {
    }
}

function ensure_ai_prompt_templates_table(): void
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS ai_prompt_templates (
            section_slug VARCHAR(120) NOT NULL PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            prompt TEXT NOT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $exception) {
    }
}
