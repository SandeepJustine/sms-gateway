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
$provider = isset($data['provider']) ? trim((string)$data['provider']) : '';
$environment = isset($data['environment']) ? trim((string)$data['environment']) : 'sandbox';
$apiKey = isset($data['apiKey']) ? (string)$data['apiKey'] : '';
$apiSecret = isset($data['apiSecret']) ? (string)$data['apiSecret'] : '';
$organisationId = isset($data['organisationId']) ? (string)$data['organisationId'] : '';
$merchantAccountNumber = isset($data['merchantAccountNumber']) ? (int)$data['merchantAccountNumber'] : 0;

if ($provider === '' || $apiKey === '' || $apiSecret === '' || $organisationId === '' || $merchantAccountNumber <= 0) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

try {
    // Create table if not exists
    $pdo->exec('CREATE TABLE IF NOT EXISTS payment_credentials (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        provider VARCHAR(64) NOT NULL,
        environment VARCHAR(32) NOT NULL,
        api_key TEXT NOT NULL,
        api_secret TEXT NOT NULL,
        organisation_id VARCHAR(64) NOT NULL,
        merchant_account_number BIGINT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_user_provider_env (user_id, provider, environment),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )');

    // Upsert credentials
    $sql = 'INSERT INTO payment_credentials (user_id, provider, environment, api_key, api_secret, organisation_id, merchant_account_number)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE api_key = VALUES(api_key), api_secret = VALUES(api_secret), organisation_id = VALUES(organisation_id), merchant_account_number = VALUES(merchant_account_number)';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$_SESSION['user_id'], $provider, $environment, $apiKey, $apiSecret, $organisationId, $merchantAccountNumber]);

    echo json_encode(['success' => true]);
} catch (Exception $e) {
    error_log('save_payment_credentials error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
