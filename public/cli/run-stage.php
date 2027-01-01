<?php

declare(strict_types=1);

/**
 * Sprint 2 — Relay-style staged pipeline runner (Day 10 follow-up).
 *
 * Instead of one long cron doing the whole pipeline (which runs out of wall-clock
 * time on the slow clustering stage), this runs ONE stage per invocation. Set
 * three staggered crons that hand off through the database like a relay:
 *
 *   run-stage.php ingest       -> ingest news + cluster topics
 *   run-stage.php synthesize   -> write drafts from selected clusters
 *   run-stage.php publish       -> AI gate + publish + assemble 早报 + dispatch
 *
 * Each stage is short, idempotent, resumable, has its own overlap lock, and logs
 * its own run row (trigger "cron:<stage>"). Respects the autopilot kill-switch
 * and per-category pause. CLI-only.
 *
 * Example Hostinger crons (every 30 min, staggered by 10 min):
 *   0,30  * * *  /usr/bin/php /home/uXXXX/.../moneytidecn-app/public/cli/run-stage.php ingest
 *   10,40 * * *  /usr/bin/php /home/uXXXX/.../moneytidecn-app/public/cli/run-stage.php synthesize
 *   20,50 * * *  /usr/bin/php /home/uXXXX/.../moneytidecn-app/public/cli/run-stage.php publish
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Forbidden: CLI only.\n";
    exit;
}

define('PIPELINE_SYSTEM', true);

$base = dirname(__DIR__);
if (!is_dir($base . '/src')) {
    $base = dirname($base);
}
define('APP_BASE_PATH', rtrim($base, DIRECTORY_SEPARATOR));

require_once APP_BASE_PATH . '/src/bootstrap.php';
if (function_exists('apply_content_corrections')) {
    foreach (apply_content_corrections() as $line) {
        echo '更正：' . $line . "\n";
    }
}

@set_time_limit(0);
@ini_set('max_execution_time', '0');

function stage_out(string $msg): void
{
    fwrite(STDOUT, '[' . gmdate('c') . '] ' . $msg . "\n");
    @flush();
}

$stage = isset($argv[1]) ? strtolower(trim((string) $argv[1])) : '';
$valid = ['ingest', 'synthesize', 'publish'];
if (!in_array($stage, $valid, true)) {
    fwrite(STDERR, "Usage: run-stage.php <ingest|synthesize|publish>\n");
    exit(2);
}

$startedAt = microtime(true);
stage_out('stage start: ' . $stage);

if (!autopilot_enabled()) {
    stage_out('autopilot is OFF — skipping. Enable it at /admin/autopilot.');
    log_pipeline_run('cron:' . $stage, 'paused', [], '[' . $stage . '] 自动驾驶已关闭，跳过', 0);
    exit(0);
}

// Per-stage overlap lock (so a slow run can't be doubled up by the next tick).
if (function_exists('ai_provider_status') && function_exists('ai_usage_summary')) {
    $aiP = ai_provider_status();
    $aiU = ai_usage_summary();
    stage_out('AI: ' . (!empty($aiP['ready']) ? 'ready' : 'NOT READY — ' . ($aiP['message'] ?? ''))
        . ' · ' . ($aiP['model'] ?? '') . ' · 今日额度 ' . $aiU['used_today'] . '/' . $aiU['daily_limit']
        . ($aiU['remaining_today'] <= 0 ? ' ⚠ 已用完（config.php → ai.daily_limit）' : ''));
}

if ($stage !== 'publish' && function_exists('gemini_all_exhausted') && gemini_all_exhausted()) {
    // Publishing/assembling needs no new AI calls, so only AI stages stop here.
    stage_out('Gemini 免费额度今日已用完（太平洋时间午夜重置）— 跳过本次 ' . $stage . '，不浪费调用。');
    log_pipeline_run('cron:' . $stage, 'skipped', [], '[' . $stage . '] Gemini 免费额度今日已用完，跳过（北京时间 ' . gemini_reset_time() . ' 重置）', 0);
    exit(0);
}

$lockKey = 'stage_lock_' . $stage;
$lockSince = pipeline_setting($lockKey, '');
if ($lockSince !== '' && (time() - strtotime($lockSince)) < 2400) {
    stage_out('stage "' . $stage . '" already running (since ' . $lockSince . ') — skipping.');
    log_pipeline_run('cron:' . $stage, 'skipped', [], '[' . $stage . '] 上一次仍在运行（' . $lockSince . ' 起），跳过以免重复', 0);
    exit(0);
}
set_pipeline_setting($lockKey, date('Y-m-d H:i:s'));

$budgetSec = $stage === 'ingest' ? 840 : 1200; // the strong models take a minute or two per call
$cfg = pipeline_config();
$elapsed = static fn (): float => microtime(true) - $startedAt;
$skipped = []; // why a channel got no new topics: code => count
$stages = [
    'ingest' => ['new_items' => 0],
    'cluster' => ['clusters' => 0],
    'synthesize' => ['drafts' => 0],
    'assess' => ['auto' => 0, 'review' => 0],
    'publish' => ['articles' => 0],
    'assemble' => ['issues' => 0],
];

try {
    if ($stage === 'ingest') {
        if (function_exists('ingest_all_news_sources')) {
            $r = ingest_all_news_sources(null, 60, 120); // fetch-news.php read most of them minutes ago
            $stages['ingest']['new_items'] = (int) ($r['new_items'] ?? 0);
            stage_out('ingest: +' . $stages['ingest']['new_items'] . ' items (' . (int) ($r['sources'] ?? 0) . ' sources)');
        }
        foreach (channels_for_selection() as $c) {
            if ($elapsed() > $budgetSec) {
                stage_out('budget reached — remaining categories resume next ingest tick.');
                break;
            }
            $slug = (string) $c['slug'];
            $life = in_life_group($slug); // one call for the whole 北美生活 group
            if (!$life && category_paused($slug)) {
                stage_out('cluster ' . $slug . ': paused — skipped');
                continue;
            }
            $cr = cluster_news_for_category($slug);
            $stages['cluster']['clusters'] += (int) ($cr['clusters'] ?? 0);
            if (empty($cr['clusters'])) {
                $why = $life ? 'life' : (string) ($cr['code'] ?? '');
                $skipped[$why] = ($skipped[$why] ?? 0) + 1;
            }
            stage_out('cluster ' . ($life ? '北美生活' : $slug) . ': +' . (int) ($cr['clusters'] ?? 0)
                . (($life || empty($cr['ok'])) && !empty($cr['message']) ? ' · ' . $cr['message'] : ''));
            sleep(2);
        }
    } elseif ($stage === 'synthesize') {
        $limit = max(1, (int) $cfg['synthesize_limit']);
        // Round-robin across categories (best-scored first within each), so the
        // limited daily AI budget covers every channel instead of whichever
        // category happens to score highest.
        $byCat = [];
        foreach (story_clusters(['status' => 'selected']) as $cl) {
            if (empty($cl['draft_id'])) {
                $byCat[(string) $cl['category_slug']][] = (int) $cl['id'];
            }
        }
        // 北美生活 first: at most three a day, and other channels must not use up their turn.
        uksort($byCat, static fn (string $a, string $b): int => in_life_group($b) <=> in_life_group($a));
        $ids = [];
        while (count($ids) < $limit && $byCat) {
            foreach (array_keys($byCat) as $cat) {
                if (count($ids) >= $limit) {
                    break;
                }
                $ids[] = array_shift($byCat[$cat]);
                if (!$byCat[$cat]) {
                    unset($byCat[$cat]);
                }
            }
        }
        stage_out('synthesize: ' . count($ids) . ' clusters queued');
        $stages['synthesize']['queued'] = count($ids);
        foreach ($ids as $cid) {
            if ($elapsed() > $budgetSec) {
                stage_out('budget reached during synthesis — remaining resume next tick.');
                break;
            }
            if (function_exists('ai_usage_allowed') && !ai_usage_allowed()) {
                stage_out('AI 额度已用完 — 剩余选题下次再写。');
                break;
            }
            $sr = synthesize_cluster_to_draft($cid);
            if (!empty($sr['ok']) && ($sr['code'] ?? '') !== 'exists') {
                $stages['synthesize']['drafts']++;
            }
            stage_out('synthesize #' . $cid . ': ' . ($sr['message'] ?? ''));
            sleep(2);
        }
    } elseif ($stage === 'publish') {
        if (function_exists('assess_pending_drafts')) {
            $r = assess_pending_drafts((int) $cfg['assess_limit']);
            $stages['assess']['auto'] = (int) ($r['auto'] ?? 0);
            $stages['assess']['review'] = (int) ($r['review'] ?? 0);
            stage_out('assess: ' . $stages['assess']['auto'] . ' auto / ' . $stages['assess']['review'] . ' review');
            stage_out('利好/利空: 补填 ' . (int) ($r['signals'] ?? 0) . ' 篇');
        }
        $auto = run_auto_publish(12, 900); // '' when the switch on the review desk is off
        if ($auto !== '') {
            stage_out($auto);
        }
        if (function_exists('run_auto_publish_and_assemble')) {
            $r = run_auto_publish_and_assemble((int) $cfg['publish_limit']);
            $stages['publish']['articles'] = (int) ($r['publish']['ok'] ?? 0);
            $stages['assemble']['issues'] = (int) ($r['assemble']['issues'] ?? 0);
            stage_out('publish: ' . $stages['publish']['articles'] . ' articles / ' . $stages['assemble']['issues'] . ' issues (+dispatch)');
            // Surface why any approved draft failed to publish (was hidden before,
            // so "发布 0" gave no clue). Failed drafts are auto-routed to 人工审核.
            foreach ((array) ($r['publish']['details'] ?? []) as $d) {
                if (empty($d['ok'])) {
                    stage_out('  ⚠ draft #' . ($d['draft_id'] ?? '?') . ' 未发布 → 转人工：' . ($d['message'] ?? ''));
                }
            }
            // Freshness sweep runs inside run_auto_publish_and_assemble; just report it.
            $cl = $r['cleanup'] ?? ['news' => 0, 'clusters' => 0, 'drafts' => 0];
            stage_out('cleanup: 素材 ' . $cl['news'] . ' · 选题 ' . $cl['clusters'] . ' · 草稿 ' . $cl['drafts']);
        }
    }
} catch (Throwable $exception) {
    stage_out('ERROR: ' . $exception->getMessage());
}

// Logging tail (reconnect-safe) — always reached so a row is written.
$duration = (int) round($elapsed());
$summary = sprintf(
    '[%s] 抓取 %d · 聚类 %d · 草稿 %d · 推荐 %d/需细看 %d · 发布 %d · 早报 %d',
    $stage,
    $stages['ingest']['new_items'],
    $stages['cluster']['clusters'],
    $stages['synthesize']['drafts'],
    $stages['assess']['auto'],
    $stages['assess']['review'],
    $stages['publish']['articles'],
    $stages['assemble']['issues']
);

if ($stage === 'ingest' && $stages['cluster']['clusters'] === 0 && $skipped) {
    $reasons = [];
    foreach (['backlog' => '%d 个栏目还有待写的选题', 'thin' => '%d 个栏目新素材太少', 'empty' => '%d 个栏目没有新素材', 'life' => '北美生活今天已选好或没有新素材',
        'ai_error' => '%d 个栏目 AI 没有回应', 'parse' => '%d 个栏目 AI 返回无效', 'quota' => '免费额度用完'] as $code => $text) {
        if (isset($skipped[$code])) {
            $reasons[] = sprintf($text, $skipped[$code]);
        }
    }
    $summary .= $reasons ? ' · 没选新题：' . implode('，', $reasons) : '';
}

db(true);
log_pipeline_run('cron:' . $stage, 'ok', $stages, $summary, $duration);
set_pipeline_setting('last_run_at', date('Y-m-d H:i:s'));
set_pipeline_setting('last_run_status', 'ok');

if ($stage === 'publish' && function_exists('evaluate_pipeline_health')) {
    try {
        evaluate_pipeline_health(['context' => ['trigger' => 'cron:publish']]);
        if (function_exists('dispatch_pipeline_alerts')) {
            dispatch_pipeline_alerts();
        }
    } catch (Throwable $exception) {
    }
}

set_pipeline_setting($lockKey, ''); // release

// Pictures for articles that don't have one yet (uses no Gemini article quota).
try {
    stage_out(article_images_report(run_article_images(12, 100)));
} catch (Throwable $exception) {
    stage_out('图片：' . $exception->getMessage());
}

stage_out('status: ok');
stage_out('summary: ' . $summary);
stage_out(sprintf('done · %ss', $duration));
exit(0);
