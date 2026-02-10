<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

// Get the current user's balance and info
$stmt = $pdo->prepare("SELECT balance, api_key, sender_id FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
$balance = $user['balance'];
$api_key = $user['api_key'];
$sender_id = $user['sender_id'];

// If the user doesn't have an API key and sender ID, they might be prompted to set them in the profile.

// Get the SMS logs for the user
$stmt = $pdo->prepare("SELECT * FROM sms_logs WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
$stmt->execute([$_SESSION['user_id']]);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<?php include 'templates/header.php'; ?>

<div class="grid grid-cols-1 md:grid-cols-3 gap-8">
    <div class="md:col-span-2">
        <h2 class="text-3xl font-bold mb-6">Dashboard</h2>
        <div class="bg-white p-6 rounded-lg shadow-lg mb-8">
            <h3 class="text-xl font-bold mb-4">Send SMS</h3>
            <form id="sendSmsForm">
                <div class="mb-4">
                    <label for="recipient" class="block text-gray-700">Recipient Phone Number</label>
                    <input type="text" id="recipient" name="recipient" required
                           class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:border-blue-500"
                           placeholder="e.g. +1234567890">
                </div>
                <div class="mb-4">
                    <label for="message" class="block text-gray-700">Message</label>
                    <textarea id="message" name="message" rows="4" required
                              class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:border-blue-500"
                              placeholder="Type your message here..."></textarea>
                </div>
                <button type="submit" class="bg-blue-500 text-white py-2 px-4 rounded hover:bg-blue-700">
                    Send SMS
                </button>
            </form>
        </div>

        <div class="bg-white p-6 rounded-lg shadow-lg">
            <h3 class="text-xl font-bold mb-4">Recent SMS Logs</h3>
            <table class="w-full table-auto">
                <thead>
                    <tr class="bg-gray-100">
                        <th class="px-4 py-2">Recipient</th>
                        <th class="px-4 py-2">Message</th>
                        <th class="px-4 py-2">Status</th>
                        <th class="px-4 py-2">Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                    <tr>
                        <td class="border px-4 py-2"><?php echo htmlspecialchars($log['recipient']); ?></td>
                        <td class="border px-4 py-2"><?php echo htmlspecialchars($log['message']); ?></td>
                        <td class="border px-4 py-2"><?php echo $log['status']; ?></td>
                        <td class="border px-4 py-2"><?php echo $log['created_at']; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div>
        <div class="bg-white p-6 rounded-lg shadow-lg mb-8">
            <h3 class="text-xl font-bold mb-4">Account Balance</h3>
            <p class="text-4xl font-bold text-blue-600"><?php echo $balance; ?></p>
            <p class="text-gray-600">SMS remaining</p>
        </div>

        <div class="bg-white p-6 rounded-lg shadow-lg">
            <h3 class="text-xl font-bold mb-4">API Settings</h3>
            <p class="mb-2"><strong>API Key:</strong> <?php echo $api_key ? htmlspecialchars($api_key) : 'Not set'; ?></p>
            <p class="mb-4"><strong>Sender ID:</strong> <?php echo $sender_id ? htmlspecialchars($sender_id) : 'Not set'; ?></p>
            <a href="profile.php" class="bg-green-500 text-white py-2 px-4 rounded hover:bg-green-700">Update Profile</a>
        </div>
    </div>
</div>

<script>
document.getElementById('sendSmsForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    formData.append('user_id', <?php echo $_SESSION['user_id']; ?>);
    
    fetch('send-sms.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('SMS sent successfully!');
            // Optionally, refresh the page or update the balance and logs
            location.reload();
        } else {
            alert('Failed to send SMS: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('An error occurred.');
    });
});
</script>

<?php include 'templates/footer.php'; ?>