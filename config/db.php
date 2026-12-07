<?php
/**
 * PDO database connection.
 * Returns $pdo for prepared statements across the app.
 */

$pdoOptions = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

$hostsToTry = [DB_HOST];
if (DB_HOST === 'localhost') {
    $hostsToTry[] = '127.0.0.1';
} elseif (DB_HOST === '127.0.0.1') {
    $hostsToTry[] = 'localhost';
}

$pdo = null;
$lastDbException = null;
foreach ($hostsToTry as $tryHost) {
    try {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $tryHost, DB_NAME);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $pdoOptions);
        break;
    } catch (PDOException $e) {
        $lastDbException = $e;
    }
}

if (!$pdo instanceof PDO) {
    error_log('Database connection failed: ' . ($lastDbException ? $lastDbException->getMessage() : 'Unknown error'));
    require __DIR__ . '/../500.php';
    exit;
}

// Ensure MySQL/MariaDB strict ONLY_FULL_GROUP_BY never triggers 500s on shared hosting
try {
    $pdo->exec("SET SESSION sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''))");
} catch (Throwable $e) {
    // Non-fatal fallback
}

// Keep MySQL session timezone aligned with India Standard Time (+05:30)
try {
    $pdo->exec("SET time_zone = '+05:30'");
} catch (Throwable $e) {
    // Non-fatal fallback
}
