<?php
require_once __DIR__ . '/collaboration_model.php';
require_once __DIR__ . '/file_storage.php';

function message_context_allowed(string $mode,int $target,int $userId): bool
{
    if($mode==='direct')return $target!==$userId && fetch_user_summary($target)!==null && !users_blocked($userId,$target) && are_study_buddies($userId,$target);
    return $mode==='group' && can_access_session_chat($target,$userId);
}

function can_send_message_to(int $senderId, int $recipientId): bool
{
    $recipient = fetch_user_summary($recipientId);
    return $recipient && are_study_buddies($senderId, $recipientId) && !users_blocked($senderId, $recipientId) && can_receive_direct_messages($recipient);
}

function message_scope_key(string $mode,int $target,int $userId): string
{
    return $mode==='direct'?'d:'.min($target,$userId).':'.max($target,$userId):'g:'.$target;
}

function message_table(string $mode): string
{
    return $mode==='direct'?'direct_messages':'session_messages';
}

function message_belongs_to_context(string $mode,int $messageId,int $target,int $userId): bool
{
    if($mode==='direct'){
        $stmt=db()->prepare('SELECT 1 FROM direct_messages WHERE id=? AND ((sender_id=? AND recipient_id=?) OR (sender_id=? AND recipient_id=?))');
        $stmt->execute([$messageId,$userId,$target,$target,$userId]);
    }else{
        $stmt=db()->prepare('SELECT 1 FROM session_messages WHERE id=? AND session_id=?');$stmt->execute([$messageId,$target]);
    }
    return (bool)$stmt->fetchColumn();
}

