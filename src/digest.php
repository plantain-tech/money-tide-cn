<?php

declare(strict_types=1);

/**
 * Personalised daily digest (个性化早报).
 *
 * One email per active subscriber per day, sent automatically by
 * public/cli/send-digest.php (hourly cron; it only acts from the send time on).
 *
 *  · 邮件频率 — daily: every day · weekly: Mondays, best of past 7 days ·
 *    alerts: only when a story's news value ≥ threshold · off: nothing.
 *  · 感兴趣的栏目 — only ticked channels; none ticked / no account = all.
 *  · Ranking (no AI calls): 50% news value (cluster score) + 20% quality
 *    (AI review confidence) + 30% reader engagement (views/reads/shares/saves).
 *  · 收件时间 — send_time on the reader's own clock, until noon; Beijing if the
 *    zone is unknown (src/reader_timezone.php).
 *  · Safety: one email per reader per local day (unique key), nothing sent
 *    without articles, daily send cap for Brevo free tier (overflow is logged
 *    as "deferred" and those readers go first next day), every send logged.
 *
 * Settings (config.php → 'digest' => [...], all optional):
 *   enabled (true) · send_time ('07:30', local) · max_stories (7) ·
 *   daily_cap (280) · alert_threshold (85) · weekly_day (1 = Monday)
 */

const DIGEST_TZ = 'Asia/Shanghai';
const DIGEST_LAST_HOUR = 12; // a morning email never goes out after local noon

function digest_settings(): array
{
    $time = (string) app_config('digest.send_time', '07:30');
    if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $time)) {
        $time = '07:30';
    }
    return [
        'enabled' => (bool) app_config('digest.enabled', true),
        'send_time' => $time,
        'max_stories' => max(3, min(12, (int) app_config('digest.max_stories', 7))),
        'daily_cap' => max(1, (int) app_config('digest.daily_cap', 280)),
        'alert_threshold' => max(50, min(100, (int) app_config('digest.alert_threshold', 85))),
        'weekly_day' => max(1, min(7, (int) app_config('digest.weekly_day', 1))),
    ];
}

function ensure_digest_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS digest_sends (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(255) NOT NULL,
            digest_date DATE NOT NULL,
            kind ENUM('daily','weekly','alert') NOT NULL,
            status ENUM('sent','failed','deferred') NOT NULL,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 1,
            story_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
            article_ids VARCHAR(255) NULL,
            subject VARCHAR(255) NULL,
            message VARCHAR(500) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_email_day (email, digest_date),
            INDEX idx_digest_day (digest_date, status),
            INDEX idx_digest_updated (updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if (!$pdo->query("SHOW COLUMNS FROM digest_sends LIKE 'timezone'")->fetch()) {
            $pdo->exec('ALTER TABLE digest_sends ADD COLUMN timezone VARCHAR(64) NULL');
        }
        $done = true;
    } catch (Throwable $exception) {
    }
    ensure_timezone_column();
    ensure_topics_chosen_column();
}

function digest_now(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone(DIGEST_TZ));
}

/** Today's scheduled send moment, on $now's own clock. */
function digest_send_moment(?DateTimeImmutable $now = null): DateTimeImmutable
{
    $now = $now ?? digest_now();
    [$h, $m] = array_map('intval', explode(':', digest_settings()['send_time']));
    return $now->setTime($h, $m);
}

/** Convert a moment to the server-local string that articles.published_at uses. */
function digest_db_time(DateTimeImmutable $moment): string
{
    return date('Y-m-d H:i:s', $moment->getTimestamp());
}

/**
 * Published articles in [since, until) with their ranking score.
 * news (cluster score) / quality (review confidence) default to 60 / 70 for
 * articles that didn't come through the AI pipeline (e.g. written by hand).
 */
