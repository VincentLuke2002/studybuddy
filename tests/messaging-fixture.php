<?php
require '/var/www/html/includes/auth.php';
require '/var/www/html/includes/file_storage.php';
$action = $argv[1] ?? '';
$nonce = $argv[2] ?? '';
if (!preg_match('/^[a-f0-9]{40}$/D',$nonce)) throw new RuntimeException('Invalid fixture ID');
$prefix = '__messaging_'.$nonce;
$stateFile = '/tmp/messaging-'.$nonce.'.json';
$pdo = db();
if ($action === 'setup') {
    $pair = $pdo->query("SELECT user_one_id a,user_two_id b FROM study_buddy_relationships WHERE status='accepted' LIMIT 1")->fetch();
    if (!$pair) throw new RuntimeException('Requires an existing accepted buddy pair');
    $a=(int)$pair['a']; $b=(int)$pair['b'];
    $third=(int)$pdo->query("SELECT id FROM users WHERE id NOT IN ($a,$b) LIMIT 1")->fetchColumn();
    $reads=$pdo->query("SELECT id,read_at FROM direct_messages WHERE (sender_id=$a AND recipient_id=$b) OR (sender_id=$b AND recipient_id=$a)")->fetchAll();
    $pdo->prepare('INSERT INTO study_sessions(host_id,title,subject,course_strand,description,location,session_date,start_time,end_time,capacity,estimated_expenses) VALUES(?,?,?,?,?,?,DATE_ADD(CURDATE(),INTERVAL 1 DAY),?,?,?,0)')->execute([$a,$prefix,'Test','Test',$prefix,'Online','10:00:00','11:00:00',4]);
    $group=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO session_participants(session_id,user_id) VALUES(?,?),(?,?)')->execute([$group,$a,$group,$b]);
    $state=['sender'=>$a,'recipient'=>$b,'third'=>$third,'group'=>$group,'prefix'=>$prefix,'reads'=>$reads];
    file_put_contents($stateFile,json_encode($state));
    $stmt=$pdo->prepare('INSERT INTO direct_messages(sender_id,recipient_id,body,created_at) VALUES(?,?,?,NOW()-INTERVAL 2 DAY)');
    for($i=0;$i<105;$i++) $stmt->execute([$a,$b,$prefix.' history '.$i]);
    unset($state['reads']); echo json_encode($state);
} elseif ($action === 'session') {
    login_user((int)$argv[3]); echo json_encode(['id'=>session_id(),'csrf'=>csrf_token()]); session_write_close();
} elseif ($action === 'cleanup' && is_file($stateFile)) {
    $state=json_decode(file_get_contents($stateFile),true);
    $stmt=$pdo->prepare('SELECT id,attachment_path FROM direct_messages WHERE body LIKE ? OR client_request_id LIKE ?');
    $stmt->execute([$prefix.'%',substr($nonce,0,24).'%']);
    $messageRows=$stmt->fetchAll();
    $ids=array_column($messageRows,'id');
    foreach($messageRows as $message) if($message['attachment_path']) delete_stored_file($message['attachment_path']);
    if($ids) {
        $marks=implode(',',array_fill(0,count($ids),'?'));
        foreach(['message_reactions','message_pins'] as $table) $pdo->prepare("DELETE FROM $table WHERE context_type='direct' AND message_id IN ($marks)")->execute($ids);
        $pdo->prepare("DELETE FROM direct_messages WHERE id IN ($marks)")->execute($ids);
    }
    $pdo->prepare('DELETE FROM study_sessions WHERE id=? AND title=?')->execute([$state['group'],$prefix]);
    foreach($state['reads'] as $read) $pdo->prepare('UPDATE direct_messages SET read_at=? WHERE id=?')->execute([$read['read_at'],$read['id']]);
    $pdo->prepare('DELETE FROM message_typing WHERE scope_key=?')->execute(['d:'.min($state['sender'],$state['recipient']).':'.max($state['sender'],$state['recipient'])]);
    unlink($stateFile);
}
