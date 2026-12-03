<?php
require '/var/www/html/includes/message_model.php';
$pdo=db();
$pair=$pdo->query("SELECT user_one_id a,user_two_id b FROM study_buddy_relationships WHERE status='accepted' LIMIT 1")->fetch();
if (!$pair) exit("SKIP: requires an existing accepted buddy pair.\n");
$pdo->beginTransaction();
try {
    $blocked=false;
    for($i=0;$i<31;$i++) {
        try { send_advanced_message('direct',(int)$pair['b'],(int)$pair['a'],'__messaging_rate_test__',0,null,bin2hex(random_bytes(16))); }
        catch(RuntimeException $error) { if($error->getCode()!==429) throw $error; $blocked=true; break; }
    }
    if(!$blocked) throw new RuntimeException('Message throttling failed.');
    echo "PASS: excessive message sends are throttled; test messages rolled back\n";
} finally { $pdo->rollBack(); }
