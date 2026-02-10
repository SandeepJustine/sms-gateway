<?php
if (isLoggedIn()) {
    $stmt = $pdo->prepare("SELECT design_preferences FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    $design_preferences = $user['design_preferences'] ? json_decode($user['design_preferences'], true) : [];
} else {
    $design_preferences = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk SMS Application</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .bg-custom-primary {
            background-color: <?php echo $design_preferences['primary_color'] ?? '#3B82F6'; ?>;
        }
        .bg-custom-secondary {
            background-color: <?php echo $design_preferences['secondary_color'] ?? '#1E40AF'; ?>;
        }
        .text-custom-primary {
            color: <?php echo $design_preferences['primary_color'] ?? '#3B82F6'; ?>;
        }
        .text-custom-secondary {
            color: <?php echo $design_preferences['secondary_color'] ?? '#1E40AF'; ?>;
        }
        .border-custom-primary {
            border-color: <?php echo $design_preferences['primary_color'] ?? '#3B82F6'; ?>;
        }
    </style>
</head>
<body>
    <nav class="bg-custom-primary p-4 text-white">
        <div class="container mx-auto flex justify-between">
            <a href="dashboard.php" class="text-xl font-bold">Bulk SMS</a>
            <div>
                <?php if (isLoggedIn()): ?>
                    <span class="mr-4">Welcome, <?php echo $_SESSION['username']; ?></span>
                    <a href="logout.php" class="bg-red-500 hover:bg-red-700 px-3 py-2 rounded">Logout</a>
                <?php else: ?>
                    <a href="login.php" class="bg-green-500 hover:bg-green-700 px-3 py-2 rounded">Login</a>
                    <a href="register.php" class="bg-blue-500 hover:bg-blue-700 px-3 py-2 rounded">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>
    <main class="container mx-auto mt-8">