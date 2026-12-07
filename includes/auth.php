<?php
/**
 * Authentication, authorization, and CSRF protection helpers.
 */

/**
 * Load the currently logged-in website user fresh from DB on each request.
 * If the user does not exist or is banned, log out the website session immediately.
 *
 * @return array<string, mixed>|null
 */
function current_user(bool $refresh = false): ?array
{
    static $loaded = false;
    static $cachedUser = null;

    if ($loaded && !$refresh) {
        return $cachedUser;
    }
    $loaded = true;
    $cachedUser = null;

    if (empty($_SESSION['user_id'])) {
        return null;
    }

    global $pdo;
    $userId = (int) $_SESSION['user_id'];

    $stmt = $pdo->prepare(
        'SELECT id, name, email, role, admin_permissions, avatar, bio, karma, points, status, last_login_at, created_at
         FROM users
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if (!$user) {
        logout_user();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
            session_regenerate_id(true);
        }
        return null;
    }

    if ($user['status'] === 'banned') {
        logout_user();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
            session_regenerate_id(true);
        }
        flash_set('error', 'Your account has been suspended.');
        return null;
    }

    $cachedUser = $user;
    return $cachedUser;
}

/**
 * Load the currently logged-in admin/staff user separately from website user sessions.
 *
 * @return array<string, mixed>|null
 */
function current_admin_user(bool $refresh = false): ?array
{
    static $loaded = false;
    static $cachedAdmin = null;

    if ($loaded && !$refresh) {
        return $cachedAdmin;
    }
    $loaded = true;
    $cachedAdmin = null;

    if (empty($_SESSION['admin_user_id'])) {
        return null;
    }

    global $pdo;
    $adminId = (int) $_SESSION['admin_user_id'];

    $stmt = $pdo->prepare(
        'SELECT id, name, email, role, admin_permissions, avatar, bio, karma, points, status, last_login_at, created_at
         FROM users
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->execute([$adminId]);
    $admin = $stmt->fetch();

    if (!$admin || $admin['status'] === 'banned' || !in_array($admin['role'] ?? '', ['admin', 'moderator'], true)) {
        admin_logout_user();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
            session_regenerate_id(true);
        }
        return null;
    }

    $cachedAdmin = $admin;
    return $cachedAdmin;
}

/**
 * Check if a user is currently authenticated.
 */
function is_logged_in(): bool
{
    return current_user() !== null;
}

/**
 * Send no-cache headers for authenticated pages so Back button cannot show stale views after logout.
 */
function send_no_cache_headers(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: Wed, 11 Jan 1984 05:00:00 GMT');
}

/**
 * Require a logged-in user; otherwise redirect to login.php?next=<current path>.
 */
function require_login(): void
{
    send_no_cache_headers();

    if (is_logged_in()) {
        return;
    }

    $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $base = base_path();
    if ($base !== '' && strpos($requestUri, $base) === 0) {
        $requestUri = substr($requestUri, strlen($base));
        if ($requestUri === '') {
            $requestUri = '/';
        }
    }

    if (!is_safe_local_next($requestUri)) {
        $requestUri = '/';
    }

    flash_set('error', 'Please log in to continue.');
    redirect('?auth=login&next=' . rawurlencode($requestUri));
}

/**
 * Check if a user has staff access ('admin' or 'moderator').
 */
function is_admin_user(?array $user = null): bool
{
    $u = $user ?? current_admin_user();
    return $u !== null && in_array($u['role'] ?? '', ['admin', 'moderator'], true);
}

/**
 * Available role-based permission keys for admin/moderator staff.
 *
 * @return array<string, array{label: string, desc: string}>
 */
function admin_permission_catalog(): array
{
    return [
        'dashboard'   => ['label' => 'Dashboard',           'desc' => 'View admin summary metrics and live click breakdown'],
        'deals'       => ['label' => 'Deals Moderation',    'desc' => 'Approve, reject, edit, expire, or delete deals'],
        'reports'     => ['label' => 'Reports',             'desc' => 'Review and resolve user-reported deals'],
        'redemptions' => ['label' => 'Gift Redemptions',    'desc' => 'Fulfill or reject user gift card redemptions'],
        'categories'  => ['label' => 'Categories',          'desc' => 'Create, edit, or delete deal categories'],
        'stores'      => ['label' => 'Stores',              'desc' => 'Manage stores and affiliate configuration'],
        'users'       => ['label' => 'Users & Points',      'desc' => 'Manage regular users, points, bans, and alerts'],
        'settings'    => ['label' => 'Settings',            'desc' => 'Edit site name, Amazon tag, Cuelinks, and Ads'],
        'roles'       => ['label' => 'Roles & Staff',       'desc' => 'Create admin/staff accounts and assign permissions'],
        'logs'        => ['label' => 'Activity Log',        'desc' => 'Inspect admin moderation and management audit log'],
    ];
}

