<?php
/**
 * Bootstrap file - include this at the top of every page.
 * Loads config, PDO database connection, secure session, helpers, and auth.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttpsReq = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
    );

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttpsReq && in_array(APP_ENV, ['live', 'production'], true),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/geo.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/deals.php';
require_once __DIR__ . '/seo.php';
require_once __DIR__ . '/telegram.php';
require_once __DIR__ . '/cuelinks.php';
require_once __DIR__ . '/us-deals.php';
require_once __DIR__ . '/google-oauth.php';
require_once __DIR__ . '/mailer.php';

if (PHP_SAPI !== 'cli') {
    set_exception_handler(static function (Throwable $e): void {
        error_log(sprintf(
            'OfferDime uncaught %s: %s in %s:%d',
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ));
        if (!headers_sent()) {
            http_response_code(500);
            $script = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
            if (str_ends_with($script, '-api.php')) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'Temporary server error. Please try again.']);
                exit;
            }
            require __DIR__ . '/../500.php';
        }
        exit;
    });
}

if (isset($pdo) && $pdo instanceof PDO && function_exists('db_ensure_production_schema')) {
    db_ensure_production_schema($pdo);
}

if (PHP_SAPI !== 'cli') {
    geo_handle_country_switch();
}

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: Wed, 11 Jan 1984 05:00:00 GMT');
    header('X-LiteSpeed-Cache-Control: no-cache');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}
