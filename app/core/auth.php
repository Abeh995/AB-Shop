<?php
/**
 * Admin panel authentication — supports multiple admins and two access levels:
 *   super_admin: full access + managing other admin accounts
 *   admin:       full access except managing admin accounts
 */

function isAdminLoggedIn(): bool
{
    return !empty($_SESSION['admin_id']);
}

function requireAdmin(): void
{
    if (!isAdminLoggedIn()) {
        redirect('login.php');
    }
}

/**
 * Only super_admin is allowed; otherwise redirects to the dashboard with an error message.
 */
function requireSuperAdmin(): void
{
    requireAdmin();
    if (($_SESSION['admin_role'] ?? '') !== 'super_admin') {
        setFlash('error', 'شما دسترسی لازم برای این بخش را ندارید.');
        redirect('index.php');
    }
}

function isSuperAdmin(): bool
{
    return ($_SESSION['admin_role'] ?? '') === 'super_admin';
}

/**
 * File-based admin login rate limiter stored outside the webroot.
 * Enforces both per-(IP, username) and per-IP failure thresholds.
 */
function adminLoginRateLimitFile(): string
{
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR . 'ab_socks_admin_rl_' . substr(md5(__FILE__), 0, 12) . '.json';
}

function getAdminLoginRateLimitKeys(string $username, ?string $ip = null): array
{
    $clientIp = $ip ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $normalizedUser = mb_strtolower(trim($username));
    return [
        'pair' => hash('sha256', 'pair|' . $clientIp . '|' . $normalizedUser),
        'ip'   => hash('sha256', 'ip|' . $clientIp),
    ];
}

function withAdminLoginRateLimitStore(callable $callback)
{
    $file = adminLoginRateLimitFile();
    $fp = @fopen($file, 'c+');
    if (!$fp) {
        [$result] = $callback([]);
        return $result;
    }
    try {
        if (!flock($fp, LOCK_EX)) {
            [$result] = $callback([]);
            return $result;
        }
        rewind($fp);
        $raw = stream_get_contents($fp);
        $store = ($raw !== false && $raw !== '') ? json_decode($raw, true) : [];
        if (!is_array($store)) {
            $store = [];
        }

        $now = time();
        $window = 900; // 15 minutes
        foreach ($store as $key => $entry) {
            if (!is_array($entry) || (($entry['locked_until'] ?? 0) < $now && ($entry['window_start'] ?? 0) + $window < $now)) {
                unset($store[$key]);
            }
        }

        [$result, $updated] = $callback($store);

        if (is_array($updated)) {
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($updated));
            fflush($fp);
        }
        return $result;
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

function getAdminLoginLockoutSeconds(string $username, ?string $ip = null): int
{
    $keys = getAdminLoginRateLimitKeys($username, $ip);
    $now = time();
    return (int) withAdminLoginRateLimitStore(function (array $store) use ($keys, $now) {
        $remaining = 0;
        foreach ([$keys['pair'], $keys['ip']] as $k) {
            $lockedUntil = (int) ($store[$k]['locked_until'] ?? 0);
            if ($lockedUntil > $now) {
                $remaining = max($remaining, $lockedUntil - $now);
            }
        }
        return [$remaining, null];
    });
}

function recordAdminLoginFailure(string $username, ?string $ip = null): void
{
    $keys = getAdminLoginRateLimitKeys($username, $ip);
    $now = time();
    $window = 900;   // 15 minutes
    $lockout = 900;  // 15 minutes
    $limits = [
        $keys['pair'] => 5,
        $keys['ip']   => 15,
    ];

    withAdminLoginRateLimitStore(function (array $store) use ($limits, $now, $window, $lockout) {
        foreach ($limits as $k => $maxAttempts) {
            $entry = $store[$k] ?? ['count' => 0, 'window_start' => $now, 'locked_until' => 0];
            if (($entry['locked_until'] ?? 0) <= $now && ($entry['window_start'] ?? 0) + $window < $now) {
                $entry = ['count' => 0, 'window_start' => $now, 'locked_until' => 0];
            }
            $entry['count'] = (int) $entry['count'] + 1;
            if ($entry['count'] >= $maxAttempts) {
                $entry['locked_until'] = $now + $lockout;
            }
            $store[$k] = $entry;
        }
        return [true, $store];
    });
}

function clearAdminLoginFailures(string $username, ?string $ip = null): void
{
    $keys = getAdminLoginRateLimitKeys($username, $ip);
    withAdminLoginRateLimitStore(function (array $store) use ($keys) {
        unset($store[$keys['pair']]);
        return [true, $store];
    });
}

function attemptAdminLogin(string $username, string $password): bool
{
    $clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    if (getAdminLoginLockoutSeconds($username, $clientIp) > 0) {
        return false;
    }

    $stmt = db()->prepare('SELECT id, username, password_hash, role, is_active FROM admins WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $admin = $stmt->fetch();

    if ($admin && (int)$admin['is_active'] === 1 && password_verify($password, $admin['password_hash'])) {
        clearAdminLoginFailures($username, $clientIp);

        // Prevent session fixation
        session_regenerate_id(true);
        $_SESSION['admin_id'] = $admin['id'];
        $_SESSION['admin_username'] = $admin['username'];
        $_SESSION['admin_role'] = $admin['role'];

        // Track last login session and security audit trail
        try {
            $upStmt = db()->prepare('UPDATE admins SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?');
            $upStmt->execute([$clientIp, $admin['id']]);
        } catch (\Throwable $e) {
            // Non-breaking fallback if migration not yet applied
        }

        if (function_exists('logAdminAction')) {
            logAdminAction((int)$admin['id'], 'login', 'admin', (int)$admin['id'], 'ورود موفق به پنل مدیریت');
        }

        return true;
    }

    recordAdminLoginFailure($username, $clientIp);
    // Small delay to slow down brute-force attacks
    usleep(400000);
    return false;
}

function adminLogout(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}
