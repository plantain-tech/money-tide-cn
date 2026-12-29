<?php

declare(strict_types=1);

/**
 * Live market ticker for the homepage (Yahoo-Finance style): price + absolute
 * change + percent since the previous trading day, whether the market is closed,
 * and a link to the live page. Source: Yahoo Finance public chart endpoint (free, no key; Hong Kong is 15 minutes late).
 * Cached in pipeline_settings for 30–60 s so page loads never block on the API, with graceful fallback so the strip never breaks the page.
 *
 *   market_snapshot(false) → cache-only (page render; never fetches)
 *   market_snapshot(true)  → fetch if stale (the /api endpoint the JS polls)
 */

function market_symbols(): array
{
    return [
        ['key' => 'sp500',  'label' => '标普500',    'symbol' => '^GSPC',   'dec' => 2],
        ['key' => 'nasdaq', 'label' => '纳斯达克',   'symbol' => '^IXIC',   'dec' => 2],
        ['key' => 'dow',    'label' => '道指',       'symbol' => '^DJI',    'dec' => 2],
        ['key' => 'hsi',    'label' => '恒生',       'symbol' => '^HSI',    'dec' => 2],
        ['key' => 'gold',   'label' => '黄金',       'symbol' => 'GC=F',    'dec' => 2],
        ['key' => 'btc',    'label' => '比特币',     'symbol' => 'BTC-USD', 'dec' => 2],
        ['key' => 'brent',  'label' => '布伦特原油', 'symbol' => 'BZ=F',    'dec' => 2],
        ['key' => 'vix',    'label' => 'VIX',        'symbol' => '^VIX',    'dec' => 2],
    ];
}

/** Never-empty placeholder so the ticker always renders. */
function market_snapshot_fallback(): array
{
    $out = [];
    foreach (market_symbols() as $s) {
        $out[$s['key']] = ['label' => $s['label'], 'price' => '—', 'change' => '', 'pct' => '', 'dir' => 0, 'closed' => false, 'asof' => ''];
    }
    return $out;
}

function market_snapshot(bool $allowFetch = false): array
{
    $raw = function_exists('pipeline_setting') ? (string) pipeline_setting('market_snapshot', '') : '';
    $cache = $raw !== '' ? json_decode($raw, true) : null;
    $known = is_array($cache) && !empty($cache['data']) ? $cache['data'] : market_snapshot_fallback();
    $fresh = is_array($cache) && isset($cache['ts']) && (time() - (int) $cache['ts'] < market_refresh_seconds($known) - 2);
    if ($fresh || !$allowFetch || !market_claim_refresh()) {
        return $known;
    }

    $data = market_fetch_yahoo();
    if (!$data) {
        set_pipeline_setting('market_try', (string) (time() + 110)); // source is down or refusing: leave it alone for two minutes
        return $known;
    }
    if (is_array($cache) && !empty($cache['data'])) {
        $data = array_merge($cache['data'], $data); // keep any symbols that failed this round
    }
    if (function_exists('set_pipeline_setting')) {
        set_pipeline_setting('market_snapshot', json_encode(['ts' => time(), 'data' => $data], JSON_UNESCAPED_UNICODE));
    }
    return $data;
}

/** New prices every 30 s while a stock index is trading, every minute otherwise. */
function market_refresh_seconds(array $market): int
{
    foreach (['sp500', 'nasdaq', 'dow', 'hsi'] as $key) {
        if (!empty($market[$key]['time']) && empty($market[$key]['closed'])) {
            return 30;
        }
    }
    return 60;
}

/** Many readers ask at once: only one of them fetches, the others get the prices we have. */
function market_claim_refresh(): bool
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return false;
    }
    try {
        if (pipeline_setting('market_try', '') === '') {
            return set_pipeline_setting('market_try', (string) time());
        }
        $claim = $pdo->prepare("UPDATE pipeline_settings SET setting_value = :now WHERE setting_key = 'market_try' AND setting_value < :before");
        $claim->execute(['now' => (string) time(), 'before' => (string) (time() - 9)]);
        return $claim->rowCount() === 1;
    } catch (Throwable $exception) {
        return false;
    }
}

/** Live detail page for a price. */
function market_page_url(string $key): string
{
    foreach (market_symbols() as $s) {
        if ($s['key'] === $key) {
            return 'https://finance.yahoo.com/quote/' . rawurlencode($s['symbol']) . '/';
        }
    }
    return 'https://finance.yahoo.com/markets/';
}

