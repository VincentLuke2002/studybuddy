<?php
require_once __DIR__ . '/includes/auth.php';

$user = require_login();
$active = 'settings';
$pageTitle = 'Change Password';
$pageSubtitle = 'Confirm your current password before choosing a new one.';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $currentPassword = (string)($_POST['current_password'] ?? '');
    $newPassword = (string)($_POST['new_password'] ?? '');
    $confirmation = (string)($_POST['password_confirmation'] ?? '');
    $passwordRules = password_errors($newPassword);

    if (!password_verify($currentPassword, $user['password_hash'])) $errors[] = 'Your current password is incorrect.';
    elseif ($newPassword !== $confirmation) $errors[] = 'The new passwords do not match.';
    elseif ($passwordRules) $errors[] = 'Your new password needs ' . implode(', ', $passwordRules) . '.';
    elseif (password_verify($newPassword, $user['password_hash'])) $errors[] = 'Choose a password different from your current password.';

    if (!$errors) {
        db()->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash_secure($newPassword), (int)$user['id']]);
        login_user((int)$user['id']);
        set_flash('success', 'Password changed securely.');
        redirect('settings.php#account');
    }
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Change Password - StudyBuddy</title><link rel="stylesheet" href="assets/css/tailwind.css?v=20261203a"><link rel="stylesheet" href="assets/css/style.css?v=20261203b"></head><body class="bg-[var(--paper)]"><div class="flex"><?php include 'includes/sidebar.php'; ?><main class="flex-1 px-8 py-8 max-w-[850px]"><?php include 'includes/topbar.php'; ?><?php if($errors): ?><div class="app-flash mb-5 rounded-xl border px-4 py-3 text-sm font-semibold" style="background:#FFEAE6;color:var(--coral);border-color:#FFDAD3"><?= e($errors[0]) ?></div><?php endif; ?><form method="POST" class="card p-8 space-y-5"><?= csrf_field() ?><div class="field"><label for="current_password">Current password</label><input id="current_password" name="current_password" type="password" autocomplete="current-password" required></div><div class="field"><label for="new_password">New password</label><input id="new_password" name="new_password" type="password" autocomplete="new-password" minlength="12" required><p class="text-xs text-[var(--muted)] mt-2">At least 12 characters with uppercase, lowercase, a number, and a symbol.</p></div><div class="field"><label for="password_confirmation">Confirm new password</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" required></div><div class="flex gap-3"><button class="btn-primary">Change Password</button><a href="settings.php#account" class="btn-ghost bg-white">Cancel</a></div></form></main></div></body></html>
