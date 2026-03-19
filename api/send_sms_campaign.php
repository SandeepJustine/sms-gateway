<?php
/**
 * Bulk/Campaign SMS endpoint.
 * Accepts a CSV file upload + message and sends to all numbers in one API call.
 *
 * POST multipart/form-data:
 *   csv_file   — uploaded CSV (phone numbers in first column)
 *   message    — SMS message body
 *   sender_id  — (optional) override sender ID
 *   unicode    — (optional) "1" or "true" for Unicode mode
 */
header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/constants.php';

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not authenticated.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$userId   = $_SESSION['user_id'];
$message  = trim($_POST['message'] ?? '');
$senderId = trim($_POST['sender_id'] ?? '');
$unicode  = !empty($_POST['unicode']) && $_POST['unicode'] !== '0' && $_POST['unicode'] !== 'false';

if ($message === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Message is required.']);
    exit;
}

// ── 1. Validate uploaded CSV ──────────────────────────────────────────────────
if (empty($_FILES['csv_file']['tmp_name']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
    $uploadErr = $_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE;
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'CSV file upload failed (error code ' . $uploadErr . ').']);
    exit;
}

$mime = mime_content_type($_FILES['csv_file']['tmp_name']);
$allowedMimes = ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel', 'text/comma-separated-values'];
if (!in_array($mime, $allowedMimes, true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Uploaded file must be a CSV/text file.']);
    exit;
}

// ── 2. Parse phone numbers from CSV ──────────────────────────────────────────
$numbers = [];
$handle  = fopen($_FILES['csv_file']['tmp_name'], 'r');
if ($handle === false) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Could not read uploaded file.']);
    exit;
}

while (($row = fgetcsv($handle)) !== false) {
    $cell = isset($row[0]) ? trim((string)$row[0]) : '';
    // Strip everything except digits and leading +
    $num = preg_replace('/[^0-9+]/', '', $cell);
    // Minimum 7 digits, must look like a phone number
    if (!preg_match('/^\+?\d{7,15}$/', $num)) continue;
    $numbers[] = $num;
    if (count($numbers) >= (int)MAX_RECIPIENTS) break;
}
fclose($handle);

if (empty($numbers)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No valid phone numbers found in the CSV (expected format: one number per row in the first column).']);
    exit;
}

// Deduplicate while preserving order
$numbers = array_values(array_unique($numbers));
$totalNumbers = count($numbers);

// ── 3. Fetch user credentials & balance ──────────────────────────────────────
$stmt = $pdo->prepare("SELECT `api-key` AS api_key, sender_id, sms_balance FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    echo json_encode(['success' => false, 'message' => 'User not found.']);
    exit;
}

$apiKey          = trim($user['api_key']);
$defaultSenderId = trim($user['sender_id']);
$smsBalance      = (int)$user['sms_balance'];
$from            = $senderId ?: $defaultSenderId;

if (empty($apiKey) || empty($from)) {
    echo json_encode(['success' => false, 'message' => 'API key or Sender ID not configured. Please update your profile.']);
    exit;
}

// ── 4. Calculate required units ──────────────────────────────────────────────
$segmentLen  = $unicode ? 70 : 160;
$msgLen      = mb_strlen($message, 'UTF-8');
$unitsPerMsg = max(1, (int)ceil($msgLen / $segmentLen));
$totalUnits  = $totalNumbers * $unitsPerMsg;

if ($smsBalance < $totalUnits) {
    echo json_encode([
        'success' => false,
        'message' => "Insufficient balance. Need {$totalUnits} units for {$totalNumbers} recipient(s) × {$unitsPerMsg} unit(s)/message, but only {$smsBalance} available.",
        'required' => $totalUnits,
        'available' => $smsBalance,
    ]);
    exit;
}

// ── 5. Send campaign via gateway ─────────────────────────────────────────────
$recipientStr = implode(',', $numbers);
$url          = 'https://sms.hostingmw.store/api/messaging/bulk';
$payload      = json_encode([['recipients' => $recipientStr, 'message' => $message]]);
$headers      = [
    'Content-Type: application/json',
    'api-key: '  . $apiKey,
    'senderID: ' . $from,
];

$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL            => $url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 60,
    CURLOPT_CUSTOMREQUEST  => 'POST',
    CURLOPT_POSTFIELDS     => $payload,
    CURLOPT_HTTPHEADER     => $headers,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false,
]);
$response = curl_exec($ch);
$curlErr  = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

gateway_log('sms.campaign.request', [
    'recipients'   => $totalNumbers,
    'units_per_msg' => $unitsPerMsg,
    'total_units'  => $totalUnits,
    'sender_id'    => $from,
]);

if ($response === false) {
    gateway_log('sms.campaign.error', ['error' => $curlErr ?: 'cURL unknown error']);
    echo json_encode(['success' => false, 'message' => 'Network error: ' . ($curlErr ?: 'Unknown cURL error.')]);
    exit;
}

$responseData = json_decode($response, true);
gateway_log('sms.campaign.response', ['http_code' => $httpCode, 'raw' => is_array($responseData) ? $responseData : $response]);

$isSuccess = false;
if ($httpCode === 200) {
    if (is_array($responseData)) {
        $isSuccess = !empty($responseData['success'])
            || (isset($responseData['status']) && in_array(strtolower((string)$responseData['status']), ['success', 'ok']));
    } else {
        $isSuccess = true; // non-JSON 200 = success
    }
}

// ── 6. Deduct balance & record ────────────────────────────────────────────────
if ($isSuccess) {
    $cost       = $totalUnits * (int)DEFAULT_SMS_RATE;
    $newBalance = max(0, $smsBalance - $totalUnits);

    $pdo->prepare("UPDATE users SET sms_balance = ? WHERE id = ?")->execute([$newBalance, $userId]);

    // Single bulk log entry
    logSMS($pdo, $userId, $recipientStr, $message, $totalUnits, $cost, 'sent');

    // Balance history
    try {
        $prevCurrency = (float)($smsBalance * (int)DEFAULT_SMS_RATE);
        $newCurrency  = (float)($newBalance  * (int)DEFAULT_SMS_RATE);
        $desc = sprintf('Campaign: %d recipient(s), %d unit(s) used', $totalNumbers, $totalUnits);
        $pdo->prepare("INSERT INTO balance_history (user_id, transaction_type, amount, previous_balance, new_balance, description) VALUES (?, 'sms_charge', ?, ?, ?, ?)")
            ->execute([$userId, (float)$cost, $prevCurrency, $newCurrency, $desc]);
    } catch (Exception $e) {
        error_log('campaign balance_history insert failed: ' . $e->getMessage());
    }

    echo json_encode([
        'success'     => true,
        'message'     => "Campaign sent to {$totalNumbers} recipient(s) successfully.",
        'total'       => $totalNumbers,
        'units'       => $totalUnits,
        'cost'        => $cost,
        'new_balance' => $newBalance,
    ]);
} else {
    $errMsg = is_array($responseData)
        ? ($responseData['message'] ?? $responseData['error'] ?? 'Unknown gateway error.')
        : ($response ?: 'Unknown gateway error.');
    echo json_encode(['success' => false, 'message' => 'Campaign failed: ' . $errMsg, 'http_code' => $httpCode]);
}