function digest_article_pool(DateTimeImmutable $since, DateTimeImmutable $until): array
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return [];
    }
    $params = ['since' => digest_db_time($since), 'until' => digest_db_time($until)];
    $base = "FROM articles a INNER JOIN categories c ON c.id = a.category_id";
    $where = " WHERE a.status = 'published' AND a.published_at >= :since AND a.published_at < :until";
    $rows = [];
    try {
        $st = $pdo->prepare("SELECT a.id, a.slug, a.title, a.dek, a.brief, a.why_it_matters, a.published_at,
                c.slug AS category, c.name AS category_name,
                MAX(sc.score) AS news_score, MAX(ar.confidence) AS quality
            {$base}
            LEFT JOIN ai_drafts d ON d.article_id = a.id
            LEFT JOIN story_clusters sc ON sc.draft_id = d.id
            LEFT JOIN auto_reviews ar ON ar.draft_id = d.id
            {$where}
            GROUP BY a.id ORDER BY a.published_at DESC LIMIT 500");
        $st->execute($params);
        $rows = $st->fetchAll() ?: [];
    } catch (Throwable $exception) {
        try { // pipeline tables missing → rank on engagement + defaults
            $st = $pdo->prepare("SELECT a.id, a.slug, a.title, a.dek, a.brief, a.why_it_matters, a.published_at,
                    c.slug AS category, c.name AS category_name, NULL AS news_score, NULL AS quality
                {$base}{$where} ORDER BY a.published_at DESC LIMIT 500");
            $st->execute($params);
            $rows = $st->fetchAll() ?: [];
        } catch (Throwable $exception2) {
            return [];
        }
    }
    if (!$rows) {
        return [];
    }

    // Engagement since the window start (weights: read-to-end and shares count most).
    $eng = [];
    try {
        $slugs = array_map(static fn ($r) => (string) $r['slug'], $rows);
        $in = implode(',', array_map([$pdo, 'quote'], $slugs));
        $st = $pdo->prepare("SELECT slug,
                SUM(event_type = 'article_view') AS v, SUM(event_type = 'article_complete') AS c,
                SUM(event_type = 'article_share' OR event_type = 'share_copy') AS s,
                SUM(event_type = 'article_save') AS sv, SUM(event_type = 'article_reaction') AS r
            FROM analytics_events WHERE slug IN ({$in}) AND created_at >= :since GROUP BY slug");
        $st->execute(['since' => $params['since']]);
        foreach ($st->fetchAll() ?: [] as $e) {
            $eng[(string) $e['slug']] = (int) $e['v'] + 3 * (int) $e['c'] + 5 * (int) $e['s'] + 4 * (int) $e['sv'] + 2 * (int) $e['r'];
        }
    } catch (Throwable $exception) {
    }
    $maxEng = $eng ? max($eng) : 0;

    $pool = [];
    foreach ($rows as $r) {
        $news = $r['news_score'] !== null ? (int) $r['news_score'] : 60;
        $quality = $r['quality'] !== null ? (int) $r['quality'] : 70;
        $raw = $eng[(string) $r['slug']] ?? 0;
        $engagement = $maxEng > 0 ? (int) round(100 * log(1 + $raw) / log(1 + $maxEng)) : 0;
        $r['news'] = $news;
        $r['engagement'] = $engagement;
        $r['score'] = round(0.5 * $news + 0.2 * $quality + 0.3 * $engagement, 1);
        $pool[] = $r;
    }
    usort($pool, static fn ($a, $b) => $b['score'] <=> $a['score'] ?: strcmp((string) $b['published_at'], (string) $a['published_at']));
    return $pool;
}

/**
 * Pick up to $max stories for one reader: filter to their channels, drop
 * near-duplicate headlines, then round-robin across channels (best channel
 * first) so one busy channel can't crowd out the rest. Index 0 = lead story.
 */
function digest_pick(array $pool, array $channels, int $max, int $minNews = 0): array
{
    $ranked = [];
    foreach ($pool as $a) {
        if ($channels && !in_array((string) $a['category'], $channels, true)) {
            continue;
        }
        if ($minNews > 0 && (int) $a['news'] < $minNews) {
            continue;
        }
        $title = (string) $a['title'];
        foreach ($ranked as $kept) {
            similar_text($title, (string) $kept['title'], $pct);
            if ($pct >= 62) {
                continue 2;
            }
        }
        $ranked[] = $a;
    }
    if (!$ranked) {
        return [];
    }
    $lead = array_shift($ranked);
    $byCat = [];
    foreach ($ranked as $a) {
        $byCat[(string) $a['category']][] = $a;
    }
    $picked = [$lead];
    while (count($picked) < $max && $byCat) {
        foreach (array_keys($byCat) as $cat) {
            if (count($picked) >= $max) {
                break;
            }
            $picked[] = array_shift($byCat[$cat]);
            if (!$byCat[$cat]) {
                unset($byCat[$cat]);
            }
        }
    }
    return $picked;
}

/** 北美生活 stories (and 理财 guides) make up their own part of the email. */
function digest_is_life(array $story): bool
{
    return is_life_channel((string) $story['category']) || article_guide((int) $story['id']) !== null;
}

/** News first, then up to three 北美生活 stories, so neither crowds out the other. */
function digest_pick_edition(array $pool, array $channels, int $max): array
{
    $life = digest_pick(array_values(array_filter($pool, 'digest_is_life')), $channels, $max);
    $news = digest_pick(array_values(array_filter($pool, static fn (array $a): bool => !digest_is_life($a))), $channels, $max);
    $room = max(min(3, intdiv($max, 2)), $max - count($news));
    $life = array_slice($life, 0, $room);
    return array_merge(array_slice($news, 0, $max - count($life)), $life);
}

/** Active subscribers with their preferences; readers who waited longest go first. */
function digest_readers(): array
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return [];
    }
    $readers = [];
    try {
        $rows = $pdo->query("SELECT s.email, u.id AS user_id, COALESCE(rp.digest_frequency, 'daily') AS frequency,
                    s.timezone, ls.last_sent, s.id AS subscriber_id, s.topics_chosen, rp.user_id AS has_preferences
                FROM subscribers s
                LEFT JOIN users u ON u.email = s.email
                LEFT JOIN reader_preferences rp ON rp.user_id = u.id
                LEFT JOIN (SELECT email, MAX(digest_date) AS last_sent FROM digest_sends WHERE status = 'sent' GROUP BY email) ls
                    ON ls.email = s.email
                WHERE s.status = 'active'
                ORDER BY (ls.last_sent IS NOT NULL), ls.last_sent ASC, s.id ASC")->fetchAll() ?: [];
    } catch (Throwable $exception) {
        try { // reader tables not created yet → everyone daily, all channels
            $rows = $pdo->query("SELECT email, NULL AS user_id, 'daily' AS frequency, NULL AS timezone, NULL AS last_sent
                FROM subscribers WHERE status = 'active' ORDER BY id ASC")->fetchAll() ?: [];
        } catch (Throwable $exception2) {
            return [];
        }
    }
    $topics = [];
    try {
        foreach ($pdo->query('SELECT user_id, topic FROM reader_preference_topics')->fetchAll() ?: [] as $t) {
            $topics[(int) $t['user_id']][] = (string) $t['topic'];
        }
    } catch (Throwable $exception) {
    }
    $signup = []; // ticked on the sign-up form; the account page overrides them
    try {
        foreach ($pdo->query('SELECT subscriber_id, topic FROM newsletter_preferences')->fetchAll() ?: [] as $t) {
            $signup[(int) $t['subscriber_id']][] = (string) $t['topic'];
        }
    } catch (Throwable $exception) {
    }
    foreach ($rows as $r) {
        $email = strtolower(trim((string) $r['email']));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            continue;
        }
        $readers[] = [
            'email' => $email,
            'frequency' => (string) $r['frequency'],
            'timezone' => clean_timezone($r['timezone']),
            'channels' => ($r['has_preferences'] ?? null) !== null
                ? ($topics[(int) $r['user_id']] ?? [])
                : (!empty($r['topics_chosen']) ? ($signup[(int) $r['subscriber_id']] ?? []) : []),
        ];
    }
    return $readers;
}

/** daily | weekly | alert | null (nothing today) for this reader's frequency. */
function digest_kind_for(string $frequency, DateTimeImmutable $now): ?string
{
    return match ($frequency) {
        'daily' => 'daily',
        'weekly' => ((int) $now->format('N') === digest_settings()['weekly_day']) ? 'weekly' : null,
        'alerts' => 'alert',
        default => null,
    };
}

/** Emails we've sent in the last 24h (digest + broadcasts + tests + checklist) — Brevo's free cap is per day. */
function digest_emails_sent_last_24h(): int
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return 0;
    }
    $n = 0;
    foreach ([
        "SELECT COUNT(*) FROM digest_sends WHERE status = 'sent' AND updated_at >= NOW() - INTERVAL 24 HOUR",
        "SELECT COUNT(*) FROM newsletter_sends WHERE status = 'sent' AND created_at >= NOW() - INTERVAL 24 HOUR",
        "SELECT COUNT(*) FROM checklist_sends WHERE status = 'sent' AND created_at >= NOW() - INTERVAL 24 HOUR",
    ] as $sql) {
        try {
            $n += (int) $pdo->query($sql)->fetchColumn();
        } catch (Throwable $exception) {
        }
    }
    return $n;
}

