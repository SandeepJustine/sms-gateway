<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/config.php';

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not authenticated.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$user_id = $_SESSION['user_id'];

// ── Parse payload ────────────────────────────────────────────────────────────
$contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';

if (stripos($contentType, 'application/json') !== false) {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid JSON payload.']);
        exit;
    }

    $recipient = $data['recipient'] ?? $data['to']   ?? '';
    $message   = $data['message']   ?? $data['body'] ?? '';
    $options   = [
        'sender_id' => $data['sender_id'] ?? $data['from'] ?? null,
        'unicode'   => $data['unicode']   ?? null,
    ];
} else {
    $recipient = $_POST['recipient'] ?? $_POST['to']   ?? '';
    $message   = $_POST['message']   ?? $_POST['body'] ?? '';
    $options   = [
        'sender_id' => $_POST['sender_id'] ?? $_POST['from'] ?? null,
        'unicode'   => $_POST['unicode']   ?? null,
    ];
}

// ── Sanitize ─────────────────────────────────────────────────────────────────
$recipient = trim($recipient);
$message   = trim($message);

if ($recipient === '' || $message === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Recipient and message are required.']);
    exit;
}

// ── Send SMS ─────────────────────────────────────────────────────────────────
$result = sendSMS($user_id, $recipient, $message, $options);

// ── Respond ──────────────────────────────────────────────────────────────────
if (!empty($result['success'])) {
    http_response_code(200);
} else {
    $code = !empty($result['http_code']) ? (int)$result['http_code'] : 502;
    http_response_code(in_array($code, [400, 401, 403, 404, 429, 502, 503]) ? $code : 502);
}

echo json_encode($result);
?>