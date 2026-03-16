<?php
header('Content-Type: application/json');
require_once '../config/database.php';
require_once '../includes/auth.php';

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$provider = isset($_GET['provider']) ? trim((string)$_GET['provider']) : 'onekhusa';
$env = isset($_GET['env']) ? trim((string)$_GET['env']) : 'live';
if ($env !== 'sandbox' && $env !== 'live') $env = 'live';

try {
    // Ensure table exists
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

    $get = $pdo->prepare('SELECT provider, environment, api_key, api_secret, organisation_id, merchant_account_number FROM payment_credentials WHERE user_id = ? AND provider = ? AND environment = ?');
    $get->execute([$_SESSION['user_id'], $provider, $env]);
    $row = $get->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'Credentials not found for ' . $provider . ' (' . $env . ')']);
        exit;
    }

    echo json_encode(['success' => true, 'credentials' => $row]);
} catch (Exception $e) {
    error_log('get_payment_credentials error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
