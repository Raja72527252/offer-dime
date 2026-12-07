<?php
/**
 * Idempotent runtime MySQL schema self-upgrader.
 * Safely upgrades older Hostinger / partial-import databases to match the current
 * multi-region (IN/US), Gmail OTP Login, and OAuth schema without manual phpMyAdmin SQL runs.
 */

function db_ensure_latest_schema(PDO $pdo): void
{
    static $checkedThisReq = false;
    if ($checkedThisReq) {
        return;
    }
    $checkedThisReq = true;

    $targetVer = '20261207_v4';
    if (setting('db_schema_ver', '') === $targetVer) {
        return;
    }

    $hasColumn = static function (PDO $db, string $table, string $col): bool {
        try {
            $cols = $db->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($cols as $existingCol) {
                if (strcasecmp((string) $existingCol, $col) === 0) {
                    return true;
                }
            }
            return false;
        } catch (Throwable $e) {
            return false;
        }
    };

    $ensureColumn = static function (PDO $db, string $table, string $col, string $alterClause) use ($hasColumn): void {
        if ($hasColumn($db, $table, $col)) {
            return;
        }
        try {
            $db->exec("ALTER TABLE `{$table}` ADD COLUMN {$alterClause}");
        } catch (Throwable $e) {
            error_log("Schema add column {$table}.{$col} note: " . $e->getMessage());
        }
    };

    $ensureIndex = static function (PDO $db, string $table, string $indexName, string $colsSql): void {
        try {
            $rows = $db->query("SHOW INDEX FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                if (strcasecmp((string) ($row['Key_name'] ?? ''), $indexName) === 0) {
                    return;
                }
            }
            $db->exec("ALTER TABLE `{$table}` ADD INDEX `{$indexName}` ({$colsSql})");
        } catch (Throwable $e) {
            error_log("Schema add index {$table}.{$indexName} note: " . $e->getMessage());
        }
    };

    try {
        // 1. Ensure auxiliary tables exist
        $ddlStatements = [
            "CREATE TABLE IF NOT EXISTS `settings` (
                `key` VARCHAR(80) PRIMARY KEY,
                `value` TEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `email_otps` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `email` VARCHAR(190) NOT NULL,
                `purpose` ENUM('register','forgot_password','login') NOT NULL,
                `otp_hash` VARCHAR(255) NOT NULL,
                `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `expires_at` DATETIME NOT NULL,
                `used_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_email_purpose_created` (`email`, `purpose`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `deal_images` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `deal_id` INT UNSIGNED NOT NULL,
                `image_path` VARCHAR(255) NOT NULL,
                `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX (`deal_id`, `sort_order`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `deal_feedback` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `deal_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NULL,
                `ip_hash` CHAR(64) NOT NULL,
                `status` ENUM('working','not_working') NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uniq_deal_feedback_ip` (`deal_id`, `ip_hash`),
                INDEX `idx_feedback_deal_status` (`deal_id`, `status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `deal_alerts` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT UNSIGNED NOT NULL,
                `keyword` VARCHAR(100) NOT NULL,
                `category_id` INT UNSIGNED NULL,
                `max_price` DECIMAL(10,2) NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `gift_redemptions` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT UNSIGNED NOT NULL,
                `reward_title` VARCHAR(150) NOT NULL,
                `points_spent` INT UNSIGNED NOT NULL,
                `status` ENUM('pending','fulfilled','rejected') NOT NULL DEFAULT 'pending',
                `admin_note` VARCHAR(255) NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX (`status`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];
        foreach ($ddlStatements as $ddl) {
            try {
                $pdo->exec($ddl);
            } catch (Throwable $e) {
                error_log('Schema table create note: ' . $e->getMessage());
            }
        }

        // 2. Upgrade `deals` columns & indexes
        $ensureColumn($pdo, 'deals', 'previous_price', '`previous_price` DECIMAL(10,2) NULL AFTER `mrp`');
        $ensureColumn($pdo, 'deals', 'feed_section', "`feed_section` ENUM('hot','new','trending') NOT NULL DEFAULT 'new' AFTER `status`");
        $ensureColumn($pdo, 'deals', 'country', "`country` CHAR(2) NOT NULL DEFAULT 'IN' AFTER `feed_section`");
        $ensureColumn($pdo, 'deals', 'currency', "`currency` CHAR(3) NOT NULL DEFAULT 'INR' AFTER `country`");
        $ensureColumn($pdo, 'deals', 'reject_reason', '`reject_reason` VARCHAR(255) NULL AFTER `currency`');
        $ensureIndex($pdo, 'deals', 'idx_deals_status_section', '`status`, `feed_section`, `created_at`');
        $ensureIndex($pdo, 'deals', 'idx_status_country', '`status`, `country`, `created_at`');

        // 3. Upgrade `stores` columns & indexes
        $ensureColumn($pdo, 'stores', 'country', "`country` CHAR(2) NOT NULL DEFAULT 'IN' AFTER `domain`");
        $ensureIndex($pdo, 'stores', 'idx_store_country', '`country`, `name`');

        // 4. Upgrade `users` columns
        $ensureColumn($pdo, 'users', 'google_id', '`google_id` VARCHAR(64) NULL AFTER `email`');
        $ensureColumn($pdo, 'users', 'admin_permissions', '`admin_permissions` TEXT NULL AFTER `role`');
        $ensureColumn($pdo, 'users', 'bio', '`bio` VARCHAR(280) NULL AFTER `avatar`');
        $ensureColumn($pdo, 'users', 'karma', '`karma` INT NOT NULL DEFAULT 20');
        $ensureColumn($pdo, 'users', 'points', '`points` INT NOT NULL DEFAULT 0');
        $ensureColumn($pdo, 'users', 'failed_logins', '`failed_logins` TINYINT UNSIGNED NOT NULL DEFAULT 0');
        $ensureColumn($pdo, 'users', 'locked_until', '`locked_until` DATETIME NULL');
        $ensureColumn($pdo, 'users', 'last_login_at', '`last_login_at` DATETIME NULL');

        // 5. Upgrade ENUMs on email_otps.purpose & point_transactions.ref_type
        try {
            $col = $pdo->query("SHOW COLUMNS FROM `email_otps` LIKE 'purpose'")->fetch(PDO::FETCH_ASSOC);
            $colType = strtolower((string) ($col['Type'] ?? ''));
            if ($colType !== '' && !str_contains($colType, "'login'")) {
                $pdo->exec("ALTER TABLE `email_otps` MODIFY COLUMN `purpose` ENUM('register','forgot_password','login') NOT NULL");
            }
        } catch (Throwable $e) {
            error_log('Schema email_otps enum note: ' . $e->getMessage());
        }

        try {
            $colPt = $pdo->query("SHOW COLUMNS FROM `point_transactions` LIKE 'ref_type'")->fetch(PDO::FETCH_ASSOC);
            $ptType = strtolower((string) ($colPt['Type'] ?? ''));
            if ($ptType !== '' && (!str_contains($ptType, "'signup_bonus'") || !str_contains($ptType, "'deal_posted'"))) {
                $pdo->exec("ALTER TABLE `point_transactions` MODIFY COLUMN `ref_type` ENUM('deal_approved','vote_received','comment_posted','gift_redeem','admin_adjust','signup_bonus','deal_posted') NOT NULL");
            }
        } catch (Throwable $e) {
            error_log('Schema point_transactions enum note: ' . $e->getMessage());
        }

        // 6. Verify critical columns exist before marking version upgraded
        if ($hasColumn($pdo, 'deals', 'country') && $hasColumn($pdo, 'deals', 'currency') && $hasColumn($pdo, 'stores', 'country')) {
            try {
                $pdo->exec("UPDATE `deals` SET `country` = 'IN' WHERE `country` IS NULL OR `country` = ''");
                $pdo->exec("UPDATE `deals` SET `currency` = 'INR' WHERE `currency` IS NULL OR `currency` = ''");
                $pdo->exec("UPDATE `stores` SET `country` = 'IN' WHERE `country` IS NULL OR `country` = ''");
            } catch (Throwable $e) {
                // ignore optional normalization warning
            }

            $pdo->prepare('INSERT INTO `settings` (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
                ->execute(['db_schema_ver', $targetVer]);
            setting_reset_cache();
            if (function_exists('get_stores')) {
                get_stores(true);
            }
        }
    } catch (Throwable $e) {
        error_log('db_ensure_latest_schema failed: ' . $e->getMessage());
    }
}
