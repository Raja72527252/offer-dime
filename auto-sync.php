<?php
/**
 * Token-protected Web Cron endpoint for 5-minute automatic 3-brand rotation sync + Telegram auto-post.
 * Call every 5 minutes (cron schedule 0,5,10... or every-5-min URL Cron) at:
 *   https://www.offerdime.com/auto-sync.php?key=<cuelinks_cron_secret>
 */

require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Robots-Tag: noindex, nofollow', true);

$providedKey = trim((string) ($_GET['key'] ?? $_SERVER['HTTP_X_CRON_KEY'] ?? ''));
$expectedKey = cuelinks_get_or_create_cron_secret($pdo);

if ($providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Forbidden: invalid cron key.']);
    exit;
}

$force = (($_GET['force'] ?? '') === '1');
$res = cuelinks_run_brand_rotation_sync($pdo, $force);

echo json_encode($res, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
