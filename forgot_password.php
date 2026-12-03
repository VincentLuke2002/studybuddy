<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/account_model.php';
require_guest();
$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = normalize_email($_POST['email'] ?? '');
    if (valid_email($email)) {
        $stmt = db()->prepare('SELECT id,email,first_name FROM users WHERE email=? LIMIT 1');
        $stmt->execute([$email]);
        if ($account = $stmt->fetch()) send_password_reset_email($account);
    }
    $sent = true;
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Reset password - StudyBuddy</title><link rel="stylesheet" href="assets/css/tailwind.css?v=20261203a"><link rel="stylesheet" href="assets/css/style.css?v=20261203b"></head>
<body class="bg-[var(--paper)] min-h-screen flex items-center justify-center px-6"><div class="card p-10 max-w-md w-full"><h1 class="font-display text-2xl font-bold mb-2">Reset your password</h1><p class="text-sm text-[var(--muted)] mb-7">Enter your account email. If it matches an account, we'll send a secure reset link.</p>
<?php if ($sent): ?><div class="mb-5 rounded-xl border px-4 py-3 text-sm font-semibold" style="background:#EFFFD1;color:var(--lime-deep);border-color:#DDF6A1">If that account exists, a reset link is on its way.</div><?php endif; ?>
<form method="POST" class="flex flex-col gap-5"><?= csrf_field() ?><div class="field"><label for="email">Email</label><input type="email" id="email" name="email" autocomplete="email" required></div><button class="btn-primary">Send reset link</button></form><a href="login.php" class="block text-sm text-center mt-6 font-semibold">Back to login</a></div></body></html>
