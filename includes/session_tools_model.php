<?php
require_once __DIR__ . '/session_model.php';
require_once __DIR__ . '/notification_model.php';

function session_member_can_collaborate(int $sessionId, int $userId): bool
{
    $session = fetch_session($sessionId);
    return $session && user_joined_session($sessionId, $userId) && !is_session_past($session);
}

function fetch_session_resources(int $sessionId): array
{
    $stmt = db()->prepare('SELECT r.*, u.first_name, u.last_name FROM session_resources r INNER JOIN users u ON u.id=r.added_by WHERE r.session_id=? ORDER BY r.created_at DESC');
    $stmt->execute([$sessionId]);
    return $stmt->fetchAll();
}

function add_session_resource(int $sessionId, int $userId, string $label, string $url): bool
{
    if (!session_member_can_collaborate($sessionId, $userId) || $label === '' || mb_strlen($label) > 160 || mb_strlen($url) > 1000) return false;
    if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) return false;
    $stmt = db()->prepare('INSERT INTO session_resources(session_id,added_by,label,resource_url) VALUES(?,?,?,?)');
    return $stmt->execute([$sessionId, $userId, $label, $url]);
}

function delete_session_resource(int $resourceId, int $sessionId, int $userId): bool
{
    $session = fetch_session($sessionId);
    if (!$session) return false;
    $stmt = db()->prepare('DELETE FROM session_resources WHERE id=? AND session_id=? AND (added_by=? OR ?=?)');
    $stmt->execute([$resourceId, $sessionId, $userId, $userId, (int) $session['host_id']]);
    return $stmt->rowCount() > 0;
}

function fetch_session_tasks(int $sessionId): array
{
    $stmt = db()->prepare('SELECT t.*, u.first_name, u.last_name, c.first_name completed_first_name FROM session_tasks t INNER JOIN users u ON u.id=t.created_by LEFT JOIN users c ON c.id=t.completed_by WHERE t.session_id=? ORDER BY t.is_done ASC,t.created_at ASC');
    $stmt->execute([$sessionId]);
    return $stmt->fetchAll();
}

function add_session_task(int $sessionId, int $userId, string $title): bool
{
    if (!session_member_can_collaborate($sessionId, $userId) || $title === '' || mb_strlen($title) > 220) return false;
    $stmt = db()->prepare('INSERT INTO session_tasks(session_id,created_by,title) VALUES(?,?,?)');
    return $stmt->execute([$sessionId, $userId, $title]);
}

function toggle_session_task(int $taskId, int $sessionId, int $userId): bool
{
    if (!session_member_can_collaborate($sessionId, $userId)) return false;
    $stmt = db()->prepare('UPDATE session_tasks SET is_done=1-is_done, completed_by=IF(is_done=1,?,NULL), completed_at=IF(is_done=1,NOW(),NULL) WHERE id=? AND session_id=?');
    $stmt->execute([$userId, $taskId, $sessionId]);
    return $stmt->rowCount() > 0;
}

function delete_session_task(int $taskId, int $sessionId, int $userId): bool
{
    $session = fetch_session($sessionId);
    if (!$session) return false;
    $stmt = db()->prepare('DELETE FROM session_tasks WHERE id=? AND session_id=? AND (created_by=? OR ?=?)');
    $stmt->execute([$taskId, $sessionId, $userId, $userId, (int) $session['host_id']]);
    return $stmt->rowCount() > 0;
}

function fetch_session_reminder(int $sessionId, int $userId): ?array
{
    $stmt = db()->prepare('SELECT * FROM session_reminders WHERE session_id=? AND user_id=?');
    $stmt->execute([$sessionId, $userId]);
    return $stmt->fetch() ?: null;
}

function set_session_reminder(int $sessionId, int $userId, int $minutes): bool
{
    if (!in_array($minutes, [30, 120, 1440], true) || !user_joined_session($sessionId, $userId)) return false;
    $stmt = db()->prepare('INSERT INTO session_reminders(user_id,session_id,remind_minutes,sent_at) VALUES(?,?,?,NULL) ON DUPLICATE KEY UPDATE remind_minutes=VALUES(remind_minutes),sent_at=NULL');
    return $stmt->execute([$userId, $sessionId, $minutes]);
}

function remove_session_reminder(int $sessionId, int $userId): bool
{
    $stmt = db()->prepare('DELETE FROM session_reminders WHERE session_id=? AND user_id=?');
    $stmt->execute([$sessionId, $userId]);
    return $stmt->rowCount() > 0;
}

function process_due_session_reminders(int $userId): void
{
    $stmt = db()->prepare('SELECT r.*,s.title,s.session_date,s.start_time FROM session_reminders r INNER JOIN study_sessions s ON s.id=r.session_id WHERE r.user_id=? AND r.sent_at IS NULL LIMIT 30');
    $stmt->execute([$userId]);
    $now = new DateTimeImmutable();
    foreach ($stmt->fetchAll() as $reminder) {
        $starts = new DateTimeImmutable($reminder['session_date'] . ' ' . $reminder['start_time']);
        $due = $starts->modify('-' . (int) $reminder['remind_minutes'] . ' minutes');
        if ($now >= $due && $now < $starts) {
            create_notification($userId, 'Study session coming up', '“' . $reminder['title'] . '” starts ' . format_session_date($reminder['session_date']) . ' at ' . format_time_value($reminder['start_time']) . '.', (int) $reminder['session_id']);
            db()->prepare('UPDATE session_reminders SET sent_at=NOW() WHERE user_id=? AND session_id=?')->execute([$userId, (int) $reminder['session_id']]);
        }
    }
}

