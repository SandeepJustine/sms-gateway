<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$error = '';
$success = '';

// Fetch current user data
$stmt = $pdo->prepare("SELECT api_key, sender_id, design_preferences FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

$api_key = $user['api_key'];
$sender_id = $user['sender_id'];
$design_preferences = $user['design_preferences'] ? json_decode($user['design_preferences'], true) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_api'])) {
        $api_key = $_POST['api_key'] ?? '';
        $sender_id = $_POST['sender_id'] ?? '';
        
        $stmt = $pdo->prepare("UPDATE users SET api_key = ?, sender_id = ? WHERE id = ?");
        if ($stmt->execute([$api_key, $sender_id, $user_id])) {
            $success = 'API settings updated successfully.';
        } else {
            $error = 'Failed to update API settings.';
        }
    } elseif (isset($_POST['update_design'])) {
        $primary_color = $_POST['primary_color'] ?? '#3B82F6';
        $secondary_color = $_POST['secondary_color'] ?? '#1E40AF';
        
        $design_preferences = [
            'primary_color' => $primary_color,
            'secondary_color' => $secondary_color
        ];
        
        $stmt = $pdo->prepare("UPDATE users SET design_preferences = ? WHERE id = ?");
        if ($stmt->execute([json_encode($design_preferences), $user_id])) {
            $success = 'Design preferences updated successfully.';
        } else {
            $error = 'Failed to update design preferences.';
        }
    }
}
?>

<?php include 'templates/header.php'; ?>

<div class="max-w-4xl mx-auto">
    <h2 class="text-3xl font-bold mb-6">Profile Settings</h2>

    <?php if ($error): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
            <?php echo $error; ?>
        </div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
            <?php echo $success; ?>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
        <div class="bg-white p-6 rounded-lg shadow-lg">
            <h3 class="text-xl font-bold mb-4">API Settings</h3>
            <form method="POST" action="">
                <div class="mb-4">
                    <label for="api_key" class="block text-gray-700">API Key</label>
                    <input type="text" id="api_key" name="api_key" value="<?php echo htmlspecialchars($api_key); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:border-blue-500">
                </div>
                <div class="mb-4">
                    <label for="sender_id" class="block text-gray-700">Sender ID</label>
                    <input type="text" id="sender_id" name="sender_id" value="<?php echo htmlspecialchars($sender_id); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:border-blue-500">
                </div>
                <button type="submit" name="update_api" class="bg-blue-500 text-white py-2 px-4 rounded hover:bg-blue-700">
                    Update API Settings
                </button>
            </form>
        </div>

        <div class="bg-white p-6 rounded-lg shadow-lg">
            <h3 class="text-xl font-bold mb-4">Design Preferences</h3>
            <form method="POST" action="">
                <div class="mb-4">
                    <label for="primary_color" class="block text-gray-700">Primary Color</label>
                    <input type="color" id="primary_color" name="primary_color" value="<?php echo $design_preferences['primary_color'] ?? '#3B82F6'; ?>"
                           class="w-full h-10 px-3 py-2 border border-gray-300 rounded focus:outline-none focus:border-blue-500">
                </div>
                <div class="mb-4">
                    <label for="secondary_color" class="block text-gray-700">Secondary Color</label>
                    <input type="color" id="secondary_color" name="secondary_color" value="<?php echo $design_preferences['secondary_color'] ?? '#1E40AF'; ?>"
                           class="w-full h-10 px-3 py-2 border border-gray-300 rounded focus:outline-none focus:border-blue-500">
                </div>
                <button type="submit" name="update_design" class="bg-blue-500 text-white py-2 px-4 rounded hover:bg-blue-700">
                    Update Design
                </button>
            </form>
        </div>
    </div>
</div>

<?php include 'templates/footer.php'; ?>