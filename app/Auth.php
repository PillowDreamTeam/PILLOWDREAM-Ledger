<?php
declare(strict_types=1);

/**
 * 登录 / 会话 / 权限判断
 */
class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function id(): ?int
    {
        return isset($_SESSION['uid']) ? (int)$_SESSION['uid'] : null;
    }

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        $uid = self::id();
        if (!$uid) {
            return null;
        }
        $user = one('SELECT u.*, r.name AS role_name, r.permissions AS role_permissions
                     FROM users u LEFT JOIN roles r ON r.id = u.role_id
                     WHERE u.id = ? AND u.status = 1', [$uid]);
        if (!$user) {
            self::logout();
            return null;
        }
        $perms = json_decode((string)($user['role_permissions'] ?? ''), true);
        unset($user['role_permissions']);
        $user['role_name'] = $user['role_name'] ?? '未分配';
        $user['permissions'] = is_array($perms) ? $perms : [];
        self::$user = $user;
        return $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function attempt(string $username, string $password): array
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $fails = (int)scalar(
            'SELECT COUNT(*) FROM login_attempts WHERE (ip = ? OR username = ?) AND success = 0 AND created_at > ?',
            [$ip, $username, date('Y-m-d H:i:s', time() - 900)],
            0
        );
        if ($fails >= 8) {
            return [false, '尝试次数过多，请 15 分钟后再试。'];
        }

        $user = one('SELECT * FROM users WHERE username = ?', [$username]);
        $ok = $user && password_verify($password, $user['password_hash']);
        q('INSERT INTO login_attempts (username, ip, success, created_at) VALUES (?,?,?,?)',
            [$username, $ip, $ok ? 1 : 0, now()]);

        if (!$ok) {
            return [false, '用户名或密码不正确。'];
        }
        if ((int)$user['status'] !== 1) {
            return [false, '该账号已被停用，请联系管理员。'];
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            q('UPDATE users SET password_hash = ? WHERE id = ?',
                [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }

        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$user['id'];
        $_SESSION['login_at'] = time();
        q('UPDATE users SET last_login_at = ? WHERE id = ?', [now(), $user['id']]);
        q('DELETE FROM login_attempts WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);

        self::$loaded = false;
        self::$user = null;
        return [true, ''];
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        self::$loaded = false;
        self::$user = null;
    }

    public static function can(string $permission): bool
    {
        $user = self::user();
        if (!$user) {
            return false;
        }
        $perms = $user['permissions'];
        return in_array('*', $perms, true) || in_array($permission, $perms, true);
    }

    public static function isAdmin(): bool
    {
        return self::can('user.manage');
    }
}

function require_login(): void
{
    if (!Auth::check()) {
        $_SESSION['_intended'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect(url('login'));
    }
}

function require_perm(string $permission): void
{
    require_login();
    if (!Auth::can($permission)) {
        http_response_code(403);
        include APP_ROOT . '/app/views/403.php';
        exit;
    }
}