/**
 * Resolve effective admin permissions for the given user.
 * Super admins ('admin') automatically get every permission.
 *
 * @return string[]
 */
function user_admin_permissions(?array $user = null): array
{
    $u = $user ?? current_admin_user();
    if (!is_admin_user($u)) {
        return [];
    }

    $allKeys = array_keys(admin_permission_catalog());
    if (($u['role'] ?? '') === 'admin') {
        return $allKeys;
    }

    $raw = $u['admin_permissions'] ?? null;
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $filtered = array_values(array_intersect($allKeys, array_map('strval', $decoded)));
            if (!in_array('dashboard', $filtered, true)) {
                array_unshift($filtered, 'dashboard');
            }
            return $filtered;
        }
    }

    return ['dashboard', 'deals', 'reports'];
}

/**
 * Check whether an admin/moderator holds a specific permission key.
 */
function has_admin_permission(string $permission, ?array $user = null): bool
{
    return in_array($permission, user_admin_permissions($user), true);
}

/**
 * Require staff access and optional specific permission; redirect unauthenticated visitors to admin/login.php.
 */
function require_admin(?string $requiredPermission = null): void
{
    send_no_cache_headers();

    $user = current_admin_user();
    if (!$user) {
        flash_set('error', 'Please log in with admin credentials.');
        redirect('admin/login.php');
    }

    if (!is_admin_user($user) || ($requiredPermission !== null && !has_admin_permission($requiredPermission, $user))) {
        http_response_code(403);
        require __DIR__ . '/../403.php';
        exit;
    }
}

/**
 * Record an admin/moderator action in admin_logs for accountability.
 */
function log_admin_action(string $action, string $targetType, ?int $targetId = null, string $details = ''): void
{
    $admin = current_admin_user();
    if (!$admin || empty($admin['id'])) {
        return;
    }

    global $pdo;
    try {
        $ipHash = hash('sha256', client_ip() . APP_SECRET);
        $pdo->prepare(
            'INSERT INTO admin_logs (admin_id, action, target_type, target_id, details, ip_hash)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([
            (int) $admin['id'],
            mb_substr(trim($action), 0, 60, 'UTF-8'),
            mb_substr(trim($targetType), 0, 40, 'UTF-8'),
            $targetId !== null && $targetId > 0 ? $targetId : null,
            $details !== '' ? mb_substr(trim($details), 0, 255, 'UTF-8') : null,
            $ipHash,
        ]);
    } catch (Throwable $e) {
        error_log('log_admin_action failed: ' . $e->getMessage());
    }
}

/**
 * Get or generate the per-session CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Return a hidden HTML input containing the CSRF token.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify a submitted CSRF token using constant-time comparison.
 */
function csrf_check(?string $token = null): bool
{
    $submitted = $token ?? ($_POST['csrf_token'] ?? '');
    if (!is_string($submitted) || $submitted === '' || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submitted);
}

/**
 * Log a website user in safely with session fixation protection.
 */
function login_user(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    current_user(true);
}

/**
 * Log an admin/staff user into the isolated admin session.
 */
function admin_login_user(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['admin_user_id'] = $userId;
    current_admin_user(true);
}

/**
 * Clear website user session (preserving isolated admin session if active).
 */
function logout_user(): void
{
    unset($_SESSION['user_id']);
    current_user(true);

    if (!empty($_SESSION['admin_user_id'])) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        return;
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?: '/',
                'domain'   => $params['domain'] ?: '',
                'secure'   => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]
        );
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Clear admin/staff session (preserving website user session if active).
 */
function admin_logout_user(): void
{
    unset($_SESSION['admin_user_id']);
    current_admin_user(true);

    if (!empty($_SESSION['user_id'])) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        return;
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?: '/',
                'domain'   => $params['domain'] ?: '',
                'secure'   => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]
        );
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Validate that ?next= is strictly a safe local path starting with a single '/'.
 */
function is_safe_local_next(?string $next): bool
{
    if (!is_string($next) || $next === '') {
        return false;
    }
    if ($next[0] !== '/' || (isset($next[1]) && $next[1] === '/')) {
        return false;
    }
    if (preg_match('/[\x00-\x1F\x7F\\\\]/', $next)) {
        return false;
    }
    $parsed = parse_url($next);
    if ($parsed === false || isset($parsed['scheme']) || isset($parsed['host'])) {
        return false;
    }
    return true;
}

/**
 * Redirect after login to a validated local ?next= path, or to homepage.
 */
function redirect_to_next_or_home(?string $next): never
{
    if (is_safe_local_next($next)) {
        $base = base_path();
        if ($base !== '' && strpos((string) $next, $base . '/') === 0) {
            header('Location: ' . $next);
            exit;
        }
        redirect((string) $next);
    }
    redirect('');
}
