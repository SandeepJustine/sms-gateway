<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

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
$recipient = $_POST['recipient'] ?? '';
$message = $_POST['message'] ?? '';

if (empty($recipient) || empty($message)) {
    echo json_encode(['success' => false, 'message' => 'Recipient and message are required.']);
    exit;
}

$result = sendSMS($user_id, $recipient, $message);
echo json_encode($result);
?>