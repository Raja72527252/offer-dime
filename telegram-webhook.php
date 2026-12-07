<?php
/**
 * Public Telegram Bot Webhook endpoint for auto-importing deals (EarnKaro / Telegram channels)
 * into Admin / Website with image download, price/coupon parsing, and store matching.
 */

require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$expectedSecret = trim(setting('telegram_ingest_secret'));
$providedSecret = trim((string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ($_GET['secret'] ?? '')));

if ($expectedSecret === '' || $providedSecret === '' || !hash_equals($expectedSecret, $providedSecret)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized webhook secret']);
    exit;
}

$rawBody = file_get_contents('php://input');
$update = json_decode(is_string($rawBody) ? $rawBody : '', true);
if (!is_array($update)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload']);
    exit;
}

if (setting('telegram_ingest_enabled', '0') !== '1') {
    echo json_encode(['ok' => true, 'action' => 'ignored', 'reason' => 'Inbound receiver disabled']);
    exit;
}

$post = $update['channel_post'] ?? $update['message'] ?? $update['edited_channel_post'] ?? null;
if (!is_array($post)) {
    echo json_encode(['ok' => true, 'action' => 'ignored', 'reason' => 'No post object in update']);
    exit;
}

$botToken = trim(setting('telegram_ingest_bot_token'));
if ($botToken === '') {
    $botToken = trim(setting('telegram_bot_token'));
}

try {
    $result = telegram_ingest_message_payload($pdo, $post, $botToken);
    echo json_encode(array_merge(['ok' => true], $result));
} catch (Throwable $e) {
    error_log('Telegram webhook error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Internal processing error']);
}