function market_fetch_yahoo(): array
{
    if (!function_exists('curl_init')) {
        return [];
    }
    $out = [];
    $charts = market_charts(array_column(market_symbols(), 'symbol'));
    foreach (market_symbols() as $s) {
        if (!isset($charts[$s['symbol']])) {
            continue;
        }
        $q = market_quote($s['symbol'], $charts[$s['symbol']]);
        $change = $q['prev'] === null ? null : $q['price'] - $q['prev'];
        $pct = $change === null ? 0.0 : $change / $q['prev'] * 100;
        $dec = (int) $s['dec'];
        $out[$s['key']] = [
            'label' => $s['label'],
            'price' => number_format($q['price'], $dec),
            'change' => $change === null ? '' : ($change >= 0 ? '+' : '') . number_format($change, $dec),
            'pct' => $change === null ? '' : ($pct >= 0 ? '+' : '') . number_format($pct, 2) . '%',
            'dir' => $pct > 0.01 ? 1 : ($pct < -0.01 ? -1 : 0),
            'closed' => market_is_closed($s['symbol'], $q, time()),
            'asof' => beijing_time($q['time'], 'n月j日 H:i'),
            'time' => $q['time'],
        ];
    }
    return $out;
}

/** Ten days of daily closes plus the latest trade per symbol, loaded at the same time; failed ones are left out. */
function market_charts(array $symbols): array
{
    $multi = curl_multi_init();
    $handles = [];
    foreach ($symbols as $symbol) {
        $ch = curl_init('https://query1.finance.yahoo.com/v8/finance/chart/' . rawurlencode($symbol) . '?interval=1d&range=10d');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; MoneyTideBot/1.0)',
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        curl_multi_add_handle($multi, $ch);
        $handles[$symbol] = $ch;
    }
    do {
        $status = curl_multi_exec($multi, $running);
        if ($running && curl_multi_select($multi, 1.0) === -1) {
            usleep(20000);
        }
    } while ($running && $status === CURLM_OK);
    $charts = [];
    foreach ($handles as $symbol => $ch) {
        $chart = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200
            ? (json_decode((string) curl_multi_getcontent($ch), true)['chart']['result'][0] ?? null) : null;
        if (is_array($chart) && (float) ($chart['meta']['regularMarketPrice'] ?? 0) > 0) {
            $charts[$symbol] = $chart;
        }
        curl_multi_remove_handle($multi, $ch);
        curl_close($ch);
    }
    curl_multi_close($multi);
    return $charts;
}

/**
 * @return array{price:float,prev:?float,time:int,opens:int,closes:int}
 * prev is the close of the last trading day before the latest trade. Yahoo's own
 * "previous close" equals the current price once a market has shut, which showed +0.00%.
 */
function market_quote(string $symbol, array $chart): array
{
    $prev = market_previous_close($chart, str_ends_with($symbol, '=F'));
    if ($prev === null && $symbol === 'BZ=F') {
        // Around a contract change Yahoo's price and its history are different months: find the month that has this price.
        $contracts = array_map(static function (int $ahead): string {
            $month = strtotime('first day of +' . $ahead . ' months');
            return 'BZ' . 'FGHJKMNQUVXZ'[(int) date('n', $month) - 1] . date('y', $month) . '.NYM';
        }, [2, 3]);
        foreach (market_charts($contracts) as $contract) {
            if (abs($contract['meta']['regularMarketPrice'] - $chart['meta']['regularMarketPrice']) < 0.1) {
                $prev = market_previous_close($contract, true);
                break;
            }
        }
    }
    $session = $chart['meta']['currentTradingPeriod']['regular'] ?? [];
    return [
        'price' => (float) $chart['meta']['regularMarketPrice'],
        'prev' => $prev,
        'time' => (int) ($chart['meta']['regularMarketTime'] ?? 0),
        'opens' => (int) ($session['start'] ?? 0),
        'closes' => (int) ($session['end'] ?? 0),
    ];
}

/** Null when unknown; for futures also when the history belongs to another contract month. */
function market_previous_close(array $chart, bool $isFuture = false): ?float
{
    $offset = (int) ($chart['meta']['gmtoffset'] ?? 0);
    $price = (float) $chart['meta']['regularMarketPrice'];
    $day = gmdate('Y-m-d', (int) ($chart['meta']['regularMarketTime'] ?? 0) + $offset);
    $prev = null;
    foreach ((array) ($chart['timestamp'] ?? []) as $i => $time) {
        $close = $chart['indicators']['quote'][0]['close'][$i] ?? null;
        if (!is_numeric($close) || $close <= 0) {
            continue;
        }
        $barDay = gmdate('Y-m-d', (int) $time + $offset);
        if ($barDay < $day) {
            $prev = (float) $close;
        } elseif ($isFuture && $barDay === $day && abs($close - $price) > $price * 0.003) {
            return null;
        }
    }
    return $prev;
}

/** Stock indexes keep fixed hours; anything else is closed once it has not traded for 30 minutes. */
function market_is_closed(string $symbol, array $quote, int $now): bool
{
    if (in_array($symbol, ['^GSPC', '^IXIC', '^DJI', '^HSI'], true) && $quote['closes'] > 0 && ($now < $quote['opens'] || $now >= $quote['closes'])) {
        return true;
    }
    return $quote['time'] > 0 && $now - $quote['time'] > 1800;
}
