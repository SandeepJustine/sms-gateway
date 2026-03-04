<?php
// OneKhusa webhook receiver
// Receives provider event POSTs and updates payment_requests + user balance

header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
// Load config (returns array)
$conf = require __DIR__ . '/../config/config.php';

// webhook signature verification
$webhookSecret = isset($conf['webhook_secret']) ? trim((string)$conf['webhook_secret']) : '';
// Read raw payload
$raw = file_get_contents('php://input');

// Helper: base64url (RFC4648) without padding
function b64url_encode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

// Fetch signature from common headers (case-insensitive)
$sigHeader = '';
if (function_exists('getallheaders')) {
    $h = getallheaders();
    $lower = [];
    foreach ($h as $k => $v) $lower[strtolower($k)] = $v;
    $candidates = ['signature', 'x-signature', 'x-onekhusa-signature', 'x-onekhusa-sign', 'x-signature-sha256'];
    foreach ($candidates as $c) {
        if (isset($lower[$c]) && trim($lower[$c]) !== '') { $sigHeader = trim($lower[$c]); break; }
    }
}
// Also allow raw SERVER headers as fallback
if ($sigHeader === '') {
    $serverCandidates = ['HTTP_SIGNATURE','HTTP_X_SIGNATURE','HTTP_X_ONEKHUSA_SIGNATURE','HTTP_X_ONEKHUSA_SIGN'];
    foreach ($serverCandidates as $s) {
        if (!empty($_SERVER[$s])) { $sigHeader = trim($_SERVER[$s]); break; }
    }
}

// If a secret is configured, require signature and validate
if ($webhookSecret !== '') {
    if ($sigHeader === '') {
        gateway_log('onekhusa.webhook.missing_signature', ['remote' => $_SERVER['REMOTE_ADDR'] ?? '']);
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Missing signature header']);
        exit;
    }
    // Some providers prefix with algo, e.g. "sha256=..."; strip if present
    if (strpos($sigHeader, '=') !== false) {
        $parts = explode('=', $sigHeader, 2);
        $sigVal = trim($parts[1]);
    } else {
        $sigVal = $sigHeader;
    }
    // Compute expected signature: HMAC-SHA256 of raw payload, base64url encoded
    $expectedBin = hash_hmac('sha256', $raw, $webhookSecret, true);
    $expected = b64url_encode($expectedBin);
    if (!hash_equals($expected, $sigVal)) {
        gateway_log('onekhusa.webhook.signature_mismatch', ['expected' => $expected, 'received' => $sigVal]);
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Invalid signature']);
        exit;
    }
    // signature valid
    gateway_log('onekhusa.webhook.signature_valid', ['reference_hint' => substr($raw,0,200)]);
}

$payload = json_decode($raw, true);

gateway_log('onekhusa.webhook.received', ['raw' => $raw]);

if (!$payload) {
    gateway_log('onekhusa.webhook.invalid_json', ['raw' => $raw]);
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid JSON']);
    exit;
}

// Attempt to extract a reference identifier from payload
$reference = '';
$possible = [
    'referenceNumber', 'transactionReferenceNumber', 'transactionReference', 'reference',
    'reference_number', 'transaction_reference'
];
foreach ($possible as $k) {
    if (isset($payload[$k]) && is_string($payload[$k]) && trim($payload[$k]) !== '') {
        $reference = trim($payload[$k]);
        break;
    }
}

// check nested structures
if (!$reference) {
    // try common nested keys
    if (isset($payload['data']) && is_array($payload['data'])) {
        foreach ($possible as $k) {
            if (isset($payload['data'][$k]) && is_string($payload['data'][$k]) && trim($payload['data'][$k]) !== '') {
                $reference = trim($payload['data'][$k]);
                break;
            }
        }
    }
}

// fallback: maybe provider includes transaction object
if (!$reference && isset($payload['transaction']) && is_array($payload['transaction'])) {
    foreach ($possible as $k) {
        if (isset($payload['transaction'][$k]) && is_string($payload['transaction'][$k]) && trim($payload['transaction'][$k]) !== '') {
            $reference = trim($payload['transaction'][$k]);
            break;
        }
    }
}

if (!$reference) {
    gateway_log('onekhusa.webhook.no_reference', ['payload' => $payload]);
    // still respond 200 so provider won't retry indefinitely, but indicate we couldn't process
    http_response_code(200);
    echo json_encode(['success' => false, 'message' => 'No reference found']);
    exit;
}

