<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (!google_oauth_is_configured()) {
    flash_set('error', 'Google Login is not configured yet.');
    redirect('?auth=login');
}

if (!empty($_GET['error'])) {
    unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_next']);
    flash_set('error', 'Google sign-in was cancelled or denied.');
    redirect('?auth=login');
}

$state = (string) ($_GET['state'] ?? '');
$expectedState = (string) ($_SESSION['google_oauth_state'] ?? '');
$next = (string) ($_SESSION['google_oauth_next'] ?? '');
unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_next']);

$stateValid = ($state !== '' && $expectedState !== '' && hash_equals($expectedState, $state));

// Fallback verification via HMAC-signed short-lived HttpOnly cookie
if (!$stateValid && $state !== '' && !empty($_COOKIE['od_goauth_state'])) {
    $decodedCookie = json_decode((string) base64_decode((string) $_COOKIE['od_goauth_state'], true), true);
    if (is_array($decodedCookie) && isset($decodedCookie['n'], $decodedCookie['e'], $decodedCookie['nx'], $decodedCookie['s'])) {
        $cNonce = (string) $decodedCookie['n'];
        $cExp = (int) $decodedCookie['e'];
        $cNext = (string) $decodedCookie['nx'];
        $cState = (string) $decodedCookie['s'];
        $expectedHmac = $cNonce . '.' . hash_hmac('sha256', $cNonce . '|' . $cExp . '|' . $cNext, APP_SECRET);
        if ($cExp >= time() && hash_equals($expectedHmac, $cState) && hash_equals($cState, $state)) {
            $stateValid = true;
            if ($next === '' && is_safe_local_next($cNext)) {
                $next = $cNext;
            }
        }
    }
}

if (!empty($_COOKIE['od_goauth_state'])) {
    $isHttpsCb = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
    );
    setcookie('od_goauth_state', '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttpsCb && defined('APP_ENV') && in_array(APP_ENV, ['live', 'production'], true),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

if (!$stateValid) {
    error_log('Google OAuth invalid state: session=' . ($expectedState !== '' ? 'set' : 'empty') . ', cookie=' . (!empty($_COOKIE['od_goauth_state']) ? 'set' : 'empty'));
    flash_set('error', 'Invalid Google login state. Please try again.');
    redirect('?auth=login');
}

$code = trim((string) ($_GET['code'] ?? ''));
if ($code === '') {
    flash_set('error', 'Missing authorization code from Google.');
    redirect('?auth=login');
}

$tokenRes = google_oauth_exchange_code($code);
if (empty($tokenRes['ok']) || empty($tokenRes['access_token'])) {
    flash_set('error', (string) ($tokenRes['error'] ?? 'Google login failed.'));
    redirect('?auth=login');
}

$profile = google_oauth_fetch_userinfo((string) $tokenRes['access_token']);
if (empty($profile['ok'])) {
    flash_set('error', (string) ($profile['error'] ?? 'Could not fetch Google profile.'));
    redirect('?auth=login');
}

$googleId = (string) $profile['sub'];
$email = (string) $profile['email'];
$emailVerified = !empty($profile['email_verified']);

if (!$emailVerified || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 190) {
    flash_set('error', 'Please use a verified Gmail / Google email address.');
    redirect('?auth=login');
}

$stmt = $pdo->prepare('SELECT id, name, status, google_id FROM users WHERE google_id = ? OR email = ? LIMIT 1');
$stmt->execute([$googleId, $email]);
$existing = $stmt->fetch();

if ($existing) {
    if ($existing['status'] === 'banned') {
        flash_set('error', 'Your account has been suspended.');
        redirect('?auth=login');
    }

    $userId = (int) $existing['id'];
    $pdo->prepare(
        "UPDATE users
         SET google_id = COALESCE(NULLIF(google_id, ''), ?),
             failed_logins = 0,
             locked_until = NULL,
             last_login_at = NOW()
         WHERE id = ?"
    )->execute([$googleId, $userId]);

    login_user($userId);
    flash_set('success', 'Welcome back, ' . (string) $existing['name'] . '!');
    redirect_to_next_or_home($next);
}

// Auto-register new website user from Google account
$name = trim((string) ($profile['name'] ?? ''));
if ($name === '') {
    $name = strstr($email, '@', true) ?: 'OfferDime Member';
}
$name = mb_substr($name, 0, 80, 'UTF-8');
if (mb_strlen($name, 'UTF-8') < 2) {
    $name = 'OfferDime User';
}

$randomPasswordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

try {
    $ins = $pdo->prepare(
        "INSERT INTO users (name, email, google_id, password_hash, role, status, last_login_at)
         VALUES (?, ?, ?, ?, 'user', 'active', NOW())"
    );
    $ins->execute([$name, $email, $googleId, $randomPasswordHash]);
    $newUserId = (int) $pdo->lastInsertId();

    award_points(
        $newUserId,
        50,
        'Welcome bonus for creating a new account',
        'signup_bonus',
        $newUserId,
        true
    );

    login_user($newUserId);
    flash_set('success', 'Welcome to OfferDime! Your Google account is connected and you received 50 bonus points.');
    redirect_to_next_or_home($next);
} catch (PDOException $e) {
    error_log('Google OAuth registration failed: ' . $e->getMessage());
    flash_set('error', 'Could not complete Google registration. Please try again.');
    redirect('?auth=login');
}