function store_message_attachment(?array $file, int $ownerId): ?array
{
    if(!$file || ($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return null;
    if(($file['error']??UPLOAD_ERR_OK)!==UPLOAD_ERR_OK)throw new RuntimeException('The attachment could not be uploaded.');
    if((int)($file['size']??0)<=0 || (int)$file['size']>4*1024*1024)throw new RuntimeException('Attachments must be 4 MB or smaller.');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $allowed=['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp','application/pdf'=>'pdf','text/plain'=>'txt','application/msword'=>'doc','application/vnd.openxmlformats-officedocument.wordprocessingml.document'=>'docx','application/vnd.ms-powerpoint'=>'ppt','application/vnd.openxmlformats-officedocument.presentationml.presentation'=>'pptx','application/vnd.ms-excel'=>'xls','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'=>'xlsx'];
    if(!isset($allowed[$mime]))throw new RuntimeException('That file type is not supported.');
    return store_uploaded_file($file,$ownerId,'message',$allowed,4*1024*1024);
}

function send_advanced_message(string $mode,int $target,int $senderId,string $body,int $replyToId=0,?array $file=null,?string $requestId=null): int
{
    if(!message_context_allowed($mode,$target,$senderId) || ($mode==='direct' && !can_send_message_to($senderId,$target)))return 0;
    if ($requestId !== null && !preg_match('/^[a-f0-9]{32}$/D', $requestId)) throw new RuntimeException('Invalid send identifier.');
    $table = message_table($mode);
    if ($requestId !== null) {
        $existing = db()->prepare("SELECT id FROM $table WHERE sender_id=? AND client_request_id=?");
        $existing->execute([$senderId,$requestId]);
        if ($id = $existing->fetchColumn()) {
            if (!message_belongs_to_context($mode,(int)$id,$target,$senderId)) throw new RuntimeException('Send identifier belongs to another conversation.');
            return (int)$id;
        }
    }
    if (mb_strlen($body) > 2000) throw new RuntimeException('Messages must be 2,000 characters or fewer.');
    $rate = db()->prepare('SELECT (SELECT COUNT(*) FROM direct_messages WHERE sender_id=? AND created_at >= NOW() - INTERVAL 1 MINUTE) + (SELECT COUNT(*) FROM session_messages WHERE sender_id=? AND created_at >= NOW() - INTERVAL 1 MINUTE)');
    $rate->execute([$senderId,$senderId]);
    if ((int)$rate->fetchColumn() >= 30) throw new RuntimeException('You are sending too quickly. Please wait a minute.', 429);
    $body=clean_text($body,2000);$attachment=store_message_attachment($file,$senderId);
    if($body===''&&!$attachment)return 0;
    if($replyToId&&!message_belongs_to_context($mode,$replyToId,$target,$senderId))$replyToId=0;
    try {
    if($mode==='direct'){
        $stmt=db()->prepare('INSERT INTO direct_messages(sender_id,recipient_id,body,reply_to_id,attachment_path,attachment_name,attachment_mime,attachment_size,client_request_id) VALUES(?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$senderId,$target,$body,$replyToId?:null,$attachment['path']??null,$attachment['name']??null,$attachment['mime']??null,$attachment['size']??null,$requestId]);
    }else{
        $stmt=db()->prepare('INSERT INTO session_messages(session_id,sender_id,body,reply_to_id,attachment_path,attachment_name,attachment_mime,attachment_size,client_request_id) VALUES(?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$target,$senderId,$body,$replyToId?:null,$attachment['path']??null,$attachment['name']??null,$attachment['mime']??null,$attachment['size']??null,$requestId]);
    }
    $messageId=(int)db()->lastInsertId();
    } catch (Throwable $error) {
        if (isset($messageId)) db()->prepare("DELETE FROM $table WHERE id=? AND sender_id=?")->execute([$messageId,$senderId]);
        if ($attachment) delete_stored_file($attachment['path']);
        if ($error instanceof PDOException && ($error->errorInfo[1] ?? 0) == 1062 && $requestId !== null) {
            $existing->execute([$senderId,$requestId]);
            $id = (int)$existing->fetchColumn();
            if (message_belongs_to_context($mode,$id,$target,$senderId)) return $id;
        }
        throw $error;
    }
    if ($mode === 'group') {
        try { notify_group_mentions($target,$senderId,$body); }
        catch (Throwable $error) { error_log('Message mention notification failed: '.$error->getMessage()); }
    }
    return $messageId;
}

function notify_group_mentions(int $sessionId,int $senderId,string $body): void
{
    if($body===''||!preg_match_all('/@([a-z][a-z0-9._-]{0,40})/iu',$body,$matches))return;
    $handles=array_map('mb_strtolower',$matches[1]);$sender=fetch_user_summary($senderId);$session=fetch_session($sessionId);
    foreach(fetch_participants($sessionId) as $participant){
        if((int)$participant['id']===$senderId)continue;
        $first=mb_strtolower($participant['first_name']);$full=mb_strtolower($participant['first_name'].'_'.$participant['last_name']);
        if((bool)($participant['notify_mentions']??true) && (in_array($first,$handles,true)||in_array($full,$handles,true)))create_notification((int)$participant['id'],full_name($sender?:[]).' mentioned you','You were mentioned in “'.($session['title']??'a study group').'”.',$sessionId,$senderId);
    }
}

function fetch_advanced_messages(string $mode,int $target,int $userId,string $search='',int $beforeId=0): array
{
    if(!message_context_allowed($mode,$target,$userId))return [];
    $search=clean_text($search,100);$params=[];
    if($mode==='direct'){
        $sql="SELECT m.*,u.first_name,u.last_name,u.avatar_path,r.body reply_body,r.deleted_at reply_deleted_at,CONCAT(ru.first_name,' ',ru.last_name) reply_sender,EXISTS(SELECT 1 FROM message_pins p WHERE p.context_type='direct' AND p.message_id=m.id AND p.user_id=?) is_pinned FROM direct_messages m INNER JOIN users u ON u.id=m.sender_id LEFT JOIN direct_messages r ON r.id=m.reply_to_id LEFT JOIN users ru ON ru.id=r.sender_id WHERE ((m.sender_id=? AND m.recipient_id=?) OR (m.sender_id=? AND m.recipient_id=?))";
        $params=[$userId,$userId,$target,$target,$userId];
    }else{
        $sql="SELECT m.*,u.first_name,u.last_name,u.avatar_path,r.body reply_body,r.deleted_at reply_deleted_at,CONCAT(ru.first_name,' ',ru.last_name) reply_sender,EXISTS(SELECT 1 FROM message_pins p WHERE p.context_type='group' AND p.message_id=m.id AND p.user_id=?) is_pinned FROM session_messages m INNER JOIN users u ON u.id=m.sender_id LEFT JOIN session_messages r ON r.id=m.reply_to_id LEFT JOIN users ru ON ru.id=r.sender_id WHERE m.session_id=?";
        $params=[$userId,$target];
    }
    if($search!==''){$sql.=' AND m.deleted_at IS NULL AND (m.body LIKE ? OR m.attachment_name LIKE ?)';$term='%'.$search.'%';$params[]=$term;$params[]=$term;}
    if ($beforeId > 0) { $sql .= ' AND m.id < ?'; $params[] = $beforeId; }
    $sql.=' ORDER BY m.id DESC LIMIT 100';$stmt=db()->prepare($sql);$stmt->execute($params);$messages=array_reverse($stmt->fetchAll());
    if(!$messages)return [];
    $ids=array_map(static fn(array $message):int=>(int)$message['id'],$messages);$marks=implode(',',array_fill(0,count($ids),'?'));
    $reactionStmt=db()->prepare("SELECT message_id,emoji,COUNT(*) reaction_count,MAX(user_id=?) user_reacted FROM message_reactions WHERE context_type=? AND message_id IN ($marks) GROUP BY message_id,emoji ORDER BY MIN(created_at)");
    $reactionStmt->execute(array_merge([$userId,$mode],$ids));$reactions=[];
    foreach($reactionStmt->fetchAll() as $reaction)$reactions[(int)$reaction['message_id']][]=$reaction;
    $readCounts = [];
    if ($mode === 'group') {
        $read = db()->prepare("SELECT m.id,COUNT(sr.user_id) read_count FROM session_messages m LEFT JOIN session_message_reads sr ON sr.session_id=m.session_id AND sr.user_id<>m.sender_id AND sr.last_read_message_id>=m.id WHERE m.id IN ($marks) GROUP BY m.id");
        $read->execute($ids);
        $readCounts = $read->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    foreach($messages as &$message){
        $message['reactions']=$reactions[(int)$message['id']]??[];$message['time_label']=(new DateTimeImmutable($message['created_at']))->format('M j, g:i A');
        if($mode==='group') $message['read_count']=(int)($readCounts[$message['id']] ?? 0);
    }unset($message);
    return $messages;
}

function edit_advanced_message(string $mode,int $messageId,int $target,int $userId,string $body): bool
{
    if (mb_strlen($body) > 2000) throw new RuntimeException('Messages must be 2,000 characters or fewer.');
    $body=clean_text($body,2000);if($body===''||!message_context_allowed($mode,$target,$userId)||!message_belongs_to_context($mode,$messageId,$target,$userId))return false;$table=message_table($mode);
    $stmt=db()->prepare("UPDATE $table SET body=?,edited_at=NOW() WHERE id=? AND sender_id=? AND deleted_at IS NULL");$stmt->execute([$body,$messageId,$userId]);
    if ($stmt->rowCount()>0) return true;
    $stmt=db()->prepare("SELECT 1 FROM $table WHERE id=? AND sender_id=? AND deleted_at IS NULL");
    $stmt->execute([$messageId,$userId]);
    return (bool)$stmt->fetchColumn();
}

function delete_advanced_message(string $mode,int $messageId,int $target,int $userId): bool
{
    if(!message_context_allowed($mode,$target,$userId)||!message_belongs_to_context($mode,$messageId,$target,$userId))return false;$table=message_table($mode);
    $stmt=db()->prepare("SELECT attachment_path FROM $table WHERE id=? AND sender_id=? AND deleted_at IS NULL");$stmt->execute([$messageId,$userId]);$message=$stmt->fetch();if(!$message)return false;
    $update=db()->prepare("UPDATE $table SET body='',deleted_at=NOW(),attachment_path=NULL,attachment_name=NULL,attachment_mime=NULL,attachment_size=NULL WHERE id=? AND sender_id=?");$update->execute([$messageId,$userId]);
    if($message['attachment_path'])delete_stored_file($message['attachment_path']);
    return true;
}

function toggle_message_reaction(string $mode,int $messageId,int $target,int $userId,string $emoji): bool
{
    $allowed=['👍','❤️','😂','😮','👏','✅'];if(!in_array($emoji,$allowed,true)||!message_context_allowed($mode,$target,$userId)||!message_belongs_to_context($mode,$messageId,$target,$userId))return false;
    $stmt=db()->prepare('DELETE FROM message_reactions WHERE context_type=? AND message_id=? AND user_id=? AND emoji=?');$stmt->execute([$mode,$messageId,$userId,$emoji]);
    if(!$stmt->rowCount())db()->prepare('INSERT INTO message_reactions(context_type,message_id,user_id,emoji) VALUES(?,?,?,?)')->execute([$mode,$messageId,$userId,$emoji]);
    return true;
}

function toggle_message_pin(string $mode,int $messageId,int $target,int $userId): bool
{
    if(!message_context_allowed($mode,$target,$userId)||!message_belongs_to_context($mode,$messageId,$target,$userId))return false;
    $stmt=db()->prepare('DELETE FROM message_pins WHERE context_type=? AND message_id=? AND user_id=?');$stmt->execute([$mode,$messageId,$userId]);
    if(!$stmt->rowCount())db()->prepare('INSERT INTO message_pins(context_type,message_id,user_id) VALUES(?,?,?)')->execute([$mode,$messageId,$userId]);
    return true;
}

function update_message_typing(string $mode,int $target,int $userId,bool $typing): void
{
    if(!message_context_allowed($mode,$target,$userId))return;$scope=message_scope_key($mode,$target,$userId);
    if(!$typing){db()->prepare('DELETE FROM message_typing WHERE scope_key=? AND user_id=?')->execute([$scope,$userId]);return;}
    db()->prepare('INSERT INTO message_typing(scope_key,user_id,updated_at) VALUES(?,?,NOW()) ON DUPLICATE KEY UPDATE updated_at=NOW()')->execute([$scope,$userId]);
}

function fetch_message_typing(string $mode,int $target,int $userId): array
{
    $scope=message_scope_key($mode,$target,$userId);$stmt=db()->prepare('SELECT u.first_name,u.last_name FROM message_typing t INNER JOIN users u ON u.id=t.user_id WHERE t.scope_key=? AND t.user_id<>? AND t.updated_at>=DATE_SUB(NOW(),INTERVAL 7 SECOND)');$stmt->execute([$scope,$userId]);
    return array_map('full_name',$stmt->fetchAll());
}
