<?php
date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Asia/Manila');

if (!defined('APP_NAME')) {
    define('APP_NAME', 'StudyBuddy Finder');
}

if (!defined('DB_HOST')) {
    define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
}

if (!defined('DB_PORT')) {
    define('DB_PORT', (int) (getenv('DB_PORT') ?: 3306));
}

if (!defined('DB_NAME')) {
    define('DB_NAME', getenv('DB_NAME') ?: 'studybuddy');
}

if (!defined('DB_USER')) {
    define('DB_USER', getenv('DB_USER') ?: 'root');
}

if (!defined('DB_PASS')) {
    define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
}

if (!defined('APP_URL')) {
    define('APP_URL', rtrim(getenv('APP_URL') ?: 'http://localhost/studybuddy', '/'));
}

if (!defined('APP_ENV')) {
    define('APP_ENV', getenv('APP_ENV') ?: 'development');
}

if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', filter_var(getenv('APP_DEBUG') ?: '0', FILTER_VALIDATE_BOOL));
}

if (!defined('TRUST_PROXY')) {
    define('TRUST_PROXY', filter_var(getenv('TRUST_PROXY') ?: '0', FILTER_VALIDATE_BOOL));
}

if (!defined('DB_SSL')) {
    define('DB_SSL', filter_var(getenv('DB_SSL') ?: '0', FILTER_VALIDATE_BOOL));
}

if (!defined('SESSION_DRIVER')) {
    define('SESSION_DRIVER', strtolower(getenv('SESSION_DRIVER') ?: 'files'));
}

if (!defined('FILE_STORAGE_DRIVER')) {
    define('FILE_STORAGE_DRIVER', strtolower(getenv('FILE_STORAGE_DRIVER') ?: 'filesystem'));
}

if (TRUST_PROXY && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
    $_SERVER['HTTPS'] = 'on';
}

if (!defined('MAIL_HOST')) {
    define('MAIL_HOST', getenv('MAIL_HOST') ?: '');
    define('MAIL_PORT', (int) (getenv('MAIL_PORT') ?: 1025));
    define('MAIL_FROM', getenv('MAIL_FROM') ?: 'no-reply@studybuddy.local');
    define('MAIL_USER', getenv('MAIL_USER') ?: '');
    define('MAIL_PASS', getenv('MAIL_PASS') ?: '');
    define('MAIL_ENCRYPTION', strtolower(getenv('MAIL_ENCRYPTION') ?: 'none'));
}

if (APP_ENV === 'production') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

if (!defined('UPLOAD_DIR')) {
    define('UPLOAD_DIR', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'avatars');
}

if (!defined('UPLOAD_URL')) {
    define('UPLOAD_URL', 'uploads/avatars');
}
