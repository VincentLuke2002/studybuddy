<?php
require '/var/www/html/includes/message_model.php';

function check_permission(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$pdo = db();
$pairs = $pdo->query("SELECT user_one_id AS a,user_two_id AS b FROM study_buddy_relationships WHERE status='accepted'")->fetchAll();
$contacts = [];
foreach ($pairs as $pair) {
    $contacts[(int)$pair['a']][] = (int)$pair['b'];
    $contacts[(int)$pair['b']][] = (int)$pair['a'];
}
$author = null;
foreach ($contacts as $id=>$people) { if (count($people) >= 2) { $author=$id; [$recipient,$other]=$people; break; } }
if ($author === null) exit("SKIP: needs an existing account with two accepted Study Buddies.\n");
$pdo->beginTransaction();
try {
    check_permission(message_context_allowed('direct', $recipient, $author), 'Expected an accepted buddy pair.');
    check_permission(message_context_allowed('direct', $other, $author), 'Expected another accepted buddy pair.');
    $id = send_advanced_message('direct', $recipient, $author, '__studybuddy_permission_regression__');
    check_permission($id > 0, 'A valid buddy message should send successfully.');
    check_permission(!edit_advanced_message('direct', $id, $other, $author, 'wrong conversation'), 'Cross-conversation edit must fail.');
    check_permission(!delete_advanced_message('direct', $id, $other, $author), 'Cross-conversation delete must fail.');
    check_permission(!edit_advanced_message('direct', $id, $author, $recipient, 'not the author'), 'Recipient must not edit another author.');
    check_permission(!delete_advanced_message('direct', $id, $author, $recipient), 'Recipient must not delete another author.');
    check_permission(edit_advanced_message('direct', $id, $recipient, $author, 'correct conversation'), 'Author should be able to edit in the right conversation.');
    check_permission(delete_advanced_message('direct', $id, $recipient, $author), 'Author should be able to delete in the right conversation.');
    echo "PASS: message send, ownership and conversation boundaries (7 checks)\n";
} finally {
    $pdo->rollBack();
}
