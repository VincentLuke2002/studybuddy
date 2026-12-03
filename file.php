<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/message_model.php';

$user = require_login();
$localPath = null;
if (isset($_GET['path'])) {
    $path = (string)$_GET['path'];
    if (!preg_match('#^uploads/messages/[a-f0-9]{40}\.[a-z0-9]+$#D', $path)) { http_response_code(404); exit('File not found.'); }
    $stmt = db()->prepare("SELECT attachment_name original_name,attachment_mime mime_type,'message' purpose FROM direct_messages WHERE attachment_path=? AND deleted_at IS NULL UNION ALL SELECT attachment_name,attachment_mime,'message' FROM session_messages WHERE attachment_path=? AND deleted_at IS NULL LIMIT 1");
    $stmt->execute([$path,$path]);
    $file = $stmt->fetch();
    $localPath = __DIR__ . '/' . $path;
} else {
$fileId = max(0, (int) ($_GET['id'] ?? 0));
$stmt = db()->prepare('SELECT id, owner_id, purpose, original_name, mime_type, file_size, content FROM stored_files WHERE id = ? LIMIT 1');
$stmt->execute([$fileId]);
$file = $stmt->fetch();
$path = 'file.php?id=' . $fileId;
}

if (!$file) {
    http_response_code(404);
    exit('File not found.');
}

$allowed = $file['purpose'] === 'avatar';
if (!$allowed) {
    $direct = db()->prepare('SELECT sender_id,recipient_id FROM direct_messages WHERE attachment_path = ? AND deleted_at IS NULL AND (sender_id = ? OR recipient_id = ?) LIMIT 1');
    $direct->execute([$path, (int) $user['id'], (int) $user['id']]);
    $message = $direct->fetch();
    $otherId = $message ? ((int)$message['sender_id'] === (int)$user['id'] ? (int)$message['recipient_id'] : (int)$message['sender_id']) : 0;
    $allowed = $message && message_context_allowed('direct', $otherId, (int)$user['id']);
}
if (!$allowed) {
    $group = db()->prepare('SELECT 1 FROM session_messages sm INNER JOIN study_sessions s ON s.id = sm.session_id LEFT JOIN session_participants sp ON sp.session_id = s.id AND sp.user_id = ? LEFT JOIN session_member_restrictions r ON r.session_id = s.id AND r.user_id = ? WHERE sm.attachment_path = ? AND sm.deleted_at IS NULL AND (s.host_id = ? OR sp.user_id IS NOT NULL) AND r.user_id IS NULL LIMIT 1');
    $group->execute([(int) $user['id'], (int) $user['id'], $path, (int) $user['id']]);
    $allowed = (bool) $group->fetchColumn();
}

if (!$allowed) {
    http_response_code(403);
    exit('You do not have access to this file.');
}

if ($localPath && !is_file($localPath)) { http_response_code(404); exit('File not found.'); }
header('Content-Type: ' . $file['mime_type']);
header('Content-Length: ' . ($localPath ? filesize($localPath) : (int)$file['file_size']));
header('Cache-Control: private, no-store, max-age=0');
$disposition = str_starts_with($file['mime_type'], 'image/') ? 'inline' : 'attachment';
header("Content-Disposition: {$disposition}; filename*=UTF-8''" . rawurlencode($file['original_name']));
if ($localPath) readfile($localPath);
else echo $file['content'];
