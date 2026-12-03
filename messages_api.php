<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/message_model.php';

$user=require_login();
header('Content-Type: application/json; charset=utf-8');
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['error'=>'Method not allowed']);exit;}
verify_csrf();
foreach (['mode','target','action','body','reply_to_id','message_id','emoji','typing','q','before_id','request_id','mark_read'] as $field) {
    if (isset($_POST[$field]) && !is_string($_POST[$field])) { http_response_code(422); echo json_encode(['error'=>'Invalid message input.']); exit; }
}
$mode=$_POST['mode']??'';$target=(int)($_POST['target']??0);$action=$_POST['action']??'';$userId=(int)$user['id'];
if ($action === 'inbox') {
    session_write_close();
    try {
        $contacts = array_map(static fn(array $contact): array => [
            'id'=>(int)$contact['id'], 'first_name'=>$contact['first_name'], 'last_name'=>$contact['last_name'],
            'course_strand'=>$contact['course_strand'], 'avatar_path'=>$contact['avatar_path'],
            'unread_count'=>(int)$contact['unread_count'], 'online'=>user_is_online($contact),
            'last_time'=>date('g:i A',strtotime($contact['last_message_at']))
        ], fetch_message_contacts($userId));
        echo json_encode(['contacts'=>$contacts,'groups'=>fetch_message_groups($userId)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    catch (Throwable $error) { error_log($error); http_response_code(500); echo json_encode(['error'=>'Inbox temporarily unavailable.']); }
    exit;
}
if(!in_array($mode,['direct','group'],true)||!message_context_allowed($mode,$target,$userId)){http_response_code(403);echo json_encode(['error'=>'Conversation unavailable.']);exit;}
session_write_close();

try{
    if($action==='send'){
        if ($mode === 'direct' && !can_send_message_to($userId,$target)) { http_response_code(403); echo json_encode(['error'=>'This person is not accepting messages.']); exit; }
        $messageId=send_advanced_message($mode,$target,$userId,$_POST['body']??'',(int)($_POST['reply_to_id']??0),$_FILES['attachment']??null,$_POST['request_id']??null);
        if(!$messageId){http_response_code(422);echo json_encode(['error'=>'Write a message or attach a supported file.']);exit;}
        update_message_typing($mode,$target,$userId,false);echo json_encode(['ok'=>true,'message_id'=>$messageId]);exit;
    }
    if($action==='edit'){$ok=edit_advanced_message($mode,(int)($_POST['message_id']??0),$target,$userId,$_POST['body']??'');echo json_encode(['ok'=>$ok,'error'=>$ok?null:'Only your active messages can be edited.']);exit;}
    if($action==='delete'){$ok=delete_advanced_message($mode,(int)($_POST['message_id']??0),$target,$userId);echo json_encode(['ok'=>$ok,'error'=>$ok?null:'Only your active messages can be deleted.']);exit;}
    if($action==='react'){$ok=toggle_message_reaction($mode,(int)($_POST['message_id']??0),$target,$userId,$_POST['emoji']??'');echo json_encode(['ok'=>$ok]);exit;}
    if($action==='pin'){$ok=toggle_message_pin($mode,(int)($_POST['message_id']??0),$target,$userId);echo json_encode(['ok'=>$ok]);exit;}
    if($action==='typing'){update_message_typing($mode,$target,$userId,($_POST['typing']??'0')==='1');echo json_encode(['ok'=>true]);exit;}
    if($action!=='poll'){http_response_code(400);echo json_encode(['error'=>'Invalid action.']);exit;}

    $beforeId=max(0,(int)($_POST['before_id']??0));
    $markRead=($_POST['mark_read']??'0')==='1' && $beforeId===0 && trim($_POST['q']??'')==='';
    if($mode==='direct' && $markRead)mark_direct_messages_read($userId,$target);
    $messages=fetch_advanced_messages($mode,$target,$userId,$_POST['q']??'',$beforeId);
    if($mode==='group' && $markRead){
        $last=$messages?end($messages):null;
        if($last)db()->prepare('INSERT INTO session_message_reads(session_id,user_id,last_read_message_id,read_at) VALUES(?,?,?,NOW()) ON DUPLICATE KEY UPDATE last_read_message_id=GREATEST(COALESCE(last_read_message_id,0),VALUES(last_read_message_id)),read_at=NOW()')->execute([$target,$userId,(int)$last['id']]);
    }
    $typing=fetch_message_typing($mode,$target,$userId);$presence=null;
    if($mode==='direct'){$other=fetch_user_summary($target);$presence=['label'=>user_presence_label($other?:[]),'online'=>user_is_online($other?:[])];}
    echo json_encode(['messages'=>$messages,'has_more'=>count($messages)===100,'typing'=>$typing,'presence'=>$presence,'searching'=>trim($_POST['q']??'')!==''],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}catch(PDOException $error){error_log($error);http_response_code(500);echo json_encode(['error'=>'Messaging temporarily failed. Please try again.']);}catch(RuntimeException $error){http_response_code($error->getCode()===429?429:422);echo json_encode(['error'=>$error->getMessage()]);}catch(Throwable $error){error_log($error);http_response_code(500);echo json_encode(['error'=>'Messaging temporarily failed. Please try again.']);}
