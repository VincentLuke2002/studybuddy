<?php
require '/var/www/html/includes/auth.php';
$action = $argv[1] ?? '';
$nonce = $argv[2] ?? '';
if (!preg_match('/^[a-f0-9]{40}$/D', $nonce)) throw new RuntimeException('Invalid fixture ID');
$path = 'uploads/messages/'.$nonce.'.txt';
if ($action === 'setup') {
    $pair = db()->query("SELECT user_one_id a,user_two_id b FROM study_buddy_relationships WHERE status='accepted' LIMIT 1")->fetch();
    if (!$pair) throw new RuntimeException('An existing buddy pair is required.');
    $third = db()->query('SELECT id FROM users WHERE id NOT IN ('.(int)$pair['a'].','.(int)$pair['b'].') LIMIT 1')->fetchColumn();
    file_put_contents('/var/www/html/'.$path, 'Private security test attachment');
    db()->prepare("INSERT INTO direct_messages(sender_id,recipient_id,body,attachment_path,attachment_name,attachment_mime,attachment_size) VALUES(?,?,?,?,?,'text/plain',32)")->execute([(int)$pair['a'],(int)$pair['b'],'__security_http_'.$nonce,$path,'notes.txt']);
    echo json_encode(['sender'=>(int)$pair['a'],'recipient'=>(int)$pair['b'],'third'=>(int)$third,'path'=>$path]);
} elseif ($action === 'session') {
    login_user((int)$argv[3]);
    echo json_encode(['id'=>session_id(),'csrf'=>csrf_token()]);
    session_write_close();
} elseif ($action === 'cleanup') {
    db()->prepare('DELETE FROM direct_messages WHERE body=? AND attachment_path=?')->execute(['__security_http_'.$nonce,$path]);
    if (is_file('/var/www/html/'.$path)) unlink('/var/www/html/'.$path);
}
