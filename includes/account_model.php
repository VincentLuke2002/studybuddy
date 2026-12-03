<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/mailer.php';

function issue_account_token(int $userId, string $purpose, int $validMinutes): string
{
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $pdo = db();
    $pdo->prepare('UPDATE account_tokens SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL')->execute([$userId, $purpose]);
    $stmt = $pdo->prepare('INSERT INTO account_tokens (user_id, purpose, token_hash, expires_at) VALUES (?, ?, ?, TIMESTAMPADD(MINUTE, ?, NOW()))');
    $stmt->execute([$userId, $purpose, $hash, $validMinutes]);
    return $token;
}

function consume_account_token(string $token, string $purpose): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT t.*, u.email, u.first_name FROM account_tokens t INNER JOIN users u ON u.id = t.user_id WHERE t.token_hash = ? AND t.purpose = ? AND t.used_at IS NULL AND t.expires_at > NOW() AND t.created_at > TIMESTAMPADD(MINUTE, ?, NOW()) FOR UPDATE');
        $stmt->execute([hash('sha256', $token), $purpose, $purpose === 'reset_password' ? -30 : -1440]);
        $record = $stmt->fetch();
        if (!$record) {
            $pdo->rollBack();
            return null;
        }
        $pdo->prepare('UPDATE account_tokens SET used_at = NOW() WHERE id = ?')->execute([(int) $record['id']]);
        $pdo->commit();
        return $record;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function send_verification_email(array $user): bool
{
    if (!account_token_send_allowed((int) $user['id'], 'verify_email')) return true;
    $token = issue_account_token((int) $user['id'], 'verify_email', 1440);
    $link = APP_URL . '/verify_email.php?token=' . urlencode($token);
    $html = '<h2>Verify your StudyBuddy email</h2><p>Hi ' . e($user['first_name']) . ', confirm that this email belongs to you.</p><p><a href="' . e($link) . '">Verify email</a></p><p>This link expires in 24 hours.</p>';
    return send_app_mail($user['email'], 'Verify your StudyBuddy email', $html);
}

function send_password_reset_email(array $user): bool
{
    if (!account_token_send_allowed((int) $user['id'], 'reset_password')) return true;
    $token = issue_account_token((int) $user['id'], 'reset_password', 30);
    $link = APP_URL . '/reset_password.php?token=' . urlencode($token);
    $html = '<h2>Reset your StudyBuddy password</h2><p>Hi ' . e($user['first_name']) . ', use the link below to choose a new password.</p><p><a href="' . e($link) . '">Reset password</a></p><p>This link expires in 30 minutes. Ignore this message if you did not request it.</p>';
    return send_app_mail($user['email'], 'Reset your StudyBuddy password', $html);
}

function account_token_send_allowed(int $userId, string $purpose): bool
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM account_tokens WHERE user_id=? AND purpose=? AND created_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)');
    $stmt->execute([$userId, $purpose]);
    return (int) $stmt->fetchColumn() === 0;
}

function login_is_rate_limited(string $email, string $ip): bool
{
    $stmt = db()->prepare('SELECT SUM(email=?) account_failures, SUM(ip_address=?) address_failures FROM login_attempts WHERE (email=? OR ip_address=?) AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
    $stmt->execute([$email, $ip, $email, $ip]);
    $counts = $stmt->fetch();
    return (int)$counts['account_failures'] >= 5 || (int)$counts['address_failures'] >= 30;
}

function record_login_failure(string $email, string $ip): void
{
    db()->prepare('INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)')->execute([$email, $ip]);
}

function clear_login_failures(string $email, string $ip): void
{
    db()->prepare('DELETE FROM login_attempts WHERE email = ? AND ip_address = ?')->execute([$email, $ip]);
}
