<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/growth_model.php';
$user = require_login();
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok'=>false]); exit; }
verify_csrf();
$minutes = (int)($_POST['minutes'] ?? 0);
$taskId = (int)($_POST['task_id'] ?? 0) ?: null;
$ok = record_focus_log((int)$user['id'], $minutes, $taskId);
if (!$ok) http_response_code(422);
echo json_encode(['ok'=>$ok,'stats'=>focus_stats((int)$user['id'])]);
