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
        'message'   => 'Please log in to vote.',
        'login_url' => url('?auth=login'),
    ]);
    exit;
}

$csrfToken = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!csrf_check(is_string($csrfToken) ? $csrfToken : '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token. Please refresh the page.']);
    exit;
}

$dealId = (int) ($_POST['deal_id'] ?? 0);
$value = (int) ($_POST['value'] ?? 0);

if ($dealId <= 0 || !in_array($value, [1, -1], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid vote parameters.']);
    exit;
}

$dealStmt = $pdo->prepare("SELECT id, user_id, status FROM deals WHERE id = ? AND status IN ('approved', 'expired') LIMIT 1");
$dealStmt->execute([$dealId]);
$deal = $dealStmt->fetch();

if (!$deal) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Deal not found.']);
    exit;
}

$userId = (int) $user['id'];
$authorId = (int) $deal['user_id'];

try {
    $pdo->beginTransaction();

    $existingStmt = $pdo->prepare('SELECT id, value FROM votes WHERE deal_id = ? AND user_id = ? LIMIT 1');
    $existingStmt->execute([$dealId, $userId]);
    $existing = $existingStmt->fetch();

    $oldVote = $existing ? (int) $existing['value'] : 0;
    $userVote = 0;
    if ($existing) {
        if ($oldVote === $value) {
            $pdo->prepare('DELETE FROM votes WHERE id = ?')->execute([(int) $existing['id']]);
            $userVote = 0;
        } else {
            $pdo->prepare('UPDATE votes SET value = ? WHERE id = ?')->execute([$value, (int) $existing['id']]);
            $userVote = $value;
        }
    } else {
        $pdo->prepare('INSERT INTO votes (deal_id, user_id, value) VALUES (?, ?, ?)')->execute([$dealId, $userId, $value]);
        $userVote = $value;
    }

    // Award/adjust +1/-1 author point for non-self Hot upvotes
    if ($authorId !== $userId) {
        if ($oldVote !== 1 && $userVote === 1) {
            award_points($authorId, 1, 'Received Hot upvote on deal #' . $dealId, 'vote_received', $dealId);
        } elseif ($oldVote === 1 && $userVote !== 1) {
            award_points($authorId, -1, 'Hot upvote removed on deal #' . $dealId, 'vote_received', $dealId);
        }
    }

    // Recalculate heat score directly from votes table
    $pdo->prepare(
        'UPDATE deals SET heat = COALESCE((SELECT SUM(value) FROM votes WHERE deal_id = ?), 0) WHERE id = ?'
    )->execute([$dealId, $dealId]);

    $heatStmt = $pdo->prepare('SELECT heat FROM deals WHERE id = ? LIMIT 1');
    $heatStmt->execute([$dealId]);
    $newHeat = (int) $heatStmt->fetchColumn();

    $pdo->commit();

    echo json_encode([
        'success'   => true,
        'heat'      => $newHeat,
        'user_vote' => $userVote,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Vote error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Could not save vote.']);
}
