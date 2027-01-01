<?php

declare(strict_types=1);

/** The config.php in use, or ''. */
function app_config_file(?string $found = null): string
{
    static $file = '';
    if ($found !== null) {
        $file = $found;
    }
    return $file;
}

function app_config(?string $key = null, $default = null)
{
    static $config = null;

    if ($config === null) {
        $config = [
            'app_env' => 'production',
            'app_url' => '',
            'db' => [
                'host' => '',
                'name' => '',
                'user' => '',
                'pass' => '',
                'charset' => 'utf8mb4',
            ],
            'admin' => [
                'email' => '',
                'password_hash' => '',
            ],
            'email' => [
                'provider' => 'log',
                'api_key' => '',
                'from_address' => '',
                'from_name' => '钱潮 Money Tide',
                'mailgun_domain' => '',
            ],
            'oauth' => [
                'google' => ['client_id' => '', 'client_secret' => ''],
            ],
            'security' => [
                'unsubscribe_secret' => '',
            ],
        ];

        // Resolve config.php from several locations, first match wins. The point
        // is that config.php holds secrets, is gitignored, and is placed on the
        // server by hand — so if it lives INSIDE the git-deployed app folder, a
        // "clean" style deploy (git reset/clean, or a fresh re-clone) can wipe
        // it. Allowing it to live OUTSIDE that folder (one or two levels up, in
        // a non-web-served, non-git directory) makes it survive every deploy.
        //
        //   1. $MONEYTIDE_CONFIG env var (explicit override, if ever set)
        //   2. <app>/config.php                  (in-repo — convenient)
        //   3. <parent>/moneytide-config.php     (above the app folder)
        //   4. <grandparent>/moneytide-config.php (domain root — safest)
        $candidates = [];
        $envCfg = getenv('MONEYTIDE_CONFIG');
        if (is_string($envCfg) && $envCfg !== '') {
            $candidates[] = $envCfg;
        }
        $candidates[] = APP_BASE_PATH . '/config.php';
        $parent = dirname(APP_BASE_PATH);
        if ($parent !== '' && $parent !== APP_BASE_PATH) {
            // Accept either filename at the outside locations, so the file is
            // found whether it's named config.php or moneytide-config.php.
            $candidates[] = $parent . '/moneytide-config.php';
            $candidates[] = $parent . '/config.php';
            $grand = dirname($parent);
            if ($grand !== '' && $grand !== $parent) {
                $candidates[] = $grand . '/moneytide-config.php';
                $candidates[] = $grand . '/config.php';
            }
        }
        foreach ($candidates as $configFile) {
            if (is_file($configFile)) {
                $loaded = require $configFile;
                app_config_file($configFile);
                if (is_array($loaded)) {
                    $config = array_replace_recursive($config, $loaded);
                    $config['_config_dir'] = dirname((string) $configFile);
                }
                break;
            }
        }
    }

    if ($key === null) {
        return $config;
    }

    $value = $config;
    foreach (explode('.', $key) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }

    return $value;
}

function app_url(string $path = ''): string
{
    $baseUrl = rtrim((string) app_config('app_url', ''), '/');

    // If app_url isn't configured, derive an absolute base from the current
    // request. Crawlers (X/Facebook/WeChat/知乎) REQUIRE an absolute og:image
    // URL, and canonical/og:url should be absolute too — so we must never emit
    // a relative URL here just because config.php happens to omit app_url.
    if ($baseUrl === '') {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host !== '') {
            $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
                || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443');
            $baseUrl = ($https ? 'https://' : 'http://') . $host;
        } elseif (defined('DEFAULT_SITE_URL')) {
            // CLI/cron (no HTTP_HOST): Telegram/X/email links must still be absolute.
            $baseUrl = DEFAULT_SITE_URL;
        }
    }

    $path = '/' . ltrim($path, '/');

    return $baseUrl === '' ? $path : $baseUrl . $path;
}

// The production site address. Used only when neither config.php's app_url nor
// a web request can tell us (e.g. a cron job with a minimal config). Change the
// site's domain HERE and in config.php — nothing else hardcodes it.
const DEFAULT_SITE_URL = 'https://moneytidecn.kaptainone.com';

// Old hosts that should 301 to the current site. Flip LEGACY_REDIRECT_ENABLED
// on only once the new domain is live and verified.
const LEGACY_SITE_HOSTS = ['moneytidecn.avanturadeals.com'];
const LEGACY_REDIRECT_ENABLED = true;

/** Absolute site base URL with no trailing slash, e.g. https://moneytidecn.kaptainone.com */
function site_base_url(): string
{
    $base = rtrim(app_url(''), '/');
    return preg_match('#^https?://#i', $base) ? $base : DEFAULT_SITE_URL;
}

/** Bare host of the site, e.g. moneytidecn.kaptainone.com */
function site_host(): string
{
    return (string) (parse_url(site_base_url(), PHP_URL_HOST) ?: parse_url(DEFAULT_SITE_URL, PHP_URL_HOST));
}
