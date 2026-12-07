<?php
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$csrfToken = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!csrf_check(is_string($csrfToken) ? $csrfToken : '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token. Please refresh the page.']);
    exit;
}

$dealId = (int) ($_POST['deal_id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? ''));

if ($dealId <= 0 || !in_array($status, ['working', 'not_working'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid feedback parameters.']);
    exit;
}

$dealStmt = $pdo->prepare("SELECT id, status FROM deals WHERE id = ? AND status IN ('approved', 'expired') LIMIT 1");
$dealStmt->execute([$dealId]);
$deal = $dealStmt->fetch();
if (!$deal) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Deal not found.']);
    exit;
}

$viewer = current_user();
$userId = $viewer ? (int) $viewer['id'] : null;
$ipHash = hash('sha256', client_ip() . APP_SECRET);

$chk = $pdo->prepare('SELECT id, status FROM deal_feedback WHERE deal_id = ? AND ip_hash = ? LIMIT 1');
$chk->execute([$dealId, $ipHash]);
$existing = $chk->fetch();

if ($existing) {
    if ($existing['status'] === $status) {
        $pdo->prepare('DELETE FROM deal_feedback WHERE id = ?')->execute([(int) $existing['id']]);
        $currentStatus = '';
    } else {
        $pdo->prepare('UPDATE deal_feedback SET status = ?, user_id = ? WHERE id = ?')
            ->execute([$status, $userId, (int) $existing['id']]);
        $currentStatus = $status;
    }
} else {
    $pdo->prepare('INSERT INTO deal_feedback (deal_id, user_id, ip_hash, status) VALUES (?, ?, ?, ?)')
        ->execute([$dealId, $userId, $ipHash, $status]);
    $currentStatus = $status;
}

$cntStmt = $pdo->prepare(
    "SELECT
        SUM(status = 'working') AS working_count,
        SUM(status = 'not_working') AS not_working_count
     FROM deal_feedback
     WHERE deal_id = ?"
);
$cntStmt->execute([$dealId]);
$counts = $cntStmt->fetch() ?: [];
$workingCount = (int) ($counts['working_count'] ?? 0);
$notWorkingCount = (int) ($counts['not_working_count'] ?? 0);

// Auto-expire when 5+ community signals report Not Working and exceed Working
$autoExpired = false;
if ($deal['status'] === 'approved' && $notWorkingCount >= 5 && $notWorkingCount > $workingCount) {
    $pdo->prepare("UPDATE deals SET status = 'expired' WHERE id = ?")->execute([$dealId]);
    $autoExpired = true;
}

echo json_encode([
    'success'           => true,
    'user_feedback'     => $currentStatus,
    'working_count'     => $workingCount,
    'not_working_count' => $notWorkingCount,
    'auto_expired'      => $autoExpired,
    'message'           => $autoExpired ? 'Marked expired based on community feedback.' : 'Thanks for confirming deal status!',
]);
