<?php
// Dump payment_credentials table for debugging
// Usage: php scripts/dump_payment_credentials.php

require_once __DIR__ . '/../config/database.php';

try {
    $sql = 'SELECT id, user_id, provider, environment, api_key, api_secret, organisation_id, merchant_account_number, created_at, updated_at FROM payment_credentials ORDER BY id DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'count' => count($rows), 'rows' => $rows], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit(1);
}

?>
