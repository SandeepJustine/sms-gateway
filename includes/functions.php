<?php
require_once 'config/database.php';

function sendSMS($user_id, $recipient, $message) {
    global $pdo;
    
    // Get user's API key and sender_id and balance
    $stmt = $pdo->prepare("SELECT api_key, sender_id, balance FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        return ['success' => false, 'message' => 'User not found.'];
    }
    
    $api_key = $user['api_key'];
    $sender_id = $user['sender_id'];
    $balance = $user['balance'];
    
    if (empty($api_key) || empty($sender_id)) {
        return ['success' => false, 'message' => 'API key or Sender ID not set.'];
    }
    
    if ($balance <= 0) {
        return ['success' => false, 'message' => 'Insufficient balance.'];
    }
    
    // Here we call the SMS gateway API
    $url = 'https://api.smsprovider.com/send'; // Replace with actual API endpoint
    $data = [
        'api_key' => $api_key,
        'sender_id' => $sender_id,
        'recipient' => $recipient,
        'message' => $message
    ];
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    // Assume the API returns a JSON response with a 'success' field
    $responseData = json_decode($response, true);
    
    if ($httpCode == 200 && isset($responseData['success']) && $responseData['success']) {
        // Deduct one SMS from balance
        $new_balance = $balance - 1;
        $stmt = $pdo->prepare("UPDATE users SET balance = ? WHERE id = ?");
        $stmt->execute([$new_balance, $user_id]);
        
        // Log the SMS
        $stmt = $pdo->prepare("INSERT INTO sms_logs (user_id, recipient, message, status) VALUES (?, ?, ?, 'sent')");
        $stmt->execute([$user_id, $recipient, $message]);
        
        return ['success' => true, 'message' => 'SMS sent successfully.'];
    } else {
        // Log the failed attempt
        $stmt = $pdo->prepare("INSERT INTO sms_logs (user_id, recipient, message, status) VALUES (?, ?, ?, 'failed')");
        $stmt->execute([$user_id, $recipient, $message]);
        
        $error = isset($responseData['message']) ? $responseData['message'] : 'Unknown error';
        return ['success' => false, 'message' => 'SMS gateway error: ' . $error];
    }
}
?>