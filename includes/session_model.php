<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/notification_model.php';

function session_select_sql(): string
{
    return "
        SELECT
            s.*,
            u.first_name AS host_first_name,
            u.last_name AS host_last_name,
            u.school AS host_school,
            u.course_strand AS host_course,
            u.email AS host_email,
            u.avatar_path AS host_avatar_path,
            (
                SELECT COUNT(*)
                FROM session_participants sp
                WHERE sp.session_id = s.id
            ) AS participant_count
            ,(
                SELECT COUNT(*) FROM session_join_requests jr
                WHERE jr.session_id=s.id AND jr.status='pending'
            ) AS pending_request_count
        FROM study_sessions s
        INNER JOIN users u ON u.id = s.host_id
    ";
}

function session_order_sql(string $sort): string
{
    if ($sort === 'newest') {
        return 's.created_at DESC, s.session_date ASC, s.start_time ASC';
    }

    if ($sort === 'popular') {
        return 'participant_count DESC, s.session_date ASC, s.start_time ASC';
    }

    if ($sort === 'cost') {
        return 's.estimated_expenses ASC, s.session_date ASC, s.start_time ASC';
    }

    return 's.session_date ASC, s.start_time ASC';
}

function fetch_sessions(string $filter = 'all', string $query = '', ?array $user = null, string $sort = 'soonest', int $limit = 60, int $offset = 0): array
{
    $where = [];
    $params = [];

    if ($query !== '') {
        $where[] = "(s.title LIKE ? OR s.subject LIKE ? OR s.description LIKE ? OR s.location LIKE ? OR s.course_strand LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
        $term = '%' . $query . '%';
        array_push($params, $term, $term, $term, $term, $term, $term, $term);
    }

    if ($filter === 'open') {
        $where[] = "(SELECT COUNT(*) FROM session_participants sp WHERE sp.session_id = s.id) < s.capacity";
        $where[] = "TIMESTAMP(s.session_date, s.end_time) >= NOW()";
    } elseif ($filter === 'free') {
        $where[] = "s.estimated_expenses = 0";
    } elseif ($filter === 'week') {
        $where[] = "s.session_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
    } elseif ($filter === 'near' && $user) {
        $where[] = "u.school = ?";
        $params[] = $user['school'];
    }

    $sql = session_select_sql();
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY ' . session_order_sql($sort);
    $limit=max(1,min(100,$limit)); $offset=max(0,$offset);
    $sql .= " LIMIT {$limit} OFFSET {$offset}";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function fetch_user_summary(int $userId): ?array
{
    $stmt = db()->prepare('SELECT id, first_name, last_name, email, school, course_strand, year_level, location, avatar_path, bio, created_at, last_seen_at, is_discoverable, show_online_status, profile_visibility, message_privacy, group_invite_privacy, show_school, show_course, show_location, show_availability, notify_buddy_requests, notify_session_invites, notify_mentions FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function fetch_session(int $id): ?array
{
    $stmt = db()->prepare(session_select_sql() . ' WHERE s.id = ? LIMIT 1');
    $stmt->execute([$id]);
    $session = $stmt->fetch();
    return $session ?: null;
}

function fetch_hosted_sessions(int $userId): array
{
    $stmt = db()->prepare(session_select_sql() . ' WHERE s.host_id = ? ORDER BY s.session_date ASC, s.start_time ASC');
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function fetch_joined_sessions(int $userId): array
{
    $stmt = db()->prepare(
        session_select_sql() . '
        INNER JOIN session_participants me ON me.session_id = s.id AND me.user_id = ?
        WHERE s.host_id <> ?
        ORDER BY s.session_date ASC, s.start_time ASC'
    );
    $stmt->execute([$userId, $userId]);
    return $stmt->fetchAll();
}

function fetch_participants(int $sessionId): array
{
    $stmt = db()->prepare("
        SELECT u.*, sp.joined_at
        FROM session_participants sp
        INNER JOIN users u ON u.id = sp.user_id
        WHERE sp.session_id = ?
        ORDER BY sp.joined_at ASC
    ");
    $stmt->execute([$sessionId]);
    return $stmt->fetchAll();
}

function fetch_available_users_for_session(int $sessionId, int $inviterId = 0): array
{
    $stmt = db()->prepare("
        SELECT u.*
        FROM users u
        WHERE NOT EXISTS (
            SELECT 1
            FROM session_participants sp
            WHERE sp.session_id = ? AND sp.user_id = u.id
        )
        AND NOT EXISTS (
            SELECT 1 FROM session_invitations si
            WHERE si.session_id = ? AND si.invitee_id = u.id AND si.status = 'pending'
        )
        AND NOT EXISTS (
            SELECT 1 FROM session_member_restrictions smr
            WHERE smr.session_id = ? AND smr.user_id = u.id
        )
        AND u.is_discoverable = 1
        ORDER BY u.first_name ASC, u.last_name ASC
    ");
    $stmt->execute([$sessionId, $sessionId, $sessionId]);
    $users = $stmt->fetchAll();
    if ($inviterId <= 0) return $users;
    return array_values(array_filter($users, static function (array $candidate) use ($inviterId): bool {
        $privacy = $candidate['group_invite_privacy'] ?? 'everyone';
        return $privacy === 'everyone' || ($privacy === 'buddies' && are_study_buddies($inviterId, (int) $candidate['id']));
    }));
}

function user_joined_session(int $sessionId, int $userId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM session_participants WHERE session_id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$sessionId, $userId]);
    return (bool) $stmt->fetchColumn();
}

function user_restricted_from_session(int $sessionId, int $userId): bool
{
    $stmt=db()->prepare('SELECT 1 FROM session_member_restrictions WHERE session_id=? AND user_id=?');
    $stmt->execute([$sessionId,$userId]);
    return (bool)$stmt->fetchColumn();
}

function join_study_session(int $sessionId, int $userId): bool
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $lock = $pdo->prepare('SELECT id FROM study_sessions WHERE id = ? FOR UPDATE');
        $lock->execute([$sessionId]);
        $session = fetch_session($sessionId);
        if (!$session || is_session_past($session) || is_session_full($session) || user_restricted_from_session($sessionId,$userId) || ($session['join_mode']??'open')==='approval' && (int)$session['host_id']!==$userId) {
            $pdo->rollBack();
            return false;
        }

        $stmt = $pdo->prepare('INSERT IGNORE INTO session_participants (session_id, user_id) VALUES (?, ?)');
        $stmt->execute([$sessionId, $userId]);
        $joined = $stmt->rowCount() > 0;
        if ($joined) {
            $pdo->prepare('DELETE FROM session_waitlist WHERE session_id=? AND user_id=?')->execute([$sessionId,$userId]);
            $pdo->prepare("UPDATE session_join_requests SET status='approved',reviewed_at=NOW() WHERE session_id=? AND user_id=? AND status='pending'")->execute([$sessionId,$userId]);
        }

        if ($joined && (int) $session['host_id'] !== $userId) {
            $participant = fetch_user_summary($userId);
            $participantName = $participant ? full_name($participant) : 'A classmate';
            create_notification(
                (int) $session['host_id'],
                $participantName . ' joined your session',
                $participantName . ' joined "' . $session['title'] . '".',
                $sessionId,
                $userId
            );
        }

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function leave_study_session(int $sessionId, int $userId): bool
{
    $session = fetch_session($sessionId);

    if (!$session || (int) $session['host_id'] === $userId) {
        return false;
    }

    $stmt = db()->prepare('DELETE FROM session_participants WHERE session_id = ? AND user_id = ?');
    $stmt->execute([$sessionId, $userId]);
    $left = $stmt->rowCount() > 0;

    if ($left) {
        $participant = fetch_user_summary($userId);
        $participantName = $participant ? full_name($participant) : 'A classmate';
        create_notification(
            (int) $session['host_id'],
            $participantName . ' left your session',
            $participantName . ' left "' . $session['title'] . '".',
            $sessionId,
            $userId
        );
        promote_waitlisted_user($sessionId);
    }

    return $left;
}

function remove_session_participant(int $sessionId, int $targetUserId, int $hostId, string $reason=''): bool
{
    $session=fetch_session($sessionId);
    if(!$session || (int)$session['host_id']!==$hostId || is_session_past($session) || $targetUserId===$hostId || !user_joined_session($sessionId,$targetUserId))return false;
    $reason=clean_text($reason,300);$pdo=db();$pdo->beginTransaction();
    try{
        $pdo->prepare('DELETE FROM session_participants WHERE session_id=? AND user_id=?')->execute([$sessionId,$targetUserId]);
        $pdo->prepare('DELETE FROM session_waitlist WHERE session_id=? AND user_id=?')->execute([$sessionId,$targetUserId]);
        $pdo->prepare("UPDATE session_invitations SET status='canceled',responded_at=NOW() WHERE session_id=? AND invitee_id=? AND status='pending'")->execute([$sessionId,$targetUserId]);
        $pdo->prepare("UPDATE session_join_requests SET status='canceled',reviewed_by=?,reviewed_at=NOW() WHERE session_id=? AND user_id=? AND status='pending'")->execute([$hostId,$sessionId,$targetUserId]);
        $pdo->prepare('DELETE FROM session_reminders WHERE session_id=? AND user_id=?')->execute([$sessionId,$targetUserId]);
        $pdo->prepare('DELETE FROM session_attendance WHERE session_id=? AND user_id=?')->execute([$sessionId,$targetUserId]);
        $pdo->prepare('INSERT INTO session_member_restrictions(session_id,user_id,removed_by,reason) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE removed_by=VALUES(removed_by),reason=VALUES(reason),created_at=CURRENT_TIMESTAMP')->execute([$sessionId,$targetUserId,$hostId,$reason?:null]);
        create_notification($targetUserId,'Removed from a study session','The host removed you from “'.$session['title'].'”.'.($reason!==''?' Reason: '.$reason:''),$sessionId,$hostId);
        $pdo->commit();promote_waitlisted_user($sessionId);return true;
    }catch(Throwable $error){$pdo->rollBack();throw $error;}
}

function fetch_removed_session_members(int $sessionId, int $hostId): array
{
    $session=fetch_session($sessionId);if(!$session || (int)$session['host_id']!==$hostId)return [];
    $stmt=db()->prepare('SELECT r.*,u.first_name,u.last_name,u.course_strand,u.avatar_path FROM session_member_restrictions r INNER JOIN users u ON u.id=r.user_id WHERE r.session_id=? ORDER BY r.created_at DESC');
    $stmt->execute([$sessionId]);return $stmt->fetchAll();
}

function restore_session_access(int $sessionId, int $targetUserId, int $hostId): bool
{
    $session=fetch_session($sessionId);if(!$session || (int)$session['host_id']!==$hostId)return false;
    $stmt=db()->prepare('DELETE FROM session_member_restrictions WHERE session_id=? AND user_id=?');$stmt->execute([$sessionId,$targetUserId]);
    if(!$stmt->rowCount())return false;
    create_notification($targetUserId,'Session access restored','You can join “'.$session['title'].'” again.',$sessionId,$hostId);return true;
}

function fetch_user_join_request(int $sessionId, int $userId): ?array
{
    $stmt=db()->prepare('SELECT * FROM session_join_requests WHERE session_id=? AND user_id=?');$stmt->execute([$sessionId,$userId]);
    return $stmt->fetch()?:null;
}

function request_to_join_session(int $sessionId, int $userId, string $message=''): bool
{
    $session=fetch_session($sessionId);$person=fetch_user_summary($userId);
    if(!$session||!$person||($session['join_mode']??'open')!=='approval'||is_session_past($session)||user_joined_session($sessionId,$userId)||user_restricted_from_session($sessionId,$userId))return false;
    $message=clean_text($message,500);
    db()->prepare("INSERT INTO session_join_requests(session_id,user_id,message,status) VALUES(?,?,?,'pending') ON DUPLICATE KEY UPDATE message=VALUES(message),status='pending',reviewed_by=NULL,created_at=CURRENT_TIMESTAMP,reviewed_at=NULL")->execute([$sessionId,$userId,$message?:null]);
    create_notification((int)$session['host_id'],full_name($person).' requested to join',full_name($person).' wants to join “'.$session['title'].'”.',$sessionId,$userId);
    return true;
}

function cancel_join_request(int $sessionId, int $userId): bool
{
    $stmt=db()->prepare("UPDATE session_join_requests SET status='canceled',reviewed_at=NOW() WHERE session_id=? AND user_id=? AND status='pending'");$stmt->execute([$sessionId,$userId]);
    return $stmt->rowCount()>0;
}

function fetch_pending_join_requests(int $sessionId, int $hostId): array
{
    $session=fetch_session($sessionId);if(!$session||(int)$session['host_id']!==$hostId)return [];
    $stmt=db()->prepare("SELECT r.*,u.first_name,u.last_name,u.course_strand,u.year_level,u.avatar_path FROM session_join_requests r INNER JOIN users u ON u.id=r.user_id WHERE r.session_id=? AND r.status='pending' ORDER BY r.created_at ASC");
    $stmt->execute([$sessionId]);return $stmt->fetchAll();
}

function respond_to_join_request(int $requestId, int $sessionId, int $hostId, string $decision): bool
{
    if(!in_array($decision,['approved','declined'],true))return false;
    $pdo=db();$pdo->beginTransaction();
    try{
        $stmt=$pdo->prepare("SELECT r.*,s.host_id,s.title,s.capacity,(SELECT COUNT(*) FROM session_participants WHERE session_id=s.id) participant_count FROM session_join_requests r INNER JOIN study_sessions s ON s.id=r.session_id WHERE r.id=? AND r.session_id=? AND r.status='pending' FOR UPDATE");
        $stmt->execute([$requestId,$sessionId]);$request=$stmt->fetch();
        if(!$request||(int)$request['host_id']!==$hostId||($decision==='approved'&&((int)$request['participant_count']>=(int)$request['capacity']||user_restricted_from_session($sessionId,(int)$request['user_id'])))){$pdo->rollBack();return false;}
        $pdo->prepare('UPDATE session_join_requests SET status=?,reviewed_by=?,reviewed_at=NOW() WHERE id=?')->execute([$decision,$hostId,$requestId]);
        if($decision==='approved'){
            $pdo->prepare('INSERT IGNORE INTO session_participants(session_id,user_id) VALUES(?,?)')->execute([$sessionId,(int)$request['user_id']]);
            $pdo->prepare('DELETE FROM session_waitlist WHERE session_id=? AND user_id=?')->execute([$sessionId,(int)$request['user_id']]);
        }
        create_notification((int)$request['user_id'],'Join request '.$decision,'Your request to join “'.$request['title'].'” was '.$decision.'.',$sessionId,$hostId);
        $pdo->commit();return true;
    }catch(Throwable $error){$pdo->rollBack();throw $error;}
}

function cancel_pending_requests_when_opened(int $sessionId, int $hostId): void
{
    $session=fetch_session($sessionId);if(!$session||(int)$session['host_id']!==$hostId)return;
    $stmt=db()->prepare("SELECT user_id FROM session_join_requests WHERE session_id=? AND status='pending'");$stmt->execute([$sessionId]);$userIds=$stmt->fetchAll(PDO::FETCH_COLUMN);
    db()->prepare("UPDATE session_join_requests SET status='canceled',reviewed_by=?,reviewed_at=NOW() WHERE session_id=? AND status='pending'")->execute([$hostId,$sessionId]);
    foreach($userIds as $userId)create_notification((int)$userId,'Session is now open','“'.$session['title'].'” now allows anyone to join while spots are available.',$sessionId,$hostId);
}

function user_waitlisted(int $sessionId, int $userId): bool
{
    $stmt=db()->prepare('SELECT 1 FROM session_waitlist WHERE session_id=? AND user_id=?');
    $stmt->execute([$sessionId,$userId]);
    return (bool)$stmt->fetchColumn();
}

function join_session_waitlist(int $sessionId, int $userId): bool
{
    $session=fetch_session($sessionId);
    if(!$session||is_session_past($session)||!is_session_full($session)||user_joined_session($sessionId,$userId)||user_restricted_from_session($sessionId,$userId)) return false;
    $stmt=db()->prepare('INSERT IGNORE INTO session_waitlist(session_id,user_id) VALUES(?,?)');
    $stmt->execute([$sessionId,$userId]);
    if($stmt->rowCount()>0){
        $person=fetch_user_summary($userId);
        create_notification((int)$session['host_id'],'Waitlist update',full_name($person?:[]).' joined the waitlist for "'.$session['title'].'".',$sessionId,$userId);
        return true;
    }
    return false;
}

function leave_session_waitlist(int $sessionId, int $userId): bool
{
    $stmt=db()->prepare('DELETE FROM session_waitlist WHERE session_id=? AND user_id=?');
    $stmt->execute([$sessionId,$userId]);
    return $stmt->rowCount()>0;
}

function waitlist_count(int $sessionId): int
{
    $stmt=db()->prepare('SELECT COUNT(*) FROM session_waitlist WHERE session_id=?');
    $stmt->execute([$sessionId]);
    return (int)$stmt->fetchColumn();
}

function promote_waitlisted_user(int $sessionId): void
{
    $pdo=db(); $pdo->beginTransaction();
    try{
        $lock=$pdo->prepare('SELECT id,host_id,title,capacity FROM study_sessions WHERE id=? FOR UPDATE');
        $lock->execute([$sessionId]); $session=$lock->fetch();
        if(!$session){$pdo->rollBack();return;}
        $countStmt=$pdo->prepare('SELECT COUNT(*) FROM session_participants WHERE session_id=?');
        $countStmt->execute([$sessionId]);
        if((int)$countStmt->fetchColumn()>=(int)$session['capacity']){$pdo->rollBack();return;}
        $next=$pdo->prepare('SELECT id,user_id FROM session_waitlist WHERE session_id=? ORDER BY id ASC LIMIT 1 FOR UPDATE');
        $next->execute([$sessionId]); $entry=$next->fetch();
        if(!$entry){$pdo->rollBack();return;}
        $pdo->prepare('INSERT IGNORE INTO session_participants(session_id,user_id) VALUES(?,?)')->execute([$sessionId,(int)$entry['user_id']]);
        $pdo->prepare('DELETE FROM session_waitlist WHERE id=?')->execute([(int)$entry['id']]);
        create_notification((int)$entry['user_id'],'You are in!','A spot opened and you were added to "'.$session['title'].'".',$sessionId,(int)$session['host_id']);
        $pdo->commit();
    }catch(Throwable $e){$pdo->rollBack();throw $e;}
}

function add_user_to_session(int $sessionId, int $targetUserId, int $hostId): bool
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $session = fetch_session($sessionId);
        $targetUser = fetch_user_summary($targetUserId);

        if (
            !$session ||
            !$targetUser ||
            (int) $session['host_id'] !== $hostId ||
            is_session_past($session) ||
            is_session_full($session) ||
            user_restricted_from_session($sessionId,$targetUserId)
        ) {
            $pdo->rollBack();
            return false;
        }

        $stmt = $pdo->prepare('INSERT IGNORE INTO session_participants (session_id, user_id) VALUES (?, ?)');
        $stmt->execute([$sessionId, $targetUserId]);
        $added = $stmt->rowCount() > 0;

        if ($added && $targetUserId !== $hostId) {
            $host = [
                'first_name' => $session['host_first_name'],
                'last_name' => $session['host_last_name'],
            ];
            create_notification(
                $targetUserId,
                'You were added to a session',
                full_name($host) . ' added you to "' . $session['title'] . '".',
                $sessionId,
                $hostId
            );
        }

        $pdo->commit();
        return $added;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function session_checkin_available(array $session): bool
{
    $now=new DateTimeImmutable();
    $start=(new DateTimeImmutable($session['session_date'].' '.$session['start_time']))->modify('-60 minutes');
    $end=(new DateTimeImmutable($session['session_date'].' '.$session['end_time']))->modify('+120 minutes');
    return $now>=$start && $now<=$end;
}

function fetch_session_attendance(int $sessionId): array
{
    $stmt=db()->prepare('SELECT a.*,CONCAT(u.first_name,\' \',u.last_name) marker_name FROM session_attendance a LEFT JOIN users u ON u.id=a.marked_by WHERE a.session_id=?');
    $stmt->execute([$sessionId]);$attendance=[];
    foreach($stmt->fetchAll() as $row)$attendance[(int)$row['user_id']]=$row;
    return $attendance;
}

function check_in_to_session(int $sessionId, int $userId): bool
{
    $session=fetch_session($sessionId);
    if(!$session || !user_joined_session($sessionId,$userId) || !session_checkin_available($session))return false;
    db()->prepare("INSERT INTO session_attendance(session_id,user_id,status,checked_in_at,marked_by) VALUES(?,?,'present',NOW(),?) ON DUPLICATE KEY UPDATE status='present',checked_in_at=NOW(),marked_by=VALUES(marked_by)")->execute([$sessionId,$userId,$userId]);
    return true;
}

function mark_session_attendance(int $sessionId, int $targetUserId, int $hostId, string $status): bool
{
    $session=fetch_session($sessionId);
    if(!$session || (int)$session['host_id']!==$hostId || !user_joined_session($sessionId,$targetUserId))return false;
    $starts=new DateTimeImmutable($session['session_date'].' '.$session['start_time']);
    if(new DateTimeImmutable()<$starts->modify('-60 minutes'))return false;
    if($status==='clear'){
        $stmt=db()->prepare('DELETE FROM session_attendance WHERE session_id=? AND user_id=?');$stmt->execute([$sessionId,$targetUserId]);return true;
    }
    if(!in_array($status,['present','excused'],true))return false;
    db()->prepare('INSERT INTO session_attendance(session_id,user_id,status,checked_in_at,marked_by) VALUES(?,?,?,IF(?=\'present\',NOW(),NULL),?) ON DUPLICATE KEY UPDATE status=VALUES(status),checked_in_at=IF(VALUES(status)=\'present\',COALESCE(checked_in_at,NOW()),NULL),marked_by=VALUES(marked_by)')->execute([$sessionId,$targetUserId,$status,$status,$hostId]);
    return true;
}

function delete_study_session(int $sessionId, int $hostId): bool
{
    $session = fetch_session($sessionId);

    if (!$session || (int) $session['host_id'] !== $hostId) {
        return false;
    }

    notify_session_participants(
        $sessionId,
        $hostId,
        'Session canceled',
        '"' . $session['title'] . '" was canceled by the host.',
        $hostId
    );

    $stmt = db()->prepare('DELETE FROM study_sessions WHERE id = ? AND host_id = ?');
    $stmt->execute([$sessionId, $hostId]);
    return $stmt->rowCount() > 0;
}

function user_saved_session(int $sessionId, int $userId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM saved_sessions WHERE session_id=? AND user_id=?');
    $stmt->execute([$sessionId, $userId]);
    return (bool) $stmt->fetchColumn();
}

function set_session_saved(int $sessionId, int $userId, bool $saved): bool
{
    if (!fetch_session($sessionId)) return false;
    if ($saved) {
        db()->prepare('INSERT IGNORE INTO saved_sessions(user_id,session_id) VALUES(?,?)')->execute([$userId,$sessionId]);
    } else {
        db()->prepare('DELETE FROM saved_sessions WHERE user_id=? AND session_id=?')->execute([$userId,$sessionId]);
    }
    return true;
}

function fetch_saved_sessions(int $userId): array
{
    $stmt = db()->prepare(session_select_sql() . ' INNER JOIN saved_sessions ss ON ss.session_id=s.id AND ss.user_id=? ORDER BY ss.created_at DESC');
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}