function fetch_session_announcements(int $sessionId): array
{
    $stmt = db()->prepare('SELECT a.*,u.first_name,u.last_name FROM session_announcements a INNER JOIN users u ON u.id=a.author_id WHERE a.session_id=? ORDER BY a.created_at DESC LIMIT 10');
    $stmt->execute([$sessionId]);
    return $stmt->fetchAll();
}

function add_session_announcement(int $sessionId, int $userId, string $body): bool
{
    $session = fetch_session($sessionId);
    if (!$session || (int)$session['host_id'] !== $userId || is_session_past($session) || $body === '' || mb_strlen($body) > 1000) return false;
    db()->prepare('INSERT INTO session_announcements(session_id,author_id,body) VALUES(?,?,?)')->execute([$sessionId,$userId,$body]);
    notify_session_participants($sessionId,$userId,'New session announcement',$body,$userId);
    return true;
}

function delete_session_announcement(int $announcementId, int $sessionId, int $userId): bool
{
    $session = fetch_session($sessionId);
    if (!$session || (int)$session['host_id'] !== $userId) return false;
    $stmt=db()->prepare('DELETE FROM session_announcements WHERE id=? AND session_id=?');
    $stmt->execute([$announcementId,$sessionId]);
    return $stmt->rowCount()>0;
}

function create_session_poll(int $sessionId, int $userId, string $question, array $submittedOptions): bool
{
    if (!session_member_can_collaborate($sessionId,$userId) || $question==='' || mb_strlen($question)>300) return false;
    $options=[];
    foreach($submittedOptions as $option){$option=clean_text((string)$option,180);if($option!==''&&!in_array(mb_strtolower($option),array_map('mb_strtolower',$options),true))$options[]=$option;}
    if(count($options)<2 || count($options)>5) return false;
    $pdo=db();$pdo->beginTransaction();
    try{
        $pdo->prepare('INSERT INTO session_polls(session_id,created_by,question) VALUES(?,?,?)')->execute([$sessionId,$userId,$question]);
        $pollId=(int)$pdo->lastInsertId();$insert=$pdo->prepare('INSERT INTO session_poll_options(poll_id,label,position) VALUES(?,?,?)');
        foreach($options as $position=>$label)$insert->execute([$pollId,$label,$position]);
        $pdo->commit();return true;
    }catch(Throwable $error){$pdo->rollBack();throw $error;}
}

function fetch_session_polls(int $sessionId, int $userId): array
{
    $stmt=db()->prepare('SELECT p.*,CONCAT(u.first_name,\' \',u.last_name) creator_name FROM session_polls p INNER JOIN users u ON u.id=p.created_by WHERE p.session_id=? ORDER BY p.is_closed ASC,p.created_at DESC LIMIT 10');
    $stmt->execute([$sessionId]);$polls=$stmt->fetchAll();
    if(!$polls)return [];
    $ids=array_map(static fn(array $poll):int=>(int)$poll['id'],$polls);$marks=implode(',',array_fill(0,count($ids),'?'));
    $optionStmt=db()->prepare("SELECT o.*,COUNT(v.user_id) vote_count,MAX(v.user_id=?) user_voted FROM session_poll_options o LEFT JOIN session_poll_votes v ON v.option_id=o.id WHERE o.poll_id IN ($marks) GROUP BY o.id ORDER BY o.position,o.id");
    $optionStmt->execute(array_merge([$userId],$ids));$byPoll=[];
    foreach($optionStmt->fetchAll() as $option)$byPoll[(int)$option['poll_id']][]=$option;
    foreach($polls as &$poll){$poll['options']=$byPoll[(int)$poll['id']]??[];$poll['total_votes']=array_sum(array_map(static fn(array $option):int=>(int)$option['vote_count'],$poll['options']));}
    unset($poll);return $polls;
}

function vote_session_poll(int $pollId, int $optionId, int $sessionId, int $userId): bool
{
    if(!user_joined_session($sessionId,$userId))return false;
    $stmt=db()->prepare('SELECT 1 FROM session_polls p INNER JOIN session_poll_options o ON o.poll_id=p.id WHERE p.id=? AND o.id=? AND p.session_id=? AND p.is_closed=0');
    $stmt->execute([$pollId,$optionId,$sessionId]);if(!$stmt->fetchColumn())return false;
    db()->prepare('INSERT INTO session_poll_votes(poll_id,option_id,user_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE option_id=VALUES(option_id),created_at=CURRENT_TIMESTAMP')->execute([$pollId,$optionId,$userId]);
    return true;
}

function close_session_poll(int $pollId, int $sessionId, int $userId): bool
{
    $session=fetch_session($sessionId);if(!$session)return false;
    $stmt=db()->prepare('UPDATE session_polls SET is_closed=1 WHERE id=? AND session_id=? AND (created_by=? OR ?=?)');
    $stmt->execute([$pollId,$sessionId,$userId,$userId,(int)$session['host_id']]);
    return $stmt->rowCount()>0;
}
