<?php
/**
 * Copy this file to config/config.local.php (or ../offerdime.local.php one folder above public_html
 * so Hostinger Git Deploy never deletes it) and fill in your real server credentials.
 * Never commit config/config.local.php to Git.
 */

define('APP_SECRET', 'replace-with-64-char-random-hex-secret');

if (!empty($isProduction)) {
    define('DB_HOST', 'localhost');
    define('DB_NAME', 'your_hostinger_db_name');
    define('DB_USER', 'your_hostinger_db_user');
    define('DB_PASS', 'your_hostinger_db_password');
} else {
    define('DB_HOST', '127.0.0.1');
    define('DB_NAME', 'dealsite');
    define('DB_USER', 'root');
    define('DB_PASS', '');
}