function digest_md(DateTimeImmutable $d): string
{
    return (int) $d->format('n') . '月' . (int) $d->format('j') . '日';
}

/** Build one reader's digest (no sending). Returns null when there's nothing to send. */
function digest_build_for(array $reader, string $kind, array $pools, DateTimeImmutable $moment): ?array
{
    $s = digest_settings();
    $channels = $reader['channels'];
    if ($kind === 'alert') {
        $stories = digest_pick(array_values(array_filter($pools['day'], static fn (array $a): bool => !digest_is_life($a))), $channels, 3, $s['alert_threshold']);
    } elseif ($kind === 'weekly') {
        $stories = digest_pick_edition($pools['week'], $channels, $s['max_stories']);
    } else {
        $stories = digest_pick_edition($pools['day'], $channels, $s['max_stories']);
    }
    if (!$stories) {
        return null;
    }
    $lead = (string) $stories[0]['title'];
    $leadShort = mb_strlen($lead, 'UTF-8') > 34 ? mb_substr($lead, 0, 33, 'UTF-8') . '…' : $lead;
    $scope = $channels ? '你关注的 ' . count($channels) . ' 个栏目' : '全部栏目';
    if ($kind === 'weekly') {
        $subject = '钱潮每周精选 · ' . digest_md($moment->modify('-7 days')) . '–' . digest_md($moment->modify('-1 day')) . '：' . $leadShort;
        $intro = '本周' . $scope . '里最值得读的 ' . count($stories) . ' 篇，按新闻价值、内容质量和读者热度综合排序。';
        $more = ['url' => site_base_url() . '/latest', 'label' => '查看本周全部文章'];
    } elseif ($kind === 'alert') {
        $subject = '【钱潮重大提醒】' . $leadShort;
        $intro = '过去 24 小时出现了值得你立刻关注的重大动态（' . $scope . '）。';
        $more = ['url' => site_base_url() . '/latest', 'label' => '查看今日全部文章'];
    } else {
        $subject = '钱潮早报 · ' . digest_md($moment) . '：' . $leadShort;
        $intro = '早上好！过去 24 小时，' . $scope . '里最值得读的 ' . count($stories) . ' 条，5 分钟读完。';
        $more = ['url' => site_base_url() . '/latest', 'label' => '查看今日全部文章'];
    }
    return ['kind' => $kind, 'timezone' => $reader['timezone'], 'subject' => $subject, 'intro' => $intro, 'stories' => $stories, 'more' => $more];
}

