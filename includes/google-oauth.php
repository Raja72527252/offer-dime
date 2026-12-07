<?php
/**
 * Google OAuth 2.0 ("Continue with Google") helpers.
 */

function google_oauth_client_id(): string
{
    return preg_replace('/\s+/', '', trim(setting('google_client_id'))) ?? '';
}

function google_oauth_client_secret(): string
{
    return preg_replace('/\s+/', '', trim(setting('google_client_secret'))) ?? '';
}

function google_oauth_is_configured(): bool
{
    return google_oauth_client_id() !== '' && google_oauth_client_secret() !== '';
}

function google_oauth_redirect_uri(): string
{
    return production_url('google-callback.php');
}

function google_oauth_auth_url(string $state): string
{
    $params = [
        'client_id'     => google_oauth_client_id(),
        'redirect_uri'  => google_oauth_redirect_uri(),
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $state,
        'prompt'        => 'select_account',
        'access_type'   => 'online',
    ];
    return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

/**
 * Exchange an OAuth authorization code for an access token via cURL.
 *
 * @return array{ok: bool, access_token?: string, error?: string}
 */
function google_oauth_exchange_code(string $code): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'PHP cURL extension is not enabled.'];
    }

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'code'          => $code,
        'client_id'     => google_oauth_client_id(),
        'client_secret' => google_oauth_client_secret(),
        'redirect_uri'  => google_oauth_redirect_uri(),
        'grant_type'    => 'authorization_code',
    ]));
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    if (defined('CURL_IPRESOLVE_V4')) {
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    }

    $resp = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) {
        error_log('Google OAuth token exchange cURL error: ' . $curlErr);
        return ['ok' => false, 'error' => 'Could not connect to Google authentication server.'];
    }

    $decoded = json_decode((string) $resp, true);
    if ($httpCode >= 200 && $httpCode < 300 && !empty($decoded['access_token'])) {
        return ['ok' => true, 'access_token' => (string) $decoded['access_token']];
    }

    $errCode = is_array($decoded) ? (string) ($decoded['error'] ?? '') : '';
    $errMsg = is_array($decoded) ? (string) ($decoded['error_description'] ?? $errCode) : '';
    error_log('Google OAuth token error (' . $httpCode . ', redirect=' . google_oauth_redirect_uri() . '): ' . $errMsg);
    if ($errCode === 'redirect_uri_mismatch') {
        return ['ok' => false, 'error' => 'Google OAuth Redirect URI mismatch. Ensure ' . google_oauth_redirect_uri() . ' is added in Google Cloud Console.'];
    }
    if ($errCode === 'invalid_client') {
        return ['ok' => false, 'error' => 'Invalid Google Client ID or Client Secret in Admin Settings.'];
    }
    return ['ok' => false, 'error' => 'Google sign-in verification failed. Please use Gmail OTP Login or try again.'];
}

/**
 * Fetch the authenticated user's profile from Google OpenID Connect userinfo endpoint.
 *
 * @return array{ok: bool, sub?: string, email?: string, email_verified?: bool, name?: string, error?: string}
 */
function google_oauth_fetch_userinfo(string $accessToken): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'PHP cURL extension is not enabled.'];
    }

    $ch = curl_init('https://openidconnect.googleapis.com/v1/userinfo');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $accessToken]);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    if (defined('CURL_IPRESOLVE_V4')) {
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    }

    $resp = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) {
        error_log('Google OAuth userinfo cURL error: ' . $curlErr);
        return ['ok' => false, 'error' => 'Could not load Google account profile.'];
    }

    $decoded = json_decode((string) $resp, true);
    if (!is_array($decoded) || $httpCode < 200 || $httpCode >= 300 || empty($decoded['sub']) || empty($decoded['email'])) {
        error_log('Google OAuth userinfo invalid response (' . $httpCode . ')');
        return ['ok' => false, 'error' => 'Unable to read email from your Google account.'];
    }

    $verifiedRaw = $decoded['email_verified'] ?? false;
    $emailVerified = ($verifiedRaw === true || $verifiedRaw === 1 || $verifiedRaw === '1' || $verifiedRaw === 'true');

    return [
        'ok'             => true,
        'sub'            => trim((string) $decoded['sub']),
        'email'          => mb_strtolower(trim((string) $decoded['email']), 'UTF-8'),
        'email_verified' => $emailVerified,
        'name'           => trim((string) ($decoded['name'] ?? '')),
    ];
}

/**
 * Render the "Continue with Google" button HTML inside auth modal/forms.
 */
function render_google_auth_button(string $label = 'Continue with Google', string $next = ''): string
{
    $configured = google_oauth_is_configured();
    $href = url('google-login.php') . ($next !== '' ? ('?next=' . rawurlencode($next)) : '');
    ob_start();
    ?>
    <?php if ($configured): ?>
        <a href="<?= e($href) ?>" class="btn btn-light border w-100 py-2 d-inline-flex align-items-center justify-content-center gap-2 fw-semibold google-auth-btn" data-google-oauth-link>
    <?php else: ?>
        <button type="button" class="btn btn-light border w-100 py-2 d-inline-flex align-items-center justify-content-center gap-2 fw-semibold google-auth-btn" data-google-unconfigured="1">
    <?php endif; ?>
        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
            <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47a5.53 5.53 0 0 1-2.4 3.63v3.01h3.88c2.27-2.09 3.54-5.17 3.54-8.88z"/>
            <path fill="#34A853" d="M12 24c3.24 0 5.95-1.07 7.94-2.91l-3.88-3.01c-1.07.72-2.44 1.15-4.06 1.15-3.12 0-5.77-2.11-6.72-4.95H1.27v3.1A12 12 0 0 0 12 24z"/>
            <path fill="#FBBC05" d="M5.28 14.28A7.2 7.2 0 0 1 4.9 12c0-.79.14-1.56.38-2.28V6.62H1.27A12 12 0 0 0 0 12c0 1.94.46 3.77 1.27 5.38l4.01-3.1z"/>
            <path fill="#EA4335" d="M12 4.77c1.76 0 3.34.61 4.58 1.8l3.44-3.44C17.95 1.19 15.24 0 12 0A12 12 0 0 0 1.27 6.62l4.01 3.1C6.23 6.88 8.88 4.77 12 4.77z"/>
        </svg>
        <span><?= e($label) ?></span>
    <?php if ($configured): ?>
        </a>
    <?php else: ?>
        </button>
    <?php endif; ?>
    <div class="d-flex align-items-center my-3 text-muted-custom small">
        <hr class="flex-grow-1 m-0">
        <span class="px-2">or</span>
        <hr class="flex-grow-1 m-0">
    </div>
    <?php
    return (string) ob_get_clean();
}
