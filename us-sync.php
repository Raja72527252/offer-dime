<?php
/**
 * Token-protected Web Cron endpoint for 8-minute × 5-brand automated US Deals sync.
 * Call every 8 minutes via Hostinger Cron or cron-job.org (never posts to Telegram):
 *   https://www.offerdime.com/us-sync.php?key=<cuelinks_cron_secret>
 */

require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Robots-Tag: noindex, nofollow', true);

$providedKey = trim((string) ($_GET['key'] ?? $_SERVER['HTTP_X_CRON_KEY'] ?? ''));
$expectedKey = cuelinks_get_or_create_cron_secret($pdo);

if ($providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Forbidden: invalid cron key.']);
    exit;
}

$force = (($_GET['force'] ?? '') === '1');
$res = us_deals_run_rotation_sync($pdo, $force);

echo json_encode($res, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
