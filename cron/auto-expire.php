<?php
/**
 * Cron job: Auto-expire approved deals whose expires_at timestamp has passed,
 * and prune old OTP records.
 *
 * Recommended schedule (every 5-15 minutes):
 *   php /path/to/cron/auto-expire.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('403 Forbidden (CLI only)');
}

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/deals.php';

$expiredTotal = 0;
do {
    $batchExpired = mark_overdue_deals_expired($pdo, 500);
    $expiredTotal += $batchExpired;
} while ($batchExpired === 500);

$otpStmt = $pdo->prepare(
    'DELETE FROM email_otps WHERE created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)'
);
$otpStmt->execute();
$prunedOtps = $otpStmt->rowCount();

$prunedRateLimits = 0;
try {
    $rlStmt = $pdo->prepare('DELETE FROM action_rate_limits WHERE created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)');
    $rlStmt->execute();
    $prunedRateLimits = $rlStmt->rowCount();
} catch (Throwable $e) {
    // Table may vary across installs; ignore cleanly.
}

echo sprintf(
    "[%s] auto-expire: %d overdue deal(s) marked expired (HTTP 200 SEO preserved), %d old OTP record(s) pruned, %d old rate-limit row(s) pruned.\n",
    date('Y-m-d H:i:s'),
    $expiredTotal,
    $prunedOtps,
    $prunedRateLimits
);
