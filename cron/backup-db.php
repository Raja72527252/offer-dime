<?php
/**
 * Cron job: Daily full SQL backup into protected storage/backups/.
 *
 * Recommended daily schedule (e.g. 02:30 AM):
 *   php /path/to/cron/backup-db.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('403 Forbidden (CLI only)');
}

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/includes/backup.php';

try {
    $res = save_database_backup_file($pdo, 14);
    echo sprintf(
        "[%s] backup-db: created %s (%d bytes)\n",
        date('Y-m-d H:i:s'),
        $res['filename'],
        $res['bytes']
    );
} catch (Throwable $e) {
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] backup-db FAILED: ' . $e->getMessage() . "\n");
    exit(1);
}
