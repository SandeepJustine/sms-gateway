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
$webhook_secret = isset($data['webhook_secret']) ? trim((string)$data['webhook_secret']) : null;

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
    if ($webhook_secret !== null) { /* handled below */ }
    if (!$fields) {
        echo json_encode(['success' => false, 'message' => 'No changes provided']);
        exit;
    }
    $params[] = $_SESSION['user_id'];
    $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?';
    $upd = $pdo->prepare($sql);
    $upd->execute($params);
    // If webhook_secret provided, update config/config.php
    if ($webhook_secret !== null) {
        $cfgPath = __DIR__ . '/../config/config.php';
        if (is_writable($cfgPath)) {
            $cfg = file_get_contents($cfgPath);
            if ($cfg !== false) {
                // Replace existing webhook_secret value or insert if missing
                if (preg_match("/'webhook_secret'\s*=>\s*'[^']*',/", $cfg)) {
                    $newCfg = preg_replace("/'webhook_secret'\s*=>\s*'[^']*',/", "'webhook_secret' => '" . addslashes($webhook_secret) . "',", $cfg, 1);
                } else {
                    // insert before token_cache_file line
                    $newCfg = preg_replace("/('token_cache_file'\s*=>\s*__DIR__\s*\.\s*'\/token.json',)/", "'webhook_secret' => '" . addslashes($webhook_secret) . "',\n    $1", $cfg, 1);
                }
                if ($newCfg !== null && $newCfg !== $cfg) {
                    // write a backup
                    @copy($cfgPath, $cfgPath . '.bak');
                    file_put_contents($cfgPath, $newCfg);
                }
            }
        }
    }
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    error_log('update_api_settings error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
