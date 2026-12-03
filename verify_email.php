<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/account_model.php';
$token = (string) ($_GET['token'] ?? '');
$record = consume_account_token($token, 'verify_email');
if ($record) {
    db()->prepare('UPDATE users SET email_verified_at=COALESCE(email_verified_at,NOW()) WHERE id=?')->execute([(int) $record['user_id']]);
    set_flash('success', 'Email verified. You can now log in.');
} else {
    $alreadyVerified = false;
    if (preg_match('/^[a-f0-9]{64}$/', $token)) {
        $stmt = db()->prepare("SELECT u.email_verified_at FROM account_tokens t INNER JOIN users u ON u.id=t.user_id WHERE t.token_hash=? AND t.purpose='verify_email' LIMIT 1");
        $stmt->execute([hash('sha256', $token)]);
        $alreadyVerified = !empty($stmt->fetchColumn());
    }
    set_flash(
        $alreadyVerified ? 'success' : 'error',
        $alreadyVerified ? 'Email already verified. You can log in now.' : 'That verification link is invalid or expired.'
    );
}
redirect('login.php');