try {
    // Find matching payment_request
    $stmt = $pdo->prepare('SELECT * FROM payment_requests WHERE reference_number = ? LIMIT 1');
    $stmt->execute([$reference]);
    $pr = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$pr) {
        gateway_log('onekhusa.webhook.no_payment_request', ['reference' => $reference]);
        http_response_code(200);
        echo json_encode(['success' => false, 'message' => 'No matching payment request']);
        exit;
    }

    // Determine status from payload
    $status = '';
    // look for common fields
    if (isset($payload['status'])) $status = $payload['status'];
    elseif (isset($payload['data']['status'])) $status = $payload['data']['status'];
    elseif (isset($payload['transaction']['status'])) $status = $payload['transaction']['status'];
    elseif (isset($payload['eventType'])) $status = $payload['eventType'];

    $statusLower = strtolower((string)$status);
    $isSuccess = in_array($statusLower, ['success','completed','paid','ok','confirmed','settled','completed_payment'], true);

    // Update provider_response and status
    $upd = $pdo->prepare('UPDATE payment_requests SET provider_response = ?, status = ? WHERE id = ?');
    $newStatus = $isSuccess ? 'completed' : ($statusLower === '' ? $pr['status'] : 'pending');
    $upd->execute([json_encode($payload), $newStatus, $pr['id']]);

    // If transaction now completed and wasn't completed before, credit user
    if ($isSuccess && strtolower($pr['status']) !== 'completed') {
        $userId = (int)$pr['user_id'];
        $smsQty = isset($pr['sms_quantity']) ? (int)$pr['sms_quantity'] : 0;
        $amount = isset($pr['amount']) ? (float)$pr['amount'] : 0.0;

        // update users balance (sms_balance assumed integer units)
        if ($smsQty > 0) {
            $u = $pdo->prepare('SELECT sms_balance, api_key, sender_id FROM users WHERE id = ?');
            $u->execute([$userId]);
            $row = $u->fetch(PDO::FETCH_ASSOC) ?: [];
            $prevUnits = (int)($row['sms_balance'] ?? 0);
            $newUnits = $prevUnits + $smsQty;
            $up = $pdo->prepare('UPDATE users SET sms_balance = ? WHERE id = ?');
            $up->execute([$newUnits, $userId]);

            // record in balance_history
            try {
                $desc = sprintf('Top-up via webhook: +%d units, ref=%s', $smsQty, $reference);
                $ins = $pdo->prepare('INSERT INTO balance_history (user_id, transaction_type, amount, previous_balance, new_balance, description) VALUES (?, "credit", ?, ?, ?, ?)');
                $ins->execute([$userId, (float)$amount, $prevUnits, $newUnits, $desc]);
            } catch (Exception $e) {
                gateway_log('onekhusa.webhook.balance_history_err', ['error' => $e->getMessage()]);
            }
            // Prepare provider-update payload to enqueue into existing webhook_events table
            try {
                    $provider_event = [
                        'sender_id' => $row['sender_id'] ?? null,
                        'api_key' => $row['api_key'] ?? null,
                        'amount' => (float)$amount,
                        'sms_quantity' => (int)$smsQty,
                        'reference' => $reference,
                        '_attempts' => 0,
                    ];
                // We'll insert this as a separate webhook_events row with event_type 'provider_update'
                $provider_payload = json_encode($provider_event);
            } catch (Exception $e) {
                gateway_log('onekhusa.webhook.prepare_provider_event_err', ['error' => $e->getMessage()]);
                $provider_payload = null;
            }
        }
    }

    // Create a short-lived event record for SSE consumption
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS webhook_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            reference_number VARCHAR(128) NOT NULL,
            event_type VARCHAR(64) DEFAULT NULL,
            payload JSON NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )');
        $insE = $pdo->prepare('INSERT INTO webhook_events (user_id, reference_number, event_type, payload) VALUES (?, ?, ?, ?)');
        $insE->execute([$pr['user_id'], $reference, $status ?: null, json_encode($payload)]);
        // If provider payload prepared, insert a provider_update event for background processing
        if (!empty($provider_payload)) {
            try {
                $insE2 = $pdo->prepare('INSERT INTO webhook_events (user_id, reference_number, event_type, payload) VALUES (?, ?, ?, ?)');
                $insE2->execute([$pr['user_id'], $reference, 'provider_update', $provider_payload]);
            } catch (Exception $e) {
                gateway_log('onekhusa.webhook.provider_event_insert_error', ['error' => $e->getMessage()]);
            }
        }
    } catch (Exception $e) {
        gateway_log('onekhusa.webhook.event_insert_error', ['error' => $e->getMessage()]);
    }

    http_response_code(200);
    echo json_encode(['success' => true]);
    exit;
} catch (Exception $e) {
    gateway_log('onekhusa.webhook.error', ['error' => $e->getMessage()]);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error']);
    exit;
}
