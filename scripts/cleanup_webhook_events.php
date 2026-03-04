<?php
// Cleanup script to purge old webhook_events rows
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$days = 7; // keep events for 7 days
try {
    $stmt = $pdo->prepare('DELETE FROM webhook_events WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)');
    $stmt->execute([$days]);
    $count = $stmt->rowCount();
    gateway_log('webhook_events.cleanup', ['deleted' => $count]);
    echo "Deleted $count rows\n";
} catch (Exception $e) {
    gateway_log('webhook_events.cleanup_error', ['error' => $e->getMessage()]);
    echo "Error: " . $e->getMessage() . "\n";
}
