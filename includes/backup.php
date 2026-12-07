<?php
/**
 * Pure-PDO SQL backup generator and protected backup storage manager.
 */

function generate_database_sql_dump(PDO $pdo): string
{
    $dbName = defined('DB_NAME') ? DB_NAME : 'dealsite';
    $out = [];
    $out[] = '-- OfferDime SQL Database Backup';
    $out[] = '-- Database: `' . $dbName . '`';
    $out[] = '-- Generated: ' . gmdate('Y-m-d H:i:s') . ' UTC';
    $out[] = '';
    $out[] = 'SET FOREIGN_KEY_CHECKS=0;';
    $out[] = 'SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";';
    $out[] = '';

    $tables = $pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_NUM);
    foreach ($tables as $tRow) {
        $table = (string) ($tRow[0] ?? '');
        if ($table === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            continue;
        }

        $createStmt = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_ASSOC);
        $createSql = $createStmt['Create Table'] ?? '';
        if ($createSql === '') {
            continue;
        }

        $out[] = '-- --------------------------------------------------------';
        $out[] = "-- Table structure for `{$table}`";
        $out[] = '-- --------------------------------------------------------';
        $out[] = "DROP TABLE IF EXISTS `{$table}`;";
        $out[] = $createSql . ';';
        $out[] = '';

        $stmt = $pdo->query("SELECT * FROM `{$table}`");
        $first = true;
        $colsSql = '';
        $batch = [];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if ($first) {
                $colsSql = '`' . implode('`, `', array_keys($row)) . '`';
                $first = false;
            }
            $vals = [];
            foreach ($row as $val) {
                if ($val === null) {
                    $vals[] = 'NULL';
                } elseif (is_int($val) || is_float($val)) {
                    $vals[] = (string) $val;
                } else {
                    $vals[] = $pdo->quote((string) $val);
                }
            }
            $batch[] = '(' . implode(', ', $vals) . ')';

            if (count($batch) >= 100) {
                $out[] = "INSERT INTO `{$table}` ({$colsSql}) VALUES\n" . implode(",\n", $batch) . ';';
                $batch = [];
            }
        }
        if ($batch) {
            $out[] = "INSERT INTO `{$table}` ({$colsSql}) VALUES\n" . implode(",\n", $batch) . ';';
        }
        $out[] = '';
    }

    $out[] = 'SET FOREIGN_KEY_CHECKS=1;';
    return implode("\n", $out) . "\n";
}

/**
 * Save a timestamped .sql backup under storage/backups/ and keep recent backups.
 *
 * @return array{path: string, filename: string, bytes: int}
 */
function save_database_backup_file(PDO $pdo, int $keepLast = 14): array
{
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Failed to create backup directory.');
    }

    $htPath = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($htPath)) {
        @file_put_contents($htPath, "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }

    $filename = 'offerdime_backup_' . date('Y-m-d_H-i-s') . '.sql';
    $fullPath = $dir . DIRECTORY_SEPARATOR . $filename;
    $sql = generate_database_sql_dump($pdo);
    $written = file_put_contents($fullPath, $sql);
    if ($written === false) {
        throw new RuntimeException('Failed to write SQL backup file.');
    }

    if ($keepLast > 0) {
        $files = glob($dir . DIRECTORY_SEPARATOR . 'offerdime_backup_*.sql') ?: [];
        rsort($files, SORT_STRING);
        $oldFiles = array_slice($files, $keepLast);
        foreach ($oldFiles as $old) {
            @unlink($old);
        }
    }

    return [
        'path'     => $fullPath,
        'filename' => $filename,
        'bytes'    => (int) $written,
    ];
}
