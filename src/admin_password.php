<?php

declare(strict_types=1);

/**
 * The editor changes their own password at /admin/password.
 *
 * The first password comes from config.php, which the site never writes to. A changed one is kept
 * (hashed) in admin_passwords and replaces it. Forgotten password: put a new admin.password_hash in
 * config.php. config_mark then no longer fits, so the saved one is ignored and config.php counts again.
 */
const ADMIN_PASSWORD_MIN = 10;

/** The password hash that counts now. Throws when the database cannot say, so an old password never slips through. The mark goes into the session: once the password changes, sessions with an older mark are signed out. @return array{hash:string, changed_at:string, mark:string} */
function admin_password(array $user): array
{
    $email = strtolower(trim((string) ($user['email'] ?? '')));
    $pdo = db();
    if ((int) ($user['id'] ?? 0) > 0) {
        if (!$pdo instanceof PDO) {
            throw new RuntimeException('no database');
        }
        $statement = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $statement->execute([(int) $user['id']]);
        $hash = (string) $statement->fetchColumn();
        return ['hash' => $hash, 'changed_at' => '', 'mark' => admin_password_mark($hash)];
    }

    $config = hash_equals(strtolower((string) app_config('admin.email', '')), $email) ? (string) app_config('admin.password_hash', '') : '';
    $first = ['hash' => $config, 'changed_at' => '', 'mark' => admin_password_mark(admin_config_hash_fixed() ? $config : 'not fixed')];
    if (!$pdo instanceof PDO) {
        if ((string) app_config('db.host', '') === '') {
            return $first; // a new site without a database yet
        }
        throw new RuntimeException('no database');
    }
    try {
        $statement = $pdo->prepare('SELECT password_hash, config_mark, changed_at FROM admin_passwords WHERE email = ?');
        $statement->execute([$email]);
        $saved = $statement->fetch();
    } catch (PDOException $exception) {
        if ((string) $exception->getCode() === '42S02') {
            return $first; // never changed: the table is made on the first change
        }
        throw $exception;
    }
    if ($config !== '' && $saved && (hash_equals((string) $saved['config_mark'], hash('sha256', $config)) || ($saved['config_mark'] === 'not fixed' && !admin_config_hash_fixed()))) {
        return ['hash' => (string) $saved['password_hash'], 'changed_at' => (string) $saved['changed_at'], 'mark' => admin_password_mark((string) $saved['password_hash'])];
    }
    return $first;
}

/** False when config.php calls password_hash() itself: then the hash is new on every page and cannot be compared. */
function admin_config_hash_fixed(): bool
{
    static $fixed = null;
    if ($fixed === null) {
        $file = app_config_file();
        $again = $file !== '' ? require $file : [];
        $fixed = (string) ($again['admin']['password_hash'] ?? '') === (string) app_config('admin.password_hash', '');
    }
    return $fixed;
}

function admin_password_mark(string $hash): string
{
    return substr(hash('sha256', 'session|' . $hash), 0, 24);
}

function admin_session_valid(array $user): bool
{
    static $checked = [];
    $mark = (string) ($user['pw'] ?? '');
    $key = ($user['id'] ?? 0) . '|' . ($user['email'] ?? '') . '|' . $mark;
    if (!isset($checked[$key])) {
        try {
            $now = admin_password($user);
            // Sessions from before this feature have no mark; they stay until the first change.
            $checked[$key] = $mark === '' ? $now['changed_at'] === '' : hash_equals($now['mark'], $mark);
        } catch (Throwable $exception) {
            return true; // a short database problem should not sign the editor out
        }
    }
    return $checked[$key];
}

/** '' when changed, else what is wrong. */
function change_admin_password(array $user, string $current, string $new, string $repeat): string
{
    start_session();
    $tries = array_filter((array) ($_SESSION['password_tries'] ?? []), static fn ($at): bool => (int) $at > time() - 900);
    if (count($tries) >= 5) {
        return '当前密码输错太多次。请过 15 分钟再试。';
    }
    if ($current === '' || $new === '' || $repeat === '') {
        return '请把三个框都填上。';
    }
    try {
        $hash = admin_password($user)['hash'];
    } catch (Throwable $exception) {
        return '数据库暂时连不上，密码没有改。请稍后再试。';
    }
    if ($hash === '' || !password_verify($current, $hash)) {
        $_SESSION['password_tries'] = [...$tries, time()];
        return '当前密码不正确。';
    }
    if ($new !== $repeat) {
        return '两次输入的新密码不一样。';
    }
    if (mb_strlen($new, 'UTF-8') < ADMIN_PASSWORD_MIN) {
        return '新密码至少要 ' . ADMIN_PASSWORD_MIN . ' 个字符。';
    }
    if (strlen($new) > 72 || str_contains($new, "\0")) {
        return '新密码太长了，最多 72 个字符（一个汉字算 3 个）。';
    }
    if (password_verify($new, $hash)) {
        return '新密码不能和当前密码相同。';
    }
    $email = strtolower((string) ($user['email'] ?? ''));
    $plain = strtolower($new);
    if ($plain === $email || str_starts_with($plain, explode('@', $email)[0]) || preg_match('/^(?:(.)\1+|\d+|(?:password|passw0rd|qwerty|admin|letmein|moneytide|abc)[\d!@#$%.]*)$/', $plain)) {
        return '这个密码太容易猜到，请换一个。';
    }

    $newHash = password_hash($new, PASSWORD_DEFAULT);
    try {
        if ((int) ($user['id'] ?? 0) > 0) {
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, (int) $user['id']]);
        } else {
            db()->exec('CREATE TABLE IF NOT EXISTS admin_passwords (
                email VARCHAR(190) NOT NULL PRIMARY KEY,
                password_hash VARCHAR(255) NOT NULL,
                config_mark CHAR(64) NOT NULL,
                changed_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            db()->prepare('INSERT INTO admin_passwords (email, password_hash, config_mark, changed_at) VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), config_mark = VALUES(config_mark), changed_at = VALUES(changed_at)')
                ->execute([$email, $newHash, admin_config_hash_fixed() ? hash('sha256', (string) app_config('admin.password_hash', '')) : 'not fixed', gmdate('Y-m-d H:i:s')]);
        }
    } catch (Throwable $exception) {
        error_log('admin password: ' . $exception->getMessage());
        return '没有保存成功，密码没有改。请稍后再试。';
    }
    unset($_SESSION['password_tries']);
    session_regenerate_id(true);
    $_SESSION['user']['pw'] = admin_password_mark($newHash);
    return '';
}
