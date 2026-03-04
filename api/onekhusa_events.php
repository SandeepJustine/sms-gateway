<?php
// Server-Sent Events endpoint to stream payment updates to logged-in users
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (!isLoggedIn()) {
    http_response_code(401);
    echo "Not authorized";
    exit;
}

header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('Connection: keep-alive');

set_time_limit(0);
ignore_user_abort(true);

$userId = $_SESSION['user_id'];
$lastId = isset($_SERVER['HTTP_LAST_EVENT_ID']) ? (int)$_SERVER['HTTP_LAST_EVENT_ID'] : 0;

// Release session lock so other requests from this user aren't blocked by the long-running SSE
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

// Try to disable PHP output buffering and enable implicit flush to send SSE data immediately
@ini_set('output_buffering', '0');
@ini_set('zlib.output_compression', '0');
if (function_exists('ob_get_level')) {
    while (ob_get_level() > 0) ob_end_flush();
}
@ob_implicit_flush(true);

// Send a keepalive comment
function send_comment($msg = ''){
    echo ": $msg\n\n";
    @ob_flush();
    @flush();
}

function send_event($id, $event, $data){
    echo "id: $id\n";
    if ($event) echo "event: $event\n";
    echo "data: " . json_encode($data) . "\n\n";
    @ob_flush();
    @flush();
}

send_comment('connected');

// Ensure webhook_events table exists to avoid runtime errors when SSE starts
try {
    $pdo->exec('CREATE TABLE IF NOT EXISTS webhook_events (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        reference_number VARCHAR(128) NOT NULL,
        event_type VARCHAR(64) DEFAULT NULL,
        payload JSON NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )');
} catch (Exception $e) {
    gateway_log('onekhusa.events.create_table_err', ['error' => $e->getMessage()]);
}

$lastSent = time();
while (!connection_aborted()) {
    try {
        // Query for new webhook_events for this user
        $stmt = $pdo->prepare('SELECT id, reference_number, event_type, payload, created_at FROM webhook_events WHERE user_id = ? AND id > ? ORDER BY id ASC');
        $stmt->execute([$userId, $lastId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $lastId = (int)$r['id'];
            $data = ['reference' => $r['reference_number'], 'event' => $r['event_type'], 'payload' => json_decode($r['payload'], true)];
            send_event($r['id'], 'payment', $data);
            $lastSent = time();
        }
    } catch (Exception $e) {
        // ignore errors but log
        gateway_log('onekhusa.events.err', ['error' => $e->getMessage()]);
    }

    // send ping every 20s to keep connection alive
    if (time() - $lastSent >= 20) {
        send_comment('ping');
        $lastSent = time();
    }

    sleep(2);
}

exit;