/** $sponsorHtml: null = the live sponsor slot (if one is running); a string overrides it (previews). */
function digest_render_html(array $digest, string $email, ?string $sponsorHtml = null): string
{
    // Breaking-news alerts stay ad-free; daily and weekly editions carry one sponsor after the lead story.
    $sponsorHtml ??= $digest['kind'] === 'alert' ? '' : monetize_sponsor_html('email', 'digest');
    $h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $base = site_base_url();
    $utm = '?utm_source=newsletter&utm_medium=email&utm_campaign=digest-' . $digest['kind'];
    $label = ['daily' => '钱潮早报', 'weekly' => '每周精选', 'alert' => '重大提醒'][$digest['kind']] ?? '钱潮早报';

    $blocks = '';
    foreach ($digest['stories'] as $i => $a) {
        $url = $h($base . '/article/' . rawurlencode((string) $a['slug']) . $utm);
        $guide = article_guide((int) $a['id']);
        $cat = $h(($a['category_name'] ?? '') . ($guide ? ' · ' . guide_mark($guide) : ''));
        $title = $h($a['title']);
        if ($i > 0 && digest_is_life($a) && !digest_is_life($digest['stories'][$i - 1])) {
            $blocks .= '<p style="margin:30px 0 18px;padding:0 0 8px;border-bottom:2px solid #0a0a0a;font-size:18px;font-weight:900;color:#0a0a0a;">北美生活 '
                . '<a href="' . $h($base . '/life' . $utm) . '" style="font-size:13px;font-weight:700;color:#0a0a0a;">全部指南</a></p>';
        }
        if ($i === 0) {
            $summary = $h(trim((string) ($a['brief'] ?: $a['dek'])));
            $why = trim((string) ($a['why_it_matters'] ?? ''));
            $whyHtml = $why !== '' ? '<p style="margin:12px 0 0;padding:10px 12px;background:#f6f4ee;font-size:14px;line-height:1.55;color:#333;"><strong>为什么重要：</strong>' . $h($why) . '</p>' : '';
            $blocks .= <<<HTML
<table cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 26px;background:#0a0a0a;">
<tr><td style="padding:20px 22px;">
<p style="margin:0 0 8px;font-size:12px;letter-spacing:1px;color:#dcff00;font-weight:700;">头条 · {$cat}</p>
<h2 style="margin:0 0 10px;font-size:22px;line-height:1.35;"><a href="{$url}" style="color:#ffffff;text-decoration:none;">{$title}</a></h2>
<p style="margin:0;color:#e8e6df;line-height:1.6;font-size:15px;">{$summary}</p>
<p style="margin:14px 0 0;"><a href="{$url}" style="display:inline-block;background:#dcff00;color:#0a0a0a;font-weight:700;text-decoration:none;padding:9px 16px;">阅读全文 →</a></p>
</td></tr></table>
{$whyHtml}
HTML;
            if ($whyHtml !== '') {
                $blocks .= '<div style="height:18px;"></div>';
            }
            $blocks .= $sponsorHtml;
            continue;
        }
        $line = $h(trim((string) ($a['dek'] ?: $a['brief'])));
        $n = $i + 1;
        $blocks .= <<<HTML
<table cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 18px;">
<tr><td width="34" valign="top" style="font-size:20px;font-weight:900;color:#0a0a0a;padding-top:2px;">{$n}</td>
<td valign="top" style="border-left:3px solid #dcff00;padding-left:12px;">
<p style="margin:0 0 3px;font-size:12px;color:#777;">{$cat}</p>
<p style="margin:0 0 4px;font-size:17px;line-height:1.4;font-weight:700;"><a href="{$url}" style="color:#0a0a0a;text-decoration:none;">{$title}</a></p>
<p style="margin:0;font-size:14px;line-height:1.5;color:#555;">{$line}</p>
</td></tr></table>
HTML;
    }

    $subject = $h($digest['subject']);
    $intro = $h($digest['intro']);
    $moreUrl = $h($digest['more']['url'] . $utm);
    $moreLabel = $h($digest['more']['label']);
    $host = $h(site_host());
    $unsub = function_exists('generate_unsubscribe_token')
        ? $h($base . '/unsubscribe?token=' . rawurlencode(generate_unsubscribe_token($email)))
        : '';
    $prefs = $h($base . '/account/preferences');
    $timing = '';
    if ($unsub !== '') {
        $zone = (string) ($digest['timezone'] ?? '');
        $change = '<a href="' . $h(send_time_url($email)) . '" style="color:#dcff00;">';
        $timing = '按' . $h(timezone_name($zone)) . '早上 ' . $h(digest_settings()['send_time']) . ' 发送 · '
            . ($zone === '' ? '不在中国？' . $change . '改成你的当地时间</a>' : $change . '更改时区</a>') . '<br>';
    }
    $unsubLink = $unsub !== '' ? ' · <a href="' . $unsub . '" style="color:#dcff00;">一键退订</a>' : '';

    return <<<HTML
<!doctype html>
<html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{$subject}</title></head>
<body style="margin:0;padding:0;background:#f6f4ee;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'PingFang SC','Microsoft YaHei',sans-serif;">
<span style="display:none;max-height:0;overflow:hidden;">{$intro}</span>
<table cellpadding="0" cellspacing="0" border="0" width="100%" style="background:#f6f4ee;padding:24px 0;">
<tr><td align="center">
<table cellpadding="0" cellspacing="0" border="0" width="600" style="max-width:600px;width:100%;background:#ffffff;border:2px solid #0a0a0a;">
<tr><td style="padding:22px 26px;border-bottom:2px solid #0a0a0a;">
<p style="margin:0;font-size:12px;letter-spacing:2px;color:#666;font-weight:700;">{$label} · MONEY TIDE</p>
<p style="margin:10px 0 0;font-size:15px;line-height:1.6;color:#222;">{$intro}</p>
</td></tr>
<tr><td style="padding:22px 26px 8px;">
{$blocks}
<p style="margin:6px 0 18px;text-align:center;"><a href="{$moreUrl}" style="color:#0a0a0a;font-weight:700;border-bottom:2px solid #dcff00;text-decoration:none;">{$moreLabel} →</a></p>
</td></tr>
<tr><td style="padding:16px 26px;background:#0a0a0a;color:#f6f4ee;font-size:12px;line-height:1.7;text-align:center;">
钱潮 Money Tide · <a href="{$base}" style="color:#dcff00;text-decoration:none;">{$host}</a><br>
<a href="{$prefs}" style="color:#dcff00;">调整邮件频率和栏目</a>{$unsubLink}<br>
{$timing}
<span style="color:#999;">内容仅供参考，不构成投资、税务或法律建议。</span>
</td></tr>
</table>
</td></tr></table>
</body></html>
HTML;
}

