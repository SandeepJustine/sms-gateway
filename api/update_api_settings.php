<?php
header('Content-Type: application/json');
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../config/config.php';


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
$sender_id = isset($data['sender_id']) ? trim((string)$data['sender_id']) : null;
$api_key = isset($data['api_key']) ? trim((string)$data['api_key']) : null;
$password = isset($data['password']) ? (string)$data['password'] : '';

if ($password === '') {
    echo json_encode(['success' => false, 'message' => 'Password required']);
    exit;
}

try {
    // Verify password
    $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || !password_verify($password, $row['password'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid password']);
        exit;
    }

    // Update settings
    $fields = [];
    $params = [];
    if ($sender_id !== null) { $fields[] = 'sender_id = ?'; $params[] = $sender_id; }
    if ($api_key !== null) { $fields[] = 'api_key = ?'; $params[] = $api_key; }
    if (!$fields) {
        echo json_encode(['success' => false, 'message' => 'No changes provided']);
        exit;
    }
    $params[] = $_SESSION['user_id'];
    $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?';
    $upd = $pdo->prepare($sql);
    $upd->execute($params);
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    error_log('update_api_settings error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
