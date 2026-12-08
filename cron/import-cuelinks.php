<?php
/**
 * Cron job: Auto-import latest live Cuelinks offers into Admin / Website (+ Telegram Auto-Post).
 *
 * Default (every 5 minutes via Hostinger Cron):
 *   php /path/to/cron/import-cuelinks.php
 *   Fetches 3 brands per 5-minute run in sequence across all brands and resets daily for next-day cycle.
 *
 * Optional flags:
 *   --force   Ignore the 5-minute cooldown and run the next 3 brands immediately
 *   --batch   Run multi-category batch sync (legacy mode)
 *   --all     Run full catalog sync
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('403 Forbidden (CLI only)');
}

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/deals.php';
require_once dirname(__DIR__) . '/includes/seo.php';
require_once dirname(__DIR__) . '/includes/telegram.php';
require_once dirname(__DIR__) . '/includes/cuelinks.php';

$args = $argv ?? [];
$syncAll = in_array('--all', $args, true);
$syncBatch = in_array('--batch', $args, true);
$forceRot = in_array('--force', $args, true);

if ($syncAll) {
    @set_time_limit(0);
    $res = cuelinks_sync_all_catalog($pdo, 15, 100, false);
    if (empty($res['ok'])) {
        fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] import-cuelinks (--all) FAILED: ' . ($res['error'] ?? 'Unknown') . "\n");
        exit(1);
    }
    echo sprintf(
        "[%s] import-cuelinks (--all): imported %d, skipped %d (fetched %d offers)\n",
        date('Y-m-d H:i:s'),
        $res['imported'],
        $res['skipped'],
        $res['total']
    );
    exit(0);
}

if ($syncBatch) {
    $limit = max(5, min(30, (int) setting('cuelinks_import_limit', '10')));
    $res = cuelinks_sync_offers($pdo, $limit);
    if (empty($res['ok'])) {
        fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] import-cuelinks (--batch) FAILED: ' . ($res['error'] ?? 'Unknown') . "\n");
        exit(1);
    }
    echo sprintf(
        "[%s] import-cuelinks (--batch): imported %d, skipped %d (fetched %d offers)\n",
        date('Y-m-d H:i:s'),
        $res['imported'],
        $res['skipped'],
        $res['total']
    );
    exit(0);
}

// Default: 5-minute rotating 3-brands-per-run auto-fetch + Telegram auto-post
$res = cuelinks_run_brand_rotation_sync($pdo, $forceRot);
if (!empty($res['skipped'])) {
    echo sprintf(
        "[%s] brand-rotation skipped (%s)%s\n",
        date('Y-m-d H:i:s'),
        (string) ($res['reason'] ?? 'cooldown'),
        !empty($res['brand']) ? (' - last: ' . $res['brand']) : ''
    );
    exit(0);
}

if (empty($res['ok'])) {
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] brand-rotation FAILED (' . ($res['brand'] ?? '') . '): ' . ($res['error'] ?? 'Unknown') . "\n");
    exit(1);
}

echo sprintf(
    "[%s] brand-rotation [%d/%d] %s: imported %d, telegram %d, skipped %d (fetched %d)\n",
    date('Y-m-d H:i:s'),
    (int) ($res['slot'] ?? 0),
    (int) ($res['total_slots'] ?? 0),
    (string) ($res['brand'] ?? ''),
    (int) ($res['imported'] ?? 0),
    (int) ($res['telegram_posted'] ?? 0),
    (int) ($res['skipped_deals'] ?? 0),
    (int) ($res['total'] ?? 0)
);
