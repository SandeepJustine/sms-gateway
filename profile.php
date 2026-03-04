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
$stmt = $pdo->prepare("SELECT username, email, password, api_key, sender_id, theme_color, custom_css, logo_path, provider_update_url FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

$api_key = $user['api_key'] ?? '';
$sender_id = $user['sender_id'] ?? '';
$provider_update_url = $user['provider_update_url'] ?? '';
$username = $user['username'] ?? '';
$email = $user['email'] ?? '';
$theme_color = $user['theme_color'] ?: '#3B82F6';
$custom_css = $user['custom_css'] ?: '';
$logo_path = $user['logo_path'] ?: '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_api'])) {
        $api_key = $_POST['api_key'] ?? '';
        $sender_id = $_POST['sender_id'] ?? '';
        $provider_update_url = trim($_POST['provider_update_url'] ?? '');
        // Ensure column exists before updating
        try {
            $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'provider_update_url'");
            if ($col && $col->rowCount() === 0) {
                $pdo->exec("ALTER TABLE users ADD COLUMN provider_update_url TEXT NULL");
            }
        } catch (Throwable $e) {
            // non-fatal: log and continue (update may still fail)
            error_log('provider_update_url column check failed: ' . $e->getMessage());
        }
        
        $stmt = $pdo->prepare("UPDATE users SET api_key = ?, sender_id = ?, provider_update_url = ? WHERE id = ?");
        if ($stmt->execute([$api_key, $sender_id, $provider_update_url, $user_id])) {
            $success = 'API settings updated successfully.';
        } else {
            $error = 'Failed to update API settings.';
        }
    } elseif (isset($_POST['update_design'])) {
        $primary_color = $_POST['primary_color'] ?? '#3B82F6';
        // Note: secondary color is not stored directly in schema; keep UI but only update theme_color for now.
        $stmt = $pdo->prepare("UPDATE users SET theme_color = ? WHERE id = ?");
        if ($stmt->execute([$primary_color, $user_id])) {
            $theme_color = $primary_color;
            $success = 'Design preferences updated successfully.';
        } else {
            $error = 'Failed to update design preferences.';
        }
    } elseif (isset($_POST['update_details'])) {
        $new_username = trim($_POST['username'] ?? $username);
        $new_email = trim($_POST['email'] ?? $email);
        $new_sender = trim($_POST['sender_id'] ?? $sender_id);

        if ($new_username === '' || strlen($new_username) < 3) {
            $error = 'Username must be at least 3 characters.';
        } elseif (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please provide a valid email address.';
        } else {
            // Uniqueness checks
            $uStmt = $pdo->prepare("SELECT COUNT(*) AS cnt FROM users WHERE username = ? AND id <> ?");
            $uStmt->execute([$new_username, $user_id]);
            $userExists = (int)$uStmt->fetch(PDO::FETCH_ASSOC)['cnt'] > 0;

            $eStmt = $pdo->prepare("SELECT COUNT(*) AS cnt FROM users WHERE email = ? AND id <> ?");
            $eStmt->execute([$new_email, $user_id]);
            $emailExists = (int)$eStmt->fetch(PDO::FETCH_ASSOC)['cnt'] > 0;

            if ($userExists) {
                $error = 'Username is already taken.';
            } elseif ($emailExists) {
                $error = 'Email is already in use.';
            } else {
                $upd = $pdo->prepare("UPDATE users SET username = ?, email = ?, sender_id = ? WHERE id = ?");
                if ($upd->execute([$new_username, $new_email, $new_sender, $user_id])) {
                    $username = $new_username;
                    $email = $new_email;
                    $sender_id = $new_sender;
                    $_SESSION['username'] = $new_username; // keep session in sync
                    $success = 'Account details updated.';
                } else {
                    $error = 'Failed to update account details.';
                }
            }
        }
    } elseif (isset($_POST['change_password'])) {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if ($new !== $confirm) {
            $error = 'New password and confirmation do not match.';
        } elseif (strlen($new) < 8) {
            $error = 'New password must be at least 8 characters.';
        } elseif (!password_verify($current, $user['password'])) {
            $error = 'Current password is incorrect.';
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $pUpd = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            if ($pUpd->execute([$hash, $user_id])) {
                $success = 'Password changed successfully.';
            } else {
                $error = 'Failed to change password.';
            }
        }
    } elseif (isset($_POST['update_branding'])) {
        // Handle logo upload and custom CSS update
        $new_css = $_POST['custom_css'] ?? $custom_css;
        $new_logo_path = $logo_path;

        if (!empty($_FILES['logo_file']['name'])) {
            $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/jpg' => 'jpg'];
            $mime = $_FILES['logo_file']['type'] ?? '';
            $size = $_FILES['logo_file']['size'] ?? 0;
            $tmp = $_FILES['logo_file']['tmp_name'] ?? '';
            if (!isset($allowed[$mime])) {
                $error = 'Logo must be a PNG or JPEG image.';
            } elseif ($size > 2 * 1024 * 1024) { // 2MB
                $error = 'Logo file is too large (max 2MB).';
            } elseif (!is_uploaded_file($tmp)) {
                $error = 'Invalid logo upload.';
            } else {
                $ext = $allowed[$mime];
                $uploadsDir = __DIR__ . '/assets/uploads';
                if (!is_dir($uploadsDir)) {
                    @mkdir($uploadsDir, 0755, true);
                }
                $filename = 'logo_user_' . $user_id . '_' . time() . '.' . $ext;
                $dest = $uploadsDir . '/' . $filename;
                if (move_uploaded_file($tmp, $dest)) {
                    // Store relative path for web
                    $new_logo_path = 'assets/uploads/' . $filename;
                } else {
                    $error = 'Failed to save uploaded logo.';
                }
            }
        }

        if (!$error) {
            $stmt = $pdo->prepare("UPDATE users SET custom_css = ?, logo_path = ? WHERE id = ?");
            if ($stmt->execute([$new_css, $new_logo_path, $user_id])) {
                $custom_css = $new_css;
                $logo_path = $new_logo_path;
                $success = 'Branding updated successfully.';
            } else {
                $error = 'Failed to update branding.';
            }
        }
    }
}
?>

