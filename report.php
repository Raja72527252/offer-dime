<?php
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$user = current_user();
if (!$user) {
    http_response_code(401);
    echo json_encode([
        'success'   => false,
        'message'   => 'Please log in to report a deal.',
        'login_url' => url('?auth=login'),
    ]);
    exit;
}

$csrfToken = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!csrf_check(is_string($csrfToken) ? $csrfToken : '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
    exit;
}

$dealId = (int) ($_POST['deal_id'] ?? 0);
$reason = (string) ($_POST['reason'] ?? '');
$validReasons = ['expired', 'spam', 'wrong_price', 'other'];

if ($dealId <= 0 || !in_array($reason, $validReasons, true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please choose a valid report reason.']);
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

$userId = (int) $user['id'];

$dupStmt = $pdo->prepare('SELECT id FROM reports WHERE deal_id = ? AND user_id = ? LIMIT 1');
$dupStmt->execute([$dealId, $userId]);
if ($dupStmt->fetch()) {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'You have already reported this deal.']);
    exit;
}

try {
    $pdo->beginTransaction();

    $ins = $pdo->prepare("INSERT INTO reports (deal_id, user_id, reason, status) VALUES (?, ?, ?, 'open')");
    $ins->execute([$dealId, $userId, $reason]);

    $autoExpired = false;
    if ($reason === 'expired') {
        $cntStmt = $pdo->prepare(
            "SELECT COUNT(DISTINCT user_id) FROM reports WHERE deal_id = ? AND reason = 'expired'"
        );
        $cntStmt->execute([$dealId]);
        if ((int) $cntStmt->fetchColumn() >= 5 && $deal['status'] === 'approved') {
            $pdo->prepare("UPDATE deals SET status = 'expired' WHERE id = ? AND status = 'approved'")
                ->execute([$dealId]);
            $autoExpired = true;
        }
    }

    $pdo->commit();

    echo json_encode([
        'success'      => true,
        'auto_expired' => $autoExpired,
        'message'      => $autoExpired
            ? 'Report submitted. This deal has been marked expired after 5 reports.'
            : 'Report submitted. Thank you!',
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Report error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Could not submit report.']);
}
