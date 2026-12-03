<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/notification_model.php';

$user = require_login();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$notifications = array_map(static function (array $notification): array {
    $url = 'home.php';
    if (!empty($notification['session_id'])) {
        $url = 'session_details.php?id=' . (int) $notification['session_id'];
    } elseif (stripos((string) $notification['title'], 'Study Buddy request') !== false) {
        $url = 'buddies.php';
    }

    return [
        'id' => (int) $notification['id'],
        'title' => (string) $notification['title'],
        'body' => (string) $notification['body'],
        'url' => $url,
        'is_read' => (bool) $notification['is_read'],
        'time_label' => notification_time_label($notification['created_at']),
    ];
}, fetch_notifications((int) $user['id']));

echo json_encode([
    'unread_count' => unread_notifications_count((int) $user['id']),
    'notifications' => $notifications,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