<?php include 'templates/header.php'; ?>

<div class="max-w-6xl mx-auto px-4 py-8">
    <div class="mb-8 border-b border-gray-200 pb-5">
        <h2 class="text-3xl font-extrabold text-gray-900 tracking-tight">Profile Settings</h2>
        <p class="mt-2 text-sm text-gray-500">Manage your account credentials, API configuration, and dashboard branding.</p>
    </div>

    <?php if ($error): ?>
        <div class="mb-6 flex items-center p-4 bg-red-50 border-l-4 border-red-500 text-red-700 rounded-r-lg shadow-sm">
            <svg class="w-5 h-5 mr-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"></path></svg>
            <span class="font-medium"><?php echo $error; ?></span>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="mb-6 flex items-center p-4 bg-green-50 border-l-4 border-green-500 text-green-700 rounded-r-lg shadow-sm">
            <svg class="w-5 h-5 mr-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path></svg>
            <span class="font-medium"><?php echo $success; ?></span>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        
        <div class="lg:col-span-2 space-y-8">
            
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="px-6 py-4 bg-gray-50 border-b border-gray-100">
                    <h3 class="text-lg font-bold text-gray-800">Account Information</h3>
                </div>
                <div class="p-6">
                    <form method="POST" action="" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="col-span-1">
                            <label for="username" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Username</label>
                            <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?>"
                                   class="w-full px-4 py-2 bg-white border border-gray-200 rounded-lg focus:ring-2 focus:ring-[var(--primary-color)] focus:border-transparent outline-none transition-all" required>
                        </div>
                        <div class="col-span-1">
                            <label for="email" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Email Address</label>
                            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
                                   class="w-full px-4 py-2 bg-white border border-gray-200 rounded-lg focus:ring-2 focus:ring-[var(--primary-color)] focus:border-transparent outline-none transition-all" required>
                        </div>
                        <div class="col-span-full">
                            <button type="submit" name="update_details" class="btn-primary-custom px-6 py-2.5 rounded-lg font-bold text-sm shadow-md transition-all active:scale-95">
                                Save Account Changes
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="px-6 py-4 bg-gray-50 border-b border-gray-100 flex items-center justify-between">
                    <h3 class="text-lg font-bold text-gray-800">Developer Settings</h3>
                    <span class="px-2 py-1 bg-blue-100 text-blue-700 text-[10px] font-bold rounded uppercase">API v2.0</span>
                </div>
                <div class="p-6">
                    <form method="POST" action="" class="space-y-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label for="api_key" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Gateway API Key</label>
                                <div class="relative">
                                    <input type="text" id="api_key" name="api_key" placeholder="Enter your provider key"
                                           value="<?php echo htmlspecialchars($api_key ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                           class="w-full pl-4 pr-10 py-2 bg-gray-50 border border-gray-200 rounded-lg font-mono text-sm focus:bg-white transition-all outline-none">
                                    <svg class="w-4 h-4 text-gray-400 absolute right-3 top-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"></path></svg>
                                </div>
                            </div>
                            <div>
                                <label for="sender_id" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Default Sender ID</label>
                                <input type="text" id="sender_id" name="sender_id" placeholder="e.g. MYCOMPANY"
                                       value="<?php echo htmlspecialchars($sender_id ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                       class="w-full px-4 py-2 bg-gray-50 border border-gray-200 rounded-lg font-bold text-gray-700 outline-none focus:bg-white transition-all">
                            </div>
                            <div class="col-span-full">
                                <label for="provider_update_url" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Provider Update URL</label>
                                <input type="url" id="provider_update_url" name="provider_update_url" placeholder="https://provider.example.com/update-balance"
                                       value="<?php echo htmlspecialchars($provider_update_url ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                       class="w-full px-4 py-2 bg-gray-50 border border-gray-200 rounded-lg text-sm outline-none focus:bg-white transition-all">
                                <p class="text-xs text-gray-400 mt-1">Optional: endpoint your provider exposes to update their balance when a top-up succeeds.</p>
                            </div>
                        </div>
                        <button type="submit" name="update_api" class="btn-primary-custom px-6 py-2.5 rounded-lg font-bold text-sm shadow-md">
                            Update API Credentials
                        </button>
                    </form>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="px-6 py-4 bg-gray-50 border-b border-gray-100">
                    <h3 class="text-lg font-bold text-gray-800">Whitelabel & Customization</h3>
                </div>
                <div class="p-6">
                    <form method="POST" action="" enctype="multipart/form-data" class="space-y-6">
                        <div class="flex flex-col md:flex-row gap-8 items-start">
                            <div class="flex-shrink-0">
                                <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-3">System Logo</label>
                                <div class="relative group">
                                    <div class="h-24 w-48 border-2 border-dashed border-gray-200 rounded-xl flex items-center justify-center bg-gray-50 overflow-hidden">
                                        <?php if (!empty($logo_path)): ?>
                                            <img src="<?php echo htmlspecialchars($logo_path, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo" class="max-h-full object-contain p-2" />
                                        <?php else: ?>
                                            <svg class="w-8 h-8 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                        <?php endif; ?>
                                    </div>
                                    <input type="file" id="logo_file" name="logo_file" accept="image/png,image/jpeg" class="absolute inset-0 opacity-0 cursor-pointer">
                                </div>
                                <p class="mt-2 text-[10px] text-gray-400">PNG/JPG up to 2MB. Recommended 200x50px.</p>
                            </div>
                            
                            <div class="flex-1 w-full">
                                <label for="custom_css" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Global Overrides (CSS)</label>
                                <textarea id="custom_css" name="custom_css" rows="4" placeholder="/* Add your custom styles here */"
                                          class="w-full px-4 py-2 bg-gray-900 text-green-400 font-mono text-xs rounded-lg outline-none focus:ring-2 focus:ring-indigo-500"><?php echo htmlspecialchars($custom_css, ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>
                        </div>
                        <button type="submit" name="update_branding" class="w-full md:w-auto bg-indigo-600 hover:bg-indigo-700 text-white px-8 py-2.5 rounded-lg font-bold text-sm shadow-md transition-all">
                            Apply Branding
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="space-y-8">
            
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100">
                    <h3 class="text-sm font-bold text-gray-900 uppercase tracking-wider">UI Theme</h3>
                </div>
                <div class="p-6">
                    <form method="POST" action="" class="space-y-5">
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-2">Primary Action Color</label>
                            <div class="flex items-center gap-4">
                                <input type="color" id="primary_color" name="primary_color" value="<?php echo htmlspecialchars($theme_color); ?>"
                                       class="h-10 w-10 border-none bg-transparent cursor-pointer rounded overflow-hidden">
                                <span class="text-sm font-mono text-gray-500"><?php echo htmlspecialchars($theme_color); ?></span>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-2">Secondary Accent</label>
                            <div class="flex items-center gap-4">
                                <input type="color" id="secondary_color" name="secondary_color" value="#1E40AF"
                                       class="h-10 w-10 border-none bg-transparent cursor-pointer rounded">
                                <span class="text-sm font-mono text-gray-500">#1E40AF</span>
                            </div>
                        </div>
                        <div class="pt-2">
                            <button type="submit" name="update_design" class="w-full py-2 bg-gray-900 text-white rounded-lg text-xs font-bold hover:bg-black transition-all">
                                Update Colors
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 bg-red-50/30">
                    <h3 class="text-sm font-bold text-red-900 uppercase tracking-wider">Security</h3>
                </div>
                <div class="p-6">
                    <form method="POST" action="" class="space-y-4">
                        <div>
                            <input type="password" name="current_password" placeholder="Current Password" required
                                   class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg outline-none focus:border-red-300 focus:ring-2 focus:ring-red-100">
                        </div>
                        <div>
                            <input type="password" name="new_password" placeholder="New Password" required
                                   class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg outline-none focus:border-red-300 focus:ring-2 focus:ring-red-100">
                        </div>
                        <div>
                            <input type="password" name="confirm_password" placeholder="Confirm New" required
                                   class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg outline-none focus:border-red-300 focus:ring-2 focus:ring-red-100">
                        </div>
                        <button type="submit" name="change_password" class="w-full py-2 bg-red-600 text-white rounded-lg text-xs font-bold hover:bg-red-700 transition-all shadow-sm">
                            Update Password
                        </button>
                    </form>
                </div>
            </div>

            <div class="p-5 bg-orange-50 rounded-xl border border-orange-100">
                <h4 class="text-orange-800 text-xs font-bold uppercase mb-1">Developer Tip</h4>
                <p class="text-orange-700 text-[11px] leading-relaxed">
                    Changes to API settings take effect immediately. Ensure your webhook endpoints are updated if you change your Gateway key.
                </p>
            </div>
        </div>
    </div>
</div>
<?php include 'templates/footer.php'; ?>