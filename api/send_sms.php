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

// Support both form-encoded and JSON payloads
$contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    $recipient = $data['recipient'] ?? ($data['to'] ?? '');
    $message = $data['message'] ?? ($data['body'] ?? '');
    $options = [
        'sender_id'     => $data['sender_id'] ?? ($data['from'] ?? null),
        'unicode'       => $data['unicode'] ?? null,
        'dlr_url'       => $data['dlr_url'] ?? ($data['callback_url'] ?? null),
        'schedule_time' => $data['schedule_time'] ?? null,
        'country_code'  => $data['country_code'] ?? null,
        'route'         => $data['route'] ?? null,
    ];
} else {
    $recipient = $_POST['recipient'] ?? ($_POST['to'] ?? '');
    $message = $_POST['message'] ?? ($_POST['body'] ?? '');
    $options = [
        'sender_id'     => $_POST['sender_id'] ?? ($_POST['from'] ?? null),
        'unicode'       => $_POST['unicode'] ?? null,
        'dlr_url'       => $_POST['dlr_url'] ?? ($_POST['callback_url'] ?? null),
        'schedule_time' => $_POST['schedule_time'] ?? null,
        'country_code'  => $_POST['country_code'] ?? null,
        'route'         => $_POST['route'] ?? null,
    ];
}

if ($recipient === '' || $message === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Recipient and message are required.']);
    exit;
}

$result = sendSMS($user_id, $recipient, $message, $options);
if (!empty($result['success'])) {
    http_response_code(200);
} else {
    // Pass-through http_code when available
    if (!empty($result['http_code'])) {
        http_response_code((int)$result['http_code']);
    } else {
        http_response_code(502);
    }
}
echo json_encode($result);
?>