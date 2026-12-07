<?php
/**
 * Application configuration.
 * Note: Do not commit real production credentials to Git.
 */

date_default_timezone_set('Asia/Kolkata');

// Auto-detect environment: 'local' on localhost / 127.0.0.1 / Windows XAMPP, 'production' on live Hostinger server
$detectedHostRaw = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$isLocalHostHeader = (
    $detectedHostRaw !== ''
    && preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $detectedHostRaw) === 1
);
$isLocalDevMachine = (DIRECTORY_SEPARATOR === '\\' && is_dir('C:\\xampp'));
$isLocalRequest = $detectedHostRaw !== '' ? $isLocalHostHeader : $isLocalDevMachine;
define('APP_ENV', $isLocalRequest ? 'local' : 'production');

$isProduction = in_array(APP_ENV, ['production', 'live'], true);

// Configure PHP error handling: hide errors from visitors in production, always log to protected logs/error.log
$logDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0755, true);
}
ini_set('display_errors', $isProduction ? '0' : '1');
ini_set('display_startup_errors', $isProduction ? '0' : '1');
ini_set('log_errors', '1');
ini_set('error_log', $logDir . DIRECTORY_SEPARATOR . 'error.log');

// Load untracked credentials override from config/config.local.php or parent directory (survives Hostinger Git deploys)
foreach ([
    __DIR__ . '/config.local.php',
    dirname(__DIR__, 2) . '/offerdime.local.php',
    dirname(__DIR__, 2) . '/config.local.php',
] as $localConfigFile) {
    if (@is_file($localConfigFile)) {
        require_once $localConfigFile;
        break;
    }
}

// Secret key for hashing IPs and tokens (set real secret in config/config.local.php or OFFERDIME_APP_SECRET)
if (!defined('APP_SECRET')) {
    define('APP_SECRET', (string) (getenv('OFFERDIME_APP_SECRET') ?: 'change-me-in-config-local-php'));
}

// MySQL Database settings (set production Hostinger credentials in config/config.local.php or env vars)
if (!defined('DB_HOST')) {
    define('DB_HOST', (string) (getenv('OFFERDIME_DB_HOST') ?: ($isProduction ? 'localhost' : '127.0.0.1')));
}
if (!defined('DB_NAME')) {
    define('DB_NAME', (string) (getenv('OFFERDIME_DB_NAME') ?: ($isProduction ? 'offerdime_db' : 'dealsite')));
}
if (!defined('DB_USER')) {
    define('DB_USER', (string) (getenv('OFFERDIME_DB_USER') ?: 'root'));
}
if (!defined('DB_PASS')) {
    define('DB_PASS', (string) (getenv('OFFERDIME_DB_PASS') ?: ''));
}

// Canonical live domain used across Settings, Cron URLs, OAuth, Telegram & canonical redirects
define('PRODUCTION_DOMAIN', 'www.offerdime.com');
define('PRODUCTION_URL', 'https://www.offerdime.com');

// Base URL configuration:
// Leave '' to use PRODUCTION_URL on live hosting & CLI (and http://127.0.0.1:8000 only on PHP cli-server)
$configuredBaseUrl = '';

$basePath = '';
$docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
$appRoot = realpath(__DIR__ . '/..');

if ($docRoot !== false && $appRoot !== false) {
    $normDocRoot = str_replace('\\', '/', rtrim($docRoot, '\\/'));
    $normAppRoot = str_replace('\\', '/', rtrim($appRoot, '\\/'));

    if (stripos($normAppRoot, $normDocRoot) === 0) {
        $basePath = substr($normAppRoot, strlen($normDocRoot));
    }
}

$isCli = (PHP_SAPI === 'cli');
$isCliServer = (PHP_SAPI === 'cli-server');

if ($configuredBaseUrl !== '') {
    define('BASE_URL', rtrim($configuredBaseUrl, '/'));
} elseif ($isCli || $isProduction || !$isCliServer) {
    define('BASE_URL', PRODUCTION_URL);
} else {
    $host = preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? '127.0.0.1:8000')) ?: '127.0.0.1:8000';
    define('BASE_URL', 'http://' . $host . rtrim($basePath, '/'));
}

// Redirect localhost, local/raw IPs, non-www, and plain HTTP web requests to https://www.offerdime.com/
if (!$isCli && !$isCliServer && !headers_sent()) {
    $reqHostRaw = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $reqHostOnly = strtolower((string) preg_replace('/:\d+$/', '', trim($reqHostRaw)));
    $reqIsHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
    );
    $needsCanonicalRedirect = ($reqHostOnly !== PRODUCTION_DOMAIN) || !$reqIsHttps;
    $reqMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($needsCanonicalRedirect && in_array($reqMethod, ['GET', 'HEAD'], true)) {
        $reqUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        if ($basePath !== '' && stripos($reqUri, $basePath) === 0) {
            $reqUri = substr($reqUri, strlen($basePath)) ?: '/';
        }
        if ($reqUri === '' || $reqUri[0] !== '/') {
            $reqUri = '/' . ltrim($reqUri, '/');
        }
        header('Location: ' . PRODUCTION_URL . $reqUri, true, 301);
        exit;
    }
}
