<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/collaboration_model.php';
$user = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('home.php');
verify_csrf();
$action = $_POST['action'] ?? '';
$targetUserId = (int) ($_POST['target_user_id'] ?? 0);
$returnTo = safe_return_path($_POST['return_to'] ?? 'home.php');

if ($action === 'block' || $action === 'unblock') {
    $blocked = $action === 'block';
    if (set_user_blocked((int)$user['id'], $targetUserId, $blocked)) {
        set_flash('success', $blocked ? 'User blocked. They can no longer message or discover you.' : 'User unblocked.');
    }
    redirect($returnTo);
}

if ($action === 'report') {
    $reason = $_POST['reason'] ?? '';
    $allowed = ['spam','harassment','unsafe','impersonation','other'];
    if (in_array($reason, $allowed, true) && $targetUserId !== (int)$user['id']) {
        $stmt = db()->prepare('INSERT INTO reports(reporter_id,target_user_id,session_id,reason,details) VALUES(?,?,?,?,?)');
        $stmt->execute([(int)$user['id'], $targetUserId ?: null, (int)($_POST['session_id']??0) ?: null, $reason, clean_text($_POST['details']??'',1000)]);
        set_flash('success', 'Report submitted for review. Thank you for helping keep StudyBuddy safe.');
    }
    redirect($returnTo);
}

redirect($returnTo);
