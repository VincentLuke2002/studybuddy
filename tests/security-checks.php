<?php
require '/var/www/html/includes/auth.php';
require '/var/www/html/includes/account_model.php';
require '/var/www/html/includes/file_storage.php';
function security_check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
$mode = $argv[1] ?? 'helpers';
$pdo = db();
if ($mode === 'session') {
    $id = (int)$pdo->query('SELECT id FROM users WHERE email_verified_at IS NOT NULL ORDER BY id LIMIT 1')->fetchColumn();
    login_user($id);
    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE users SET password_hash=CONCAT(password_hash,'revoked') WHERE id=?")->execute([$id]);
        security_check(current_user() === null, 'Old session survived a password change.');
    } finally { $pdo->rollBack(); }
} elseif ($mode === 'idle') {
    $id = (int)$pdo->query('SELECT id FROM users WHERE email_verified_at IS NOT NULL ORDER BY id LIMIT 1')->fetchColumn();
    login_user($id);
    $_SESSION['last_activity'] = time() - 1801;
    security_check(current_user() === null, 'Idle session did not expire.');
} elseif ($mode === 'absolute') {
    $id = (int)$pdo->query('SELECT id FROM users WHERE email_verified_at IS NOT NULL ORDER BY id LIMIT 1')->fetchColumn();
    login_user($id);
    $_SESSION['authenticated_at'] = time() - 43201;
    security_check(current_user() === null, 'Session exceeded its maximum lifetime.');
} elseif ($mode === 'token') {
    $pdo->beginTransaction();
    try {
        $id = (int)$pdo->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
        $token = issue_account_token($id,'reset_password',30);
        $stmt = $pdo->prepare('SELECT TIMESTAMPDIFF(SECOND,NOW(),expires_at) FROM account_tokens WHERE token_hash=?');
        $stmt->execute([hash('sha256',$token)]);
        $seconds = (int)$stmt->fetchColumn();
        security_check($seconds >= 1798 && $seconds <= 1800, 'Reset token expiry changed with application/database timezone.');
    } finally { $pdo->rollBack(); }
} elseif ($mode === 'rate') {
    $pdo->beginTransaction();
    try {
        $email = 'security-'.bin2hex(random_bytes(8)).'@example.invalid';
        for ($i=0;$i<5;$i++) record_login_failure($email,'198.51.100.'.($i+1));
        security_check(login_is_rate_limited($email,'203.0.113.250'), 'Rotating IPs bypassed account throttling.');
        $ip = '192.0.2.250';
        for ($i=0;$i<30;$i++) record_login_failure($i.$email,$ip);
        security_check(login_is_rate_limited('different-'.$email,$ip), 'Rotating emails bypassed IP throttling.');
        security_check(!login_is_rate_limited('clean-'.$email,'192.0.2.249'), 'Unrelated login blocked.');
    } finally { $pdo->rollBack(); }
} else {
    foreach (['https://evil.invalid','//evil.invalid','/\\evil.invalid',"home.php\r\nX-Test: injected",'javascript:alert(1)'] as $url) {
        security_check(safe_return_path($url) === 'home.php', 'Unsafe redirect accepted.');
    }
    security_check(safe_return_path('/messages.php?user=8') === '/messages.php?user=8', 'Local redirect rejected.');
    $rejected = false;
    try { store_uploaded_file(['error'=>0,'tmp_name'=>'/etc/passwd','size'=>100],8,'message',['text/plain'=>'txt'],1000); }
    catch (RuntimeException $error) { $rejected = true; }
    security_check($rejected, 'Non-upload filesystem read was accepted.');
}
echo "PASS: $mode security checks\n";
