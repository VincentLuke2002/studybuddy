<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        ini_set('session.cookie_secure', '1');
    }
    if (SESSION_DRIVER === 'database') {
        require_once __DIR__ . '/database_session_handler.php';
        session_set_save_handler(new DatabaseSessionHandler(), true);
    }
    session_start();
}

// Authenticated views contain user-specific relationship and notification
// state. Prevent browsers, proxies, and back/forward cache from reusing one
// account's stale Study Buddy controls after a login, logout, or response.
header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('Vary: Cookie', false);

if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

function current_user(): ?array
{
    static $user = null;
    static $loaded = false;

    if ($loaded) {
        return $user;
    }

    $loaded = true;

    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch() ?: null;

    if (!$user || empty($user['email_verified_at'])
        || !hash_equals(hash('sha256', $user['password_hash']), (string)($_SESSION['auth_fingerprint'] ?? ''))
        || time() - (int)($_SESSION['last_activity'] ?? 0) > 1800
        || time() - (int)($_SESSION['authenticated_at'] ?? 0) > 43200) {
        $_SESSION = [];
        session_regenerate_id(true);
        $user = null;
    } elseif ((bool) ($user['show_online_status'] ?? true) && (empty($_SESSION['presence_updated_at']) || time() - (int) $_SESSION['presence_updated_at'] >= 120)) {
        db()->prepare('UPDATE users SET last_seen_at=NOW() WHERE id=?')->execute([(int) $user['id']]);
        $_SESSION['presence_updated_at'] = time();
        $user['last_seen_at'] = date('Y-m-d H:i:s');
    }

    if ($user) $_SESSION['last_activity'] = time();

    return $user;
}

function require_login(): array
{
    $user = current_user();

    if (!$user) {
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode(['error' => 'Please log in again to continue.']));
        }
        $next = urlencode($_SERVER['REQUEST_URI'] ?? 'home.php');
        $basePath = rtrim((string)(parse_url(APP_URL, PHP_URL_PATH) ?: ''), '/');
        redirect($basePath . '/login.php?next=' . $next);
    }

    return $user;
}

function require_guest(): void
{
    if (current_user()) {
        redirect('home.php');
    }
}

function login_user(int $userId): void
{
    $stmt = db()->prepare('SELECT password_hash FROM users WHERE id=? AND email_verified_at IS NOT NULL');
    $stmt->execute([$userId]);
    $passwordHash = $stmt->fetchColumn();
    if (!$passwordHash) throw new RuntimeException('Account unavailable.');
    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['user_id'] = $userId;
    $_SESSION['last_regenerated'] = time();
    $_SESSION['authenticated_at'] = time();
    $_SESSION['last_activity'] = time();
    $_SESSION['auth_fingerprint'] = hash('sha256', $passwordHash);
}

function refresh_session_id(): void
{
    if (!isset($_SESSION['last_regenerated']) || time() - (int) $_SESSION['last_regenerated'] > 900) {
        session_regenerate_id(true);
        $_SESSION['last_regenerated'] = time();
    }
}

if (!empty($_SESSION['user_id'])) {
    refresh_session_id();
}

function logout_user(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }

    session_destroy();
}
