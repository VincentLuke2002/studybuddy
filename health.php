<?php
require_once __DIR__ . '/includes/db.php';
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
try {
    db()->query('SELECT 1')->fetchColumn();
    echo 'ok';
} catch (Throwable $error) {
    http_response_code(503);
    echo 'unavailable';
}