/** Has this reader already had today's email? $rows = their sends of the last 8 days, $now on their clock. */
function digest_already_sent(array $rows, string $kind, string $zone, DateTimeImmutable $now, int $dbNow): bool
{
    foreach ($rows as $row) {
        $sameDay = (string) $row['digest_date'] === $now->format('Y-m-d') && (clean_timezone($row['timezone']) ?: DIGEST_TZ) === $zone;
        if ($row['status'] !== 'sent') {
            if ($sameDay && $row['status'] === 'failed' && (int) $row['attempts'] >= 3) {
                return true;
            }
            continue;
        }
        // The time checks cover readers who changed their zone since the last email.
        $hours = ($dbNow - (int) strtotime((string) $row['updated_at'])) / 3600;
        if ($sameDay || $hours < 6 || ($kind === 'weekly' && $row['kind'] === 'weekly' && $hours < 120)) {
            return true;
        }
    }
    return false;
}

/**
 * Run the digest. $opts: dry_run (bool, build only), force (ignore send time),
 * only_email (one reader), time_budget (seconds, default 250), now (tests: a moment).
 */
function run_digest(array $opts = []): array
{
    ensure_digest_schema();
    $s = digest_settings();
    $clock = ($opts['now'] ?? null) instanceof DateTimeImmutable ? $opts['now'] : digest_now();
    $sum = ['status' => 'ok', 'message' => '', 'readers' => 0, 'waiting' => 0, 'sent' => 0, 'failed' => 0,
        'deferred' => 0, 'already' => 0, 'no_articles' => 0, 'not_today' => 0, 'previews' => [], 'by_kind' => ['daily' => 0, 'weekly' => 0, 'alert' => 0]];
    $dry = !empty($opts['dry_run']);

    if (!$s['enabled'] && !$dry) {
        return ['status' => 'off', 'message' => '个性化早报已关闭（config.php → digest.enabled）。'] + $sum;
    }
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return ['status' => 'error', 'message' => '数据库未连接。'] + $sum;
    }

    // Fixed windows ending at the reader's send time, so everyone in a zone gets the
    // same edition no matter which hourly run actually delivers it.
    // 'window_end' => 'now' (previews / manual catch-up) uses the latest 24h up to
    // this moment instead of the fixed edition window, so admins see fresh content.
    $pools = [];
    $pool = static function (string $span, DateTimeImmutable $end) use (&$pools): array {
        return $pools[$span . $end->getTimestamp()] ??= digest_article_pool($end->modify('-' . $span), $end);
    };
    $readers = digest_readers();
    if (!empty($opts['only_email'])) {
        $only = strtolower(trim((string) $opts['only_email']));
        $readers = array_values(array_filter($readers, static fn ($r) => $r['email'] === $only));
        if (!$readers) { // preview for a non-subscriber address: treat as daily, all channels
            $readers = [['email' => $only, 'frequency' => 'daily', 'timezone' => '', 'channels' => []]];
        }
    }
    $sum['readers'] = count($readers);

    $done = [];
    try {
        $st = $pdo->prepare('SELECT email, digest_date, timezone, kind, status, attempts, updated_at FROM digest_sends WHERE digest_date >= :d');
        $st->execute(['d' => $clock->modify('-8 days')->format('Y-m-d')]);
        foreach ($st->fetchAll() ?: [] as $r) {
            $done[(string) $r['email']][] = $r;
        }
    } catch (Throwable $exception) {
        // Without the send log we can't tell who already has today's email.
        return ['status' => 'error', 'message' => '读不到发送记录，这次不发送。'] + $sum;
    }
    $dbNow = isset($opts['now']) ? $clock->getTimestamp() : (int) strtotime((string) $pdo->query('SELECT NOW()')->fetchColumn());

    $budget = $s['daily_cap'] - digest_emails_sent_last_24h();
    $started = microtime(true);
    $timeBudget = (int) ($opts['time_budget'] ?? 250);
    $upsert = $pdo->prepare('INSERT INTO digest_sends (email, digest_date, timezone, kind, status, attempts, story_count, article_ids, subject, message)
        VALUES (:email, :d, :zone, :kind, :status, 1, :n, :ids, :subject, :msg)
        ON DUPLICATE KEY UPDATE timezone = VALUES(timezone), kind = VALUES(kind), status = VALUES(status), attempts = attempts + 1,
            story_count = VALUES(story_count), article_ids = VALUES(article_ids), subject = VALUES(subject), message = VALUES(message)');

    foreach ($readers as $reader) {
        if (!$dry && microtime(true) - $started > $timeBudget) {
            $sum['message'] = '本次运行时间用完，剩余读者由下一次运行继续（不会重复发送）。';
            break;
        }
        $zone = $reader['timezone'] ?: DIGEST_TZ;
        $now = $clock->setTimezone(new DateTimeZone($zone));
        $moment = digest_send_moment($now);
        $kind = digest_kind_for($reader['frequency'], $now);
        if ($kind === null) {
            $sum['not_today']++;
            continue;
        }
        if ((!$dry || !empty($opts['respect_sent'])) && digest_already_sent($done[$reader['email']] ?? [], $kind, $zone, $now, $dbNow)) {
            $sum['already']++;
            continue;
        }
        if (empty($opts['force']) && ($now < $moment || $now >= $moment->setTime(max(DIGEST_LAST_HOUR, (int) $moment->format('G') + 4), 0))) {
            $sum['waiting']++;
            continue;
        }
        if (($opts['window_end'] ?? '') === 'now') {
            $moment = $now;
        }
        $digest = digest_build_for($reader, $kind, $kind === 'weekly' ? ['week' => $pool('7 days', $moment)] : ['day' => $pool('24 hours', $moment)], $moment);
        if ($digest === null) {
            $sum['no_articles']++;
            continue;
        }
        if ($dry) {
            $sum['previews'][] = ['email' => $reader['email'], 'frequency' => $reader['frequency'], 'timezone' => $zone, 'channels' => $reader['channels'],
                'digest' => $digest, 'html' => digest_render_html($digest, $reader['email'])];
            $sum['by_kind'][$kind]++;
            continue;
        }
        $ids = implode(',', array_map(static fn ($a) => (string) $a['id'], $digest['stories']));
        $row = ['email' => $reader['email'], 'd' => $now->format('Y-m-d'), 'zone' => $zone, 'kind' => $kind, 'n' => count($digest['stories']),
            'ids' => substr($ids, 0, 255), 'subject' => mb_substr($digest['subject'], 0, 250, 'UTF-8')];
        if ($budget <= 0) {
            $upsert->execute($row + ['status' => 'deferred', 'msg' => '已达每日发送上限（Brevo 免费额度），明天优先发送。']);
            $sum['deferred']++;
            continue;
        }
        $res = send_email_via_provider($reader['email'], $digest['subject'], digest_render_html($digest, $reader['email']));
        $ok = !empty($res['ok']);
        $upsert->execute($row + ['status' => $ok ? 'sent' : 'failed', 'msg' => mb_substr((string) ($res['message'] ?? ''), 0, 490, 'UTF-8')]);
        if ($ok) {
            $sum['sent']++;
            $sum['by_kind'][$kind]++;
            $budget--;
        } else {
            $sum['failed']++;
        }
        usleep(150000); // gentle on the provider API
    }
    if (function_exists('record_event') && !$dry && ($sum['sent'] + $sum['failed']) > 0) {
        record_event('digest_run', ['source' => $sum['sent'] . ' sent / ' . $sum['failed'] . ' failed / ' . $sum['deferred'] . ' deferred']);
    }
    return $sum;
}

