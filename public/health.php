<?php

header('Content-Type: application/json; charset=utf-8');

// Allow a post-deploy OPcache flush so freshly mirrored files take effect
// immediately (Hostinger can otherwise serve stale compiled bytecode). Harmless
// to call — it only clears the bytecode cache, never any data.
$flushed = false;
if (isset($_GET['oc']) && function_exists('opcache_reset')) {
    $flushed = @opcache_reset();
}

// One-time content corrections (reader reports) — applied right after a deploy
// when the deploy check calls ?oc=1. Each correction runs once; later calls are no-ops.
$corrections = [];
$names = null; // company names and codes in older content, continued on each call until done
if (isset($_GET['oc'])) {
    try {
        $basePath = is_dir(dirname(__DIR__) . '/src') ? dirname(__DIR__) : __DIR__;
        if (!defined('APP_BASE_PATH')) {
            define('APP_BASE_PATH', rtrim($basePath, DIRECTORY_SEPARATOR));
        }
        ob_start();
        require_once APP_BASE_PATH . '/src/bootstrap.php';
        ob_end_clean();
        $corrections = function_exists('apply_content_corrections') ? apply_content_corrections() : [];
        @set_time_limit(60);
        $names = function_exists('company_scan') ? array_intersect_key(company_scan(20), ['looked' => 1, 'changed' => 1, 'done' => 1]) : null;
    } catch (Throwable $exception) {
        $corrections = ['error' => 'corrections skipped'];
    }
}

echo json_encode([
    'status' => 'ok',
    'app' => 'money-tide',
    'release' => 'auto-publish-1',
    'corrections' => $corrections,
    'names' => $names,
    'opcache_flushed' => $flushed,
    'checked_at' => gmdate('c'),
], JSON_UNESCAPED_SLASHES);
