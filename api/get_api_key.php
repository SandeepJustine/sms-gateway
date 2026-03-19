<?php
header('Content-Type: application/json');
require_once '../config/database.php';
require_once '../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid method']);
    exit;
}

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
$password = isset($data['password']) ? $data['password'] : '';
if ($password === '') {
    echo json_encode(['success' => false, 'message' => 'Password required']);
    exit;
}

try {
    $stmt = $pdo->prepare('SELECT password, `api-key` as api_key FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        echo json_encode(['success' => false, 'message' => 'User not found']);
        exit;
    }
    if (!password_verify($password, $user['password'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid password']);
        exit;
    }
    echo json_encode(['success' => true, 'api_key' => $user['api_key']]);
} catch (Exception $e) {
    error_log('Reveal API key error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