/** Admin overview: last 24 hours, reader mix, recent log. */
function digest_overview(): array
{
    ensure_digest_schema();
    $pdo = db();
    $out = ['today' => ['sent' => 0, 'failed' => 0, 'deferred' => 0], 'mix' => ['daily' => 0, 'weekly' => 0, 'alerts' => 0, 'off' => 0],
        'zones' => [], 'recent' => [], 'sent_24h' => 0];
    if (!$pdo instanceof PDO) {
        return $out;
    }
    try {
        $st = $pdo->query('SELECT status, COUNT(*) n FROM digest_sends WHERE updated_at >= NOW() - INTERVAL 24 HOUR GROUP BY status');
        foreach ($st->fetchAll() ?: [] as $r) {
            $out['today'][(string) $r['status']] = (int) $r['n'];
        }
        $out['recent'] = $pdo->query('SELECT email, digest_date, kind, status, attempts, story_count, subject, message, updated_at
            FROM digest_sends ORDER BY updated_at DESC, id DESC LIMIT 60')->fetchAll() ?: [];
    } catch (Throwable $exception) {
    }
    foreach (digest_readers() as $r) {
        $f = $r['frequency'];
        $out['mix'][$f] = ($out['mix'][$f] ?? 0) + 1;
        $zone = $r['timezone'] === '' ? '还不知道（按北京时间）' : timezone_name($r['timezone']);
        $out['zones'][$zone] = ($out['zones'][$zone] ?? 0) + 1;
    }
    arsort($out['zones']);
    $out['sent_24h'] = digest_emails_sent_last_24h();
    return $out;
}
