<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/account_model.php';
require_guest();
$token = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');
    if ($problems = password_errors($password)) $errors[] = 'Password needs ' . implode(', ', $problems) . '.';
    elseif ($password !== $confirm) $errors[] = 'Passwords do not match.';
    else {
        $record = consume_account_token($token, 'reset_password');
        if (!$record) $errors[] = 'This reset link is invalid or expired.';
        else {
            db()->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash_secure($password), (int) $record['user_id']]);
            db()->prepare("UPDATE account_tokens SET used_at=NOW() WHERE user_id=? AND purpose='reset_password' AND used_at IS NULL")->execute([(int) $record['user_id']]);
            set_flash('success', 'Password changed. You can now log in.');
            redirect('login.php');
        }
    }
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Choose password - StudyBuddy</title><link rel="stylesheet" href="assets/css/tailwind.css?v=20261203a"><link rel="stylesheet" href="assets/css/style.css?v=20261203b"></head><body class="bg-[var(--paper)] min-h-screen flex items-center justify-center px-6"><div class="card p-10 max-w-md w-full"><h1 class="font-display text-2xl font-bold mb-2">Choose a new password</h1><p class="text-sm text-[var(--muted)] mb-7">Use at least 12 characters with upper and lowercase letters, a number, and a symbol.</p><?php if ($errors): ?><div class="mb-5 rounded-xl border px-4 py-3 text-sm font-semibold" style="background:#FFEAE6;color:var(--coral);border-color:#FFDAD3"><?= e($errors[0]) ?></div><?php endif; ?><form method="POST" class="flex flex-col gap-5"><?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>"><div class="field"><label for="password">New password</label><input type="password" id="password" name="password" minlength="12" autocomplete="new-password" required></div><div class="field"><label for="confirm_password">Confirm password</label><input type="password" id="confirm_password" name="confirm_password" minlength="12" autocomplete="new-password" required></div><button class="btn-primary">Update password</button></form></div></body></html>
