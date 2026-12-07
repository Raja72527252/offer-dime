<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin('dashboard');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

// Release PHP session file lock before DB reads so polling never blocks other admin requests
if (session_status() === PHP_SESSION_ACTIVE) {
    @session_write_close();
}

$totalClicks = (int) $pdo->query('SELECT COALESCE(SUM(clicks), 0) FROM deals')->fetchColumn();
$todayClicks = (int) $pdo->query('SELECT COUNT(*) FROM clicks WHERE created_at >= CURDATE() AND created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)')->fetchColumn();
$pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM deals WHERE status = 'pending'")->fetchColumn();
$approvedToday = (int) $pdo->query("SELECT COUNT(*) FROM deals WHERE status = 'approved' AND created_at >= CURDATE() AND created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)")->fetchColumn();

$dealsMap = [];
$rawIds = trim((string) ($_GET['ids'] ?? ''));
if ($rawIds !== '') {
    $ids = array_slice(
        array_values(array_unique(array_filter(array_map('intval', explode(',', $rawIds)), static fn (int $id): bool => $id > 0))),
        0,
        100
    );
    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT id, clicks, views FROM deals WHERE id IN ({$placeholders})");
        $stmt->execute($ids);
        while ($row = $stmt->fetch()) {
            $dealsMap[(string) $row['id']] = [
                'clicks' => (int) $row['clicks'],
                'views'  => (int) $row['views'],
            ];
        }
    }
}

echo json_encode([
    'success'        => true,
    'total_clicks'   => $totalClicks,
    'today_clicks'   => $todayClicks,
    'pending_count'  => $pendingCount,
    'approved_today' => $approvedToday,
    'deals'          => $dealsMap,
    'updated_at'     => date('H:i:s'),
], JSON_UNESCAPED_SLASHES);
