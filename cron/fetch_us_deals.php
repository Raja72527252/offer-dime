<?php
/**
 * Cron job: 8-Minute × 5-Brand Automated US Deals Sync (country='US', currency='USD').
 * Fetches 5 active US brands per 8-minute run across Top 100 US Brands + Other US Brands via Cuelinks,
 * strictly excluding third-party blog wrappers (like 9to5toys.com) and NEVER posting to Telegram.
 *
 * Hostinger Cron schedule (every 8 minutes):
 *   php /path/to/cron/fetch_us_deals.php
 *
 * Optional flags:
 *   --force   Ignore the 8-minute cooldown and run immediately
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('403 Forbidden (CLI only)');
}

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/geo.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/deals.php';
require_once dirname(__DIR__) . '/includes/seo.php';
require_once dirname(__DIR__) . '/includes/telegram.php';
require_once dirname(__DIR__) . '/includes/cuelinks.php';
require_once dirname(__DIR__) . '/includes/us-deals.php';

$force = in_array('--force', $argv ?? [], true);
stores_ensure_catalog_and_logos($pdo, true);
$res = us_deals_run_rotation_sync($pdo, $force);

if (!empty($res['skipped'])) {
    echo sprintf(
        "[%s] us-rotation skipped (%s)%s\n",
        date('Y-m-d H:i:s'),
        (string) ($res['reason'] ?? 'cooldown'),
        !empty($res['brand']) ? (' - last: ' . $res['brand']) : ''
    );
    exit(0);
}

if (empty($res['ok'])) {
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] us-rotation FAILED: ' . ($res['error'] ?? 'Unknown error') . "\n");
    exit(1);
}

echo sprintf(
    "[%s] us-rotation [%d/%d] %s: imported %d US deal(s) (brands=%d, checked=%d, telegram=0)\n",
    date('Y-m-d H:i:s'),
    (int) ($res['slot'] ?? 0),
    (int) ($res['total_slots'] ?? 0),
    (string) ($res['brand'] ?? ''),
    (int) ($res['imported'] ?? 0),
    (int) ($res['brands_count'] ?? 0),
    (int) ($res['checked'] ?? 0)
);
