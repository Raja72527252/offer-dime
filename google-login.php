<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (!google_oauth_is_configured()) {
    flash_set('error', 'Google Login is not configured yet. Please set Client ID and Secret in Admin Settings.');
    redirect('?auth=login');
}

$rawNext = (string) ($_GET['next'] ?? '');
$safeNext = is_safe_local_next($rawNext) ? $rawNext : '';
if ($safeNext !== '') {
    $_SESSION['google_oauth_next'] = $safeNext;
} else {
    unset($_SESSION['google_oauth_next']);
}

$nonce = bin2hex(random_bytes(16));
$exp = time() + 600;
$statePayload = $nonce . '|' . $exp . '|' . $safeNext;
$state = $nonce . '.' . hash_hmac('sha256', $statePayload, APP_SECRET);
$_SESSION['google_oauth_state'] = $state;

// Backup signed HttpOnly cookie ensures state validates cleanly even if CDN/cross-site session restarts
$cookiePayload = base64_encode(json_encode(['n' => $nonce, 'e' => $exp, 'nx' => $safeNext, 's' => $state]));
$isHttps = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
);
setcookie('od_goauth_state', $cookiePayload, [
    'expires'  => $exp,
    'path'     => '/',
    'domain'   => '',
    'secure'   => $isHttps && defined('APP_ENV') && in_array(APP_ENV, ['live', 'production'], true),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_write_close();

header('Location: ' . google_oauth_auth_url($state));
exit;
