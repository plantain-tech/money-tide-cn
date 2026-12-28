<?php

declare(strict_types=1);

/**
 * Every reader gets the newsletter at 07:30 where they live.
 *
 * The time zone comes from the reader's own device (public.js puts it in the
 * mt_tz cookie), so a VPN doesn't change it. It is stored on the subscriber the
 * first time we see it; after that only the reader changes it, on the
 * preferences page or through the link in every email. Unknown = Beijing time.
 */

/** Zones offered in the menus: id => [name used in sentences, menu text]. */
function reader_timezones(): array
{
    return [
        'Asia/Shanghai' => ['北京时间', '中国大陆（北京时间）'],
        'Asia/Hong_Kong' => ['香港时间', '香港'],
        'Asia/Macau' => ['澳门时间', '澳门'],
        'Asia/Taipei' => ['台北时间', '台湾（台北）'],
        'America/New_York' => ['纽约时间', '美国东部（纽约、波士顿、华盛顿）'],
        'America/Chicago' => ['芝加哥时间', '美国中部（芝加哥、休斯敦、达拉斯）'],
        'America/Denver' => ['丹佛时间', '美国山区（丹佛、盐湖城）'],
        'America/Phoenix' => ['凤凰城时间', '美国亚利桑那（凤凰城）'],
        'America/Los_Angeles' => ['洛杉矶时间', '美国西部（洛杉矶、旧金山、西雅图）'],
        'America/Anchorage' => ['阿拉斯加时间', '美国阿拉斯加'],
        'Pacific/Honolulu' => ['夏威夷时间', '美国夏威夷'],
        'America/Toronto' => ['多伦多时间', '加拿大东部（多伦多、蒙特利尔）'],
        'America/Vancouver' => ['温哥华时间', '加拿大西部（温哥华）'],
        'America/Sao_Paulo' => ['圣保罗时间', '巴西（圣保罗）'],
        'Europe/London' => ['伦敦时间', '英国（伦敦）'],
        'Europe/Paris' => ['巴黎时间', '法国（巴黎）'],
        'Europe/Berlin' => ['柏林时间', '德国（柏林）'],
        'Europe/Madrid' => ['马德里时间', '西班牙（马德里）'],
        'Europe/Rome' => ['罗马时间', '意大利（罗马）'],
        'Europe/Warsaw' => ['华沙时间', '波兰（华沙）'],
        'Europe/Moscow' => ['莫斯科时间', '俄罗斯（莫斯科）'],
        'Asia/Dubai' => ['迪拜时间', '阿联酋（迪拜）'],
        'Asia/Singapore' => ['新加坡时间', '新加坡'],
        'Asia/Kuala_Lumpur' => ['吉隆坡时间', '马来西亚（吉隆坡）'],
        'Asia/Bangkok' => ['曼谷时间', '泰国（曼谷）'],
        'Asia/Jakarta' => ['雅加达时间', '印度尼西亚（雅加达）'],
        'Asia/Manila' => ['马尼拉时间', '菲律宾（马尼拉）'],
        'Asia/Tokyo' => ['东京时间', '日本（东京）'],
        'Asia/Seoul' => ['首尔时间', '韩国（首尔）'],
        'Australia/Sydney' => ['悉尼时间', '澳大利亚东部（悉尼、墨尔本）'],
        'Australia/Perth' => ['珀斯时间', '澳大利亚西部（珀斯）'],
        'Pacific/Auckland' => ['奥克兰时间', '新西兰（奥克兰）'],
    ];
}

/** A real zone name, or ''. */
function clean_timezone($value): string
{
    if (!is_string($value) || !preg_match('#^[A-Za-z0-9_+\-]+(/[A-Za-z0-9_+\-]+){0,2}$#', $value) || strlen($value) > 64) {
        return '';
    }
    static $all = null;
    $all ??= array_flip(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC));
    return isset($all[$value]) ? $value : '';
}

/** The visitor's device zone, or '' when the browser didn't say. */
function request_timezone(): string
{
    return clean_timezone($_COOKIE['mt_tz'] ?? '');
}

function timezone_name(string $zone): string
{
    $zone = clean_timezone($zone) ?: 'Asia/Shanghai';
    $city = str_replace('_', ' ', substr((string) strrchr('/' . $zone, '/'), 1));
    return reader_timezones()[$zone][0] ?? '当地时间（' . $city . '）';
}

function timezone_options_html(string $selected): string
{
    $selected = clean_timezone($selected) ?: 'Asia/Shanghai';
    $list = reader_timezones();
    if (!isset($list[$selected])) {
        $list = [$selected => ['', timezone_name($selected)]] + $list;
    }
    $html = '';
    foreach ($list as $id => [, $text]) {
        $html .= '<option value="' . e($id) . '"' . ($id === $selected ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    return $html;
}

function ensure_timezone_column(): bool
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return false;
    }
    try {
        if (!$pdo->query("SHOW COLUMNS FROM subscribers LIKE 'timezone'")->fetch()) {
            $pdo->exec('ALTER TABLE subscribers ADD COLUMN timezone VARCHAR(64) NULL');
        }
        return $ready = true;
    } catch (Throwable $exception) {
        return $ready = false;
    }
}

/** $replace = false only fills an empty zone, so nobody else can change a reader's choice by signing them up again. */
function save_subscriber_timezone(string $email, string $zone, bool $replace): bool
{
    $zone = clean_timezone($zone);
    if ($zone === '' || $email === '' || !ensure_timezone_column()) {
        return false;
    }
    try {
        db()->prepare('UPDATE subscribers SET timezone = :zone WHERE email = :email' . ($replace ? '' : ' AND timezone IS NULL'))
            ->execute(['zone' => $zone, 'email' => strtolower(trim($email))]);
        return true;
    } catch (Throwable $exception) {
        return false;
    }
}

/** null = not a subscriber; '' = zone not known yet. */
function subscriber_timezone(string $email): ?string
{
    if (!ensure_timezone_column()) {
        return null;
    }
    try {
        $statement = db()->prepare('SELECT timezone FROM subscribers WHERE email = :email LIMIT 1');
        $statement->execute(['email' => strtolower(trim($email))]);
        $row = $statement->fetch();
        return $row ? clean_timezone($row['timezone']) : null;
    } catch (Throwable $exception) {
        return null;
    }
}

/** Signed-in readers: fill in the zone once per session (sign-up, Google and older accounts alike). */
function remember_reader_timezone(): void
{
    $zone = request_timezone();
    if ($zone === '' || !isset($_COOKIE[session_name()])) {
        return;
    }
    $email = (string) (reader_session()['email'] ?? '');
    if ($email !== '' && ($_SESSION['tz_checked'] ?? '') !== $email && save_subscriber_timezone($email, $zone, false)) {
        $_SESSION['tz_checked'] = $email;
    }
}

function send_time_url(string $email): string
{
    return site_base_url() . '/send-time?token=' . rawurlencode(generate_unsubscribe_token($email));
}
