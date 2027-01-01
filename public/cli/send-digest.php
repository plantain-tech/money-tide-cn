<?php

declare(strict_types=1);

/**
 * Personalised digest sender (个性化早报) — see src/digest.php.
 *
 * Hostinger cron (every hour at :30 — each reader gets it from the configured
 * send time on their own clock, and never twice on the same day):
 *   30 * * * *  /usr/bin/php /home/uXXXX/domains/kaptainone.com/public_html/moneytidecn-app/public/cli/send-digest.php
 *
 * Options: --dry-run (build + count, send nothing) · --force (ignore send time)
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

@set_time_limit(0);

function digest_out(string $msg): void
{
    fwrite(STDOUT, '[' . digest_now()->format('Y-m-d H:i') . ' 北京] ' . $msg . "\n");
}

$args = array_slice($argv ?? [], 1);
$dry = in_array('--dry-run', $args, true);
$force = in_array('--force', $args, true);

// Overlap lock (a long send can't be doubled up by the next hourly tick).
$lock = function_exists('pipeline_setting') ? pipeline_setting('digest_lock', '') : '';
if (!$dry && $lock !== '' && (time() - (int) strtotime($lock)) < 1500) {
    digest_out('上一次发送仍在进行（' . $lock . '）— 跳过。');
    exit(0);
}
if (!$dry && function_exists('set_pipeline_setting')) {
    set_pipeline_setting('digest_lock', date('Y-m-d H:i:s'));
}

try {
    $r = run_digest(['dry_run' => $dry, 'force' => $force]);
    if (in_array($r['status'], ['off', 'error'], true)) {
        digest_out($r['message']);
    } else {
        digest_out(($dry ? '[试运行] ' : '') . '读者 ' . $r['readers']
            . ' · 已发送 ' . $r['sent'] . '（每日 ' . $r['by_kind']['daily'] . ' / 每周 ' . $r['by_kind']['weekly'] . ' / 提醒 ' . $r['by_kind']['alert'] . '）'
            . ' · 失败 ' . $r['failed'] . ' · 超额顺延 ' . $r['deferred']
            . ' · 今日已发过 ' . $r['already'] . ' · 无新文章 ' . $r['no_articles'] . ' · 今天不发 ' . $r['not_today'] . ' · 不在当地早上 ' . $r['waiting']);
        if ($dry) {
            foreach (array_slice($r['previews'], 0, 5) as $p) {
                digest_out('  预览 ' . $p['email'] . ' → ' . $p['digest']['subject'] . '（' . count($p['digest']['stories']) . ' 条）');
            }
        }
        if ($r['message'] !== '') {
            digest_out($r['message']);
        }
    }
} catch (Throwable $exception) {
    digest_out('ERROR: ' . $exception->getMessage());
}

if (!$dry && function_exists('set_pipeline_setting')) {
    set_pipeline_setting('digest_lock', '');
}

// Tell the admin about new drafts and what guest reviewers said; while the admin is away, invite the guests.
if (!$dry) {
    foreach (['send_review_news', ...(review_mail_settings()['mode'] === 'daily' ? ['send_review_reminder'] : []), 'run_review_plan'] as $job) {
        try {
            $report = $job();
            if ($report !== '') {
                digest_out($report);
            }
        } catch (Throwable $exception) {
            digest_out('审稿提醒：' . $exception->getMessage());
        }
    }
}

// New customers, renewals and cancellations.
if (!$dry && payments_mode() !== 'off') {
    try {
        digest_out(sync_service_orders()['message']);
    } catch (Throwable $exception) {
        digest_out('网上收款：' . $exception->getMessage());
    }
}

// This job runs every hour, so it also catches up on article pictures.
if (!$dry) {
    try {
        digest_out(article_images_report(run_article_images(10, 90)));
    } catch (Throwable $exception) {
        digest_out('图片：' . $exception->getMessage());
    }
}

// 小红书 notes for newly approved guides.
if (!$dry) {
    try {
        $report = xhs_prepare_work();
        if ($report !== '') {
            digest_out($report);
        }
    } catch (Throwable $exception) {
        digest_out('小红书笔记：' . $exception->getMessage());
    }
}

// Company names and stock codes in older articles, after the list changed.
if (!$dry && company_scan_state()['done'] === '') {
    $scan = company_scan(240);
    digest_out('公司与人名：看了 ' . $scan['looked'] . ' 条，改了 ' . $scan['changed'] . ' 条' . ($scan['done'] !== '' ? '，已全部完成。' : '，下次继续。'));
}

// 自动发布, when it is switched on: retries what couldn't be checked before, and the 24-hour rule.
if (!$dry) {
    $report = run_auto_publish();
    if ($report !== '') {
        digest_out($report);
    }
}

// A model test queued at /admin/ai-compare; last, because it can take a while.
if (!$dry) {
    try {
        $report = ai_compare_work();
        if ($report !== '') {
            digest_out($report);
        }
    } catch (Throwable $exception) {
        digest_out('模型对比：' . $exception->getMessage());
    }
}
exit(0);
