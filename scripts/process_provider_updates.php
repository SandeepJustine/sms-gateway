<?php
// CLI script: process provider_update_jobs queue
// Usage: php scripts/process_provider_updates.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

try {
    // Ensure a reasonable execution environment
    set_time_limit(0);

    // Fetch pending provider_update events from existing webhook_events table
    $stmt = $pdo->prepare('SELECT id, user_id, reference_number, payload, created_at FROM webhook_events WHERE event_type = ? ORDER BY created_at ASC LIMIT 50');
    $stmt->execute(['provider_update']);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($events)) {
        echo "No pending provider_update events\n";
        exit(0);
    }

    // Check if users table has provider_update_url column
    $colStmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'provider_update_url'");
    $colExists = $colStmt && $colStmt->rowCount() > 0;

    foreach ($events as $ev) {
        $evId = (int)$ev['id'];
        $userId = (int)$ev['user_id'];
        $ref = $ev['reference_number'];
        $payloadRaw = $ev['payload'];
        $data = json_decode($payloadRaw, true) ?: [];
        $attempts = isset($data['_attempts']) ? (int)$data['_attempts'] : 0;

        if ($attempts >= 3) {
            // Give up after 3 attempts: remove event and log
            $del = $pdo->prepare('DELETE FROM webhook_events WHERE id = ?');
            $del->execute([$evId]);
            gateway_log('process_provider_updates.giveup', ['event_id' => $evId, 'user_id' => $userId]);
            continue;
        }

        if (!$colExists) {
            // No configured update URL; remove event and log
            $del = $pdo->prepare('DELETE FROM webhook_events WHERE id = ?');
            $del->execute([$evId]);
            gateway_log('process_provider_updates.no_update_url_column', ['event_id' => $evId, 'user_id' => $userId]);
            continue;
        }

        $userStmt = $pdo->prepare('SELECT provider_update_url FROM users WHERE id = ? LIMIT 1');
        $userStmt->execute([$userId]);
        $uRow = $userStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $updateUrl = trim((string)($uRow['provider_update_url'] ?? ''));

        if ($updateUrl === '') {
            // No URL configured for this user; remove event and log
            $del = $pdo->prepare('DELETE FROM webhook_events WHERE id = ?');
            $del->execute([$evId]);
            gateway_log('process_provider_updates.no_update_url_for_user', ['event_id' => $evId, 'user_id' => $userId]);
            continue;
        }

        // Prepare outgoing payload (exclude internal keys)
        $out = $data;
        unset($out['_attempts']);

        $ch = curl_init($updateUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($out));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json'
        ]);
        $insecure = configureCurlSSL($ch);

        gateway_log('process_provider_updates.request', ['event_id' => $evId, 'url' => $updateUrl, 'payload' => $out, 'ssl_insecure' => $insecure]);

        $response = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $success = false;
        if ($response !== false) {
            $j = json_decode($response, true);
            if (is_array($j)) {
                $status = strtolower((string)($j['status'] ?? $j['result'] ?? $j['success'] ?? ''));
                if ($status === 'ok' || $status === 'success' || $status === 'updated') {
                    $success = true;
                } elseif (isset($j['success']) && $j['success'] === true) {
                    $success = true;
                }
            } else {
                if ($httpCode === 200) $success = true;
            }
        }

        if ($success) {
            $del = $pdo->prepare('DELETE FROM webhook_events WHERE id = ?');
            $del->execute([$evId]);
            gateway_log('process_provider_updates.completed', ['event_id' => $evId, 'user_id' => $userId, 'http_code' => $httpCode]);
        } else {
            // Increment attempts inside payload and update row for retry
            $data['_attempts'] = $attempts + 1;
            $data['_last_attempt'] = date('c');
            $upd = $pdo->prepare('UPDATE webhook_events SET payload = ? WHERE id = ?');
            $upd->execute([json_encode($data), $evId]);
            gateway_log('process_provider_updates.retry', ['event_id' => $evId, 'user_id' => $userId, 'http_code' => $httpCode, 'curl_err' => $curlErr]);
        }
    }

    echo "Processed " . count($events) . " events\n";
} catch (Exception $e) {
    gateway_log('process_provider_updates.error', ['error' => $e->getMessage()]);
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
