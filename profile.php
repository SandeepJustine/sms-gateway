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
$stmt = $pdo->prepare("SELECT username, email, password, `api-key` as api_key, sender_id, theme_color, secondary_color, custom_css, logo_path, provider_update_url FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

$api_key = $user['api_key'] ?? '';
$sender_id = $user['sender_id'] ?? '';
$provider_update_url = $user['provider_update_url'] ?? '';
$username = $user['username'] ?? '';
$email = $user['email'] ?? '';
$theme_color = $user['theme_color'] ?: '#3B82F6';
$secondary_color_saved = $user['secondary_color'] ?? '#1E40AF';
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $secondary_color_saved)) $secondary_color_saved = '#1E40AF';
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
        
        $stmt = $pdo->prepare("UPDATE users SET `api-key` = ?, sender_id = ?, provider_update_url = ? WHERE id = ?");
        if ($stmt->execute([$api_key, $sender_id, $provider_update_url, $user_id])) {
            $success = 'API settings updated successfully.';
        } else {
            $error = 'Failed to update API settings.';
        }
    } elseif (isset($_POST['update_design'])) {
        $primary_color = $_POST['primary_color'] ?? '#3B82F6';
        $secondary_input = $_POST['secondary_color'] ?? '#1E40AF';
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $primary_color))   $primary_color   = '#3B82F6';
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $secondary_input))  $secondary_input  = '#1E40AF';
        // Ensure secondary_color column exists
        try {
            $pdo->exec("ALTER TABLE users ADD COLUMN secondary_color VARCHAR(10) NOT NULL DEFAULT '#1E40AF'");
        } catch (Exception $e) { /* column already exists */ }
        $stmt = $pdo->prepare("UPDATE users SET theme_color = ?, secondary_color = ? WHERE id = ?");
        if ($stmt->execute([$primary_color, $secondary_input, $user_id])) {
            $theme_color = $primary_color;
            $secondary_color_saved = $secondary_input;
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

<div class="space-y-8 pb-10">

    <!-- Page Hero -->
    <div class="relative overflow-hidden rounded-2xl p-6 md:p-8" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
        <div class="absolute inset-0 opacity-10" style="background-image: radial-gradient(circle at 20% 50%, white 1px, transparent 1px), radial-gradient(circle at 80% 20%, white 1px, transparent 1px); background-size: 40px 40px;"></div>
        <div class="relative flex flex-col md:flex-row md:items-center gap-5">
            <div class="h-16 w-16 rounded-2xl bg-white/20 backdrop-blur-sm border border-white/30 flex items-center justify-center shrink-0 text-2xl font-extrabold text-white">
                <?php echo strtoupper(substr($username, 0, 1)); ?>
            </div>
            <div>
                <p class="text-white/70 text-xs font-bold uppercase tracking-widest mb-0.5">Account</p>
                <h2 class="text-2xl md:text-3xl font-extrabold text-white"><?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?></h2>
                <p class="text-white/60 text-sm mt-0.5"><?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="flex items-start gap-3 p-4 bg-red-50 border border-red-200 rounded-xl text-red-700">
            <svg class="w-5 h-5 shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"></path></svg>
            <span class="text-sm font-medium"><?php echo htmlspecialchars($error); ?></span>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="flex items-start gap-3 p-4 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-700">
            <svg class="w-5 h-5 shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path></svg>
            <span class="text-sm font-medium"><?php echo htmlspecialchars($success); ?></span>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        
        <div class="lg:col-span-2 space-y-6">
            
            <!-- Account Information -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                    <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                        <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-800">Account Information</h3>
                </div>
                <div class="p-6">
                    <form method="POST" action="" class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <label for="username" class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Username</label>
                            <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?>"
                                   class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:border-transparent transition" required>
                        </div>
                        <div>
                            <label for="email" class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Email Address</label>
                            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
                                   class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:border-transparent transition" required>
                        </div>
                        <div class="col-span-full">
                            <button type="submit" name="update_details" class="inline-flex items-center gap-2 px-6 py-3 rounded-xl text-white text-sm font-bold shadow-lg transition-all duration-200 hover:-translate-y-0.5" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); box-shadow: 0 4px 14px -2px color-mix(in srgb, var(--primary-color) 40%, transparent);">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                Save Account Changes
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Developer / API Settings -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="flex items-center justify-between px-6 pt-5 pb-4 border-b border-slate-100">
                    <div class="flex items-center gap-3">
                        <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                            <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"/></svg>
                        </div>
                        <h3 class="text-base font-bold text-slate-800">Developer Settings</h3>
                    </div>
                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider" style="background: color-mix(in srgb, var(--primary-color) 12%, transparent); color: var(--primary-color);">API v2.0</span>
                </div>
                <div class="p-6">
                    <form method="POST" action="" class="space-y-5">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <div>
                                <label for="api_key" class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Gateway API Key</label>
                                <div class="relative">
                                    <input type="text" id="api_key" name="api_key" placeholder="Enter your provider key"
                                           value="<?php echo htmlspecialchars($api_key ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                           class="w-full pl-4 pr-10 py-3 border border-slate-200 rounded-xl text-sm font-mono text-slate-700 bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:border-transparent transition">
                                    <svg class="w-4 h-4 text-slate-400 absolute right-3 top-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                                </div>
                            </div>
                            <div>
                                <label for="sender_id" class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Default Sender ID</label>
                                <input type="text" id="sender_id" name="sender_id" placeholder="e.g. MYCOMPANY"
                                       value="<?php echo htmlspecialchars($sender_id ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                       class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm font-semibold text-slate-700 bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:border-transparent transition">
                            </div>
                            <div class="col-span-full">
                                <label for="provider_update_url" class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Provider Update URL</label>
                                <input type="url" id="provider_update_url" name="provider_update_url" placeholder="https://provider.example.com/update-balance"
                                       value="<?php echo htmlspecialchars($provider_update_url ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                       class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-700 bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:border-transparent transition">
                                <p class="text-xs text-slate-400 mt-1.5">Optional: endpoint your provider exposes to update their balance when a top-up succeeds.</p>
                            </div>
                        </div>
                        <button type="submit" name="update_api" class="inline-flex items-center gap-2 px-6 py-3 rounded-xl text-white text-sm font-bold shadow-lg transition-all duration-200 hover:-translate-y-0.5" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); box-shadow: 0 4px 14px -2px color-mix(in srgb, var(--primary-color) 40%, transparent);">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            Update API Credentials
                        </button>
                    </form>
                </div>
            </div>

            <!-- Whitelabel & Customization -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                    <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, #8b5cf6, #6d28d9);">
                        <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-800">Whitelabel &amp; Customization</h3>
                </div>
                <div class="p-6">
                    <form method="POST" action="" enctype="multipart/form-data" class="space-y-6">
                        <div class="flex flex-col md:flex-row gap-6 items-start">
                            <div class="shrink-0">
                                <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-2">System Logo</label>
                                <div class="relative group cursor-pointer">
                                    <div class="h-24 w-48 border-2 border-dashed border-slate-200 rounded-xl flex flex-col items-center justify-center bg-slate-50 overflow-hidden hover:border-slate-300 transition group-hover:bg-slate-100">
                                        <?php if (!empty($logo_path)): ?>
                                            <img src="<?php echo htmlspecialchars($logo_path, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo" class="max-h-full object-contain p-2" />
                                        <?php else: ?>
                                            <svg class="w-7 h-7 text-slate-300 mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            <span class="text-[11px] text-slate-400">Click to upload</span>
                                        <?php endif; ?>
                                    </div>
                                    <input type="file" id="logo_file" name="logo_file" accept="image/png,image/jpeg" class="absolute inset-0 opacity-0 cursor-pointer">
                                </div>
                                <p class="mt-2 text-[10px] text-slate-400">PNG/JPG · max 2MB · 200×50px recommended</p>
                            </div>
                            <div class="flex-1 w-full">
                                <label for="custom_css" class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Global CSS Overrides</label>
                                <textarea id="custom_css" name="custom_css" rows="5" placeholder="/* Add your custom styles here */"
                                          class="w-full px-4 py-3 bg-slate-900 text-emerald-400 font-mono text-xs rounded-xl outline-none focus:ring-2 focus:ring-violet-500 resize-none"><?php echo htmlspecialchars($custom_css, ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>
                        </div>
                        <button type="submit" name="update_branding" class="inline-flex items-center gap-2 px-6 py-3 rounded-xl text-white text-sm font-bold shadow-lg transition-all duration-200 hover:-translate-y-0.5" style="background: linear-gradient(135deg, #8b5cf6, #6d28d9); box-shadow: 0 4px 14px -2px rgba(139,92,246,0.35);">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            Apply Branding
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Right Sidebar -->
        <div class="space-y-6">

            <!-- UI Theme -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                    <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                        <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-800">UI Theme</h3>
                </div>
                <div class="p-6">
                    <form method="POST" action="" class="space-y-5">
                        <div>
                            <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-2">Primary Color</label>
                            <div class="flex items-center gap-3">
                                <div class="relative">
                                    <input type="color" id="primary_color" name="primary_color" value="<?php echo htmlspecialchars($theme_color); ?>"
                                           class="h-11 w-11 border border-slate-200 rounded-xl cursor-pointer p-1 bg-white">
                                </div>
                                <div>
                                    <p class="text-sm font-mono font-semibold text-slate-700" id="primaryColorHex"><?php echo htmlspecialchars($theme_color); ?></p>
                                    <p class="text-[11px] text-slate-400">Buttons, links, accents</p>
                                </div>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-2">Secondary Color</label>
                            <div class="flex items-center gap-3">
                                <input type="color" id="secondary_color" name="secondary_color" value="<?php echo htmlspecialchars($secondary_color_saved); ?>"
                                       class="h-11 w-11 border border-slate-200 rounded-xl cursor-pointer p-1 bg-white">
                                <div>
                                    <p class="text-sm font-mono font-semibold text-slate-700" id="secondaryColorHex"><?php echo htmlspecialchars($secondary_color_saved); ?></p>
                                    <p class="text-[11px] text-slate-400">Gradients, hover states</p>
                                </div>
                            </div>
                        </div>
                        <button type="submit" name="update_design" class="w-full py-3 rounded-xl text-white text-sm font-bold transition-all duration-200 hover:-translate-y-0.5" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                            Update Colors
                        </button>
                    </form>
                </div>
            </div>

            <!-- Security / Change Password -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                    <div class="p-2 rounded-lg bg-red-50 shrink-0">
                        <svg class="h-4 w-4 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-800">Change Password</h3>
                </div>
                <div class="p-6">
                    <form method="POST" action="" class="space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Current Password</label>
                            <input type="password" name="current_password" placeholder="••••••••" required
                                   class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-300 focus:outline-none focus:ring-2 focus:ring-red-300 focus:border-transparent transition">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">New Password</label>
                            <input type="password" name="new_password" placeholder="Min. 8 characters" required
                                   class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-300 focus:outline-none focus:ring-2 focus:ring-red-300 focus:border-transparent transition">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Confirm New Password</label>
                            <input type="password" name="confirm_password" placeholder="Repeat new password" required
                                   class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-300 focus:outline-none focus:ring-2 focus:ring-red-300 focus:border-transparent transition">
                        </div>
                        <button type="submit" name="change_password" class="w-full py-3 rounded-xl text-white text-sm font-bold transition-all duration-200 hover:-translate-y-0.5 shadow-lg" style="background: linear-gradient(135deg, #ef4444, #b91c1c); box-shadow: 0 4px 14px -2px rgba(239,68,68,0.35);">
                            Update Password
                        </button>
                    </form>
                </div>
            </div>

            <!-- Developer Tip -->
            <div class="p-5 rounded-2xl border border-amber-200 bg-amber-50">
                <div class="flex items-start gap-2">
                    <svg class="w-4 h-4 text-amber-500 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <div>
                        <p class="text-amber-800 text-xs font-bold uppercase tracking-wide mb-1">Developer Tip</p>
                        <p class="text-amber-700 text-[11px] leading-relaxed">API settings take effect immediately. Update your webhook endpoints if you change your Gateway key.</p>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>
<script>
    // Live preview: update CSS variables and hex labels on the fly
    document.getElementById('primary_color')?.addEventListener('input', function(){
        document.getElementById('primaryColorHex').textContent = this.value;
        document.documentElement.style.setProperty('--primary-color', this.value);
    });
    document.getElementById('secondary_color')?.addEventListener('input', function(){
        document.getElementById('secondaryColorHex').textContent = this.value;
        document.documentElement.style.setProperty('--secondary-color', this.value);
    });
</script>
<?php include 'templates/footer.php'; ?>