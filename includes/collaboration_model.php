<?php
require_once __DIR__ . '/session_model.php';
require_once __DIR__ . '/buddy_model.php';

function can_access_session_chat(int $sessionId, int $userId): bool
{
    return user_joined_session($sessionId, $userId);
}

function invite_user_to_session(int $sessionId, int $inviteeId, int $inviterId): bool
{
    $session = fetch_session($sessionId);
    if (!$session || is_session_past($session) || is_session_full($session) || !user_joined_session($sessionId, $inviterId) || $inviteeId === $inviterId || user_joined_session($sessionId, $inviteeId) || user_restricted_from_session($sessionId,$inviteeId) || users_blocked($inviterId,$inviteeId)) return false;
    $invitee = fetch_user_summary($inviteeId);
    $inviter = fetch_user_summary($inviterId);
    if (!$invitee || !$inviter) return false;
    $invitePrivacy = $invitee['group_invite_privacy'] ?? 'everyone';
    if ($invitePrivacy === 'nobody' || ($invitePrivacy === 'buddies' && !are_study_buddies($inviteeId, $inviterId))) return false;
    $stmt = db()->prepare("INSERT INTO session_invitations (session_id, inviter_id, invitee_id, status) VALUES (?, ?, ?, 'pending') ON DUPLICATE KEY UPDATE inviter_id = VALUES(inviter_id), status = 'pending', created_at = CURRENT_TIMESTAMP, responded_at = NULL");
    $stmt->execute([$sessionId, $inviterId, $inviteeId]);
    if ((bool) ($invitee['notify_session_invites'] ?? true)) {
        create_notification($inviteeId, full_name($inviter) . ' invited you', 'Invitation to join "' . $session['title'] . '". Accept or decline from Invitations.', $sessionId, $inviterId);
    }
    return true;
}

function fetch_pending_invitations(int $userId): array
{
    $stmt = db()->prepare("SELECT i.*, s.title, s.subject, s.session_date, s.start_time, s.capacity, CONCAT(u.first_name, ' ', u.last_name) AS inviter_name FROM session_invitations i INNER JOIN study_sessions s ON s.id=i.session_id INNER JOIN users u ON u.id=i.inviter_id WHERE i.invitee_id=? AND i.status='pending' AND TIMESTAMP(s.session_date,s.end_time)>=NOW() ORDER BY i.created_at DESC");
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function respond_to_invitation(int $invitationId, int $userId, string $response): bool
{
    if (!in_array($response, ['accepted', 'declined'], true)) return false;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT i.*, s.host_id, s.title, s.capacity, (SELECT COUNT(*) FROM session_participants WHERE session_id=s.id) participant_count FROM session_invitations i INNER JOIN study_sessions s ON s.id=i.session_id WHERE i.id=? AND i.invitee_id=? AND i.status='pending' FOR UPDATE");
        $stmt->execute([$invitationId, $userId]);
        $invite = $stmt->fetch();
        if (!$invite || ($response === 'accepted' && ((int) $invite['participant_count'] >= (int) $invite['capacity'] || user_restricted_from_session((int)$invite['session_id'],$userId)))) {
            $pdo->rollBack();
            return false;
        }
        $pdo->prepare('UPDATE session_invitations SET status=?, responded_at=NOW() WHERE id=?')->execute([$response, $invitationId]);
        if ($response === 'accepted') {
            $pdo->prepare('INSERT IGNORE INTO session_participants (session_id,user_id) VALUES (?,?)')->execute([(int) $invite['session_id'], $userId]);
            $pdo->prepare('DELETE FROM session_waitlist WHERE session_id=? AND user_id=?')->execute([(int)$invite['session_id'],$userId]);
        }
        $person = fetch_user_summary($userId);
        create_notification((int) $invite['inviter_id'], 'Invitation ' . $response, full_name($person ?: []) . ' ' . ($response === 'accepted' ? 'accepted' : 'declined') . ' your invitation to "' . $invite['title'] . '".', (int) $invite['session_id'], $userId);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function fetch_message_contacts(int $userId): array
{
    $stmt = db()->prepare("SELECT u.id,u.first_name,u.last_name,u.course_strand,u.avatar_path,u.last_seen_at,u.show_online_status, MAX(dm.created_at) last_message_at, SUM(CASE WHEN dm.recipient_id=? AND dm.read_at IS NULL THEN 1 ELSE 0 END) unread_count FROM users u INNER JOIN direct_messages dm ON (dm.sender_id=? AND dm.recipient_id=u.id) OR (dm.recipient_id=? AND dm.sender_id=u.id) INNER JOIN study_buddy_relationships br ON br.user_one_id=LEAST(?,u.id) AND br.user_two_id=GREATEST(?,u.id) AND br.status='accepted' WHERE NOT EXISTS(SELECT 1 FROM user_blocks b WHERE (b.blocker_id=? AND b.blocked_id=u.id) OR (b.blocker_id=u.id AND b.blocked_id=?)) GROUP BY u.id ORDER BY last_message_at DESC");
    $stmt->execute([$userId, $userId, $userId, $userId, $userId, $userId, $userId]);
    return $stmt->fetchAll();
}

function fetch_message_groups(int $userId): array
{
    $stmt = db()->prepare('SELECT s.id,s.title,(SELECT COUNT(*) FROM session_messages sm LEFT JOIN session_message_reads sr ON sr.session_id=s.id AND sr.user_id=? WHERE sm.session_id=s.id AND sm.sender_id<>? AND sm.deleted_at IS NULL AND sm.id>COALESCE(sr.last_read_message_id,0)) unread_count FROM study_sessions s INNER JOIN session_participants sp ON sp.session_id=s.id WHERE sp.user_id=? ORDER BY s.session_date DESC');
    $stmt->execute([$userId,$userId,$userId]);
    return $stmt->fetchAll();
}

function discover_buddies(array $user, string $query = ''): array
{
    $params = [(int) $user['id'], (int) $user['id'], (int) $user['id']];
    $where = ['u.id <> ?', 'u.is_discoverable = 1', 'u.email_verified_at IS NOT NULL', 'NOT EXISTS (SELECT 1 FROM user_blocks b WHERE (b.blocker_id=? AND b.blocked_id=u.id) OR (b.blocker_id=u.id AND b.blocked_id=?))'];
    if ($query !== '') {
        $term = '%' . $query . '%';
        $where[] = "(CONCAT_WS(' ', u.first_name, u.last_name) LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.school LIKE ? OR u.course_strand LIKE ? OR u.location LIKE ?)";
        array_push($params, $term, $term, $term, $term, $term, $term);
    }
    $sql = "SELECT u.id,u.first_name,u.last_name,u.school,u.course_strand,u.year_level,u.location,u.avatar_path,u.bio,u.show_school,u.show_course,u.show_location,u.show_availability,u.profile_visibility,
        ((u.school = ?) * 50 + (u.course_strand = ?) * 35 + (COALESCE(u.location,'') <> '' AND u.location = ?) * 25 + COALESCE(am.common_availability,0) * 8) match_score,
        (u.school = ?) same_school, (u.course_strand = ?) same_course, (COALESCE(u.location,'') <> '' AND u.location = ?) same_location,
        COALESCE(am.common_availability,0) common_availability
        FROM users u LEFT JOIN (
          SELECT other.user_id,COUNT(*) common_availability FROM user_availability mine
          INNER JOIN user_availability other ON other.weekday=mine.weekday AND other.period=mine.period AND other.user_id<>mine.user_id
          WHERE mine.user_id=? GROUP BY other.user_id
        ) am ON am.user_id=u.id WHERE " . implode(' AND ', $where) . ' ORDER BY match_score DESC, u.first_name, u.last_name LIMIT 100';
    $scoreParams = [$user['school'], $user['course_strand'], $user['location'] ?? '', $user['school'], $user['course_strand'], $user['location'] ?? '', (int)$user['id']];
    $stmt = db()->prepare($sql);
    $stmt->execute(array_merge($scoreParams, $params));
    return $stmt->fetchAll();
}

function fetch_direct_messages(int $userId, int $otherUserId, int $afterId = 0): array
{
    $stmt = db()->prepare('SELECT dm.*, u.first_name,u.last_name,u.avatar_path FROM direct_messages dm INNER JOIN users u ON u.id=dm.sender_id WHERE dm.id>? AND ((dm.sender_id=? AND dm.recipient_id=?) OR (dm.sender_id=? AND dm.recipient_id=?)) ORDER BY dm.id ASC LIMIT 100');
    $stmt->execute([$afterId, $userId, $otherUserId, $otherUserId, $userId]);
    return $stmt->fetchAll();
}

function send_direct_message(int $senderId, int $recipientId, string $body): bool
{
    $body = clean_text($body, 2000);
    $recipient = fetch_user_summary($recipientId);
    if ($body === '' || $senderId === $recipientId || !$recipient || !can_receive_direct_messages($recipient) || users_blocked($senderId, $recipientId) || !are_study_buddies($senderId,$recipientId)) return false;
    db()->prepare('INSERT INTO direct_messages (sender_id,recipient_id,body) VALUES (?,?,?)')->execute([$senderId,$recipientId,$body]);
    return true;
}

function users_blocked(int $firstUserId, int $secondUserId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM user_blocks WHERE (blocker_id=? AND blocked_id=?) OR (blocker_id=? AND blocked_id=?) LIMIT 1');
    $stmt->execute([$firstUserId,$secondUserId,$secondUserId,$firstUserId]);
    return (bool) $stmt->fetchColumn();
}

function user_blocked_by(int $blockerId, int $blockedId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM user_blocks WHERE blocker_id=? AND blocked_id=?');
    $stmt->execute([$blockerId,$blockedId]);
    return (bool) $stmt->fetchColumn();
}

function set_user_blocked(int $blockerId, int $blockedId, bool $blocked): bool
{
    if ($blockerId === $blockedId || !fetch_user_summary($blockedId)) return false;
    if ($blocked) {
        db()->prepare('INSERT IGNORE INTO user_blocks(blocker_id,blocked_id) VALUES(?,?)')->execute([$blockerId,$blockedId]);
        [$one,$two]=buddy_pair($blockerId,$blockedId);
        db()->prepare('DELETE FROM study_buddy_relationships WHERE user_one_id=? AND user_two_id=?')->execute([$one,$two]);
    } else {
        db()->prepare('DELETE FROM user_blocks WHERE blocker_id=? AND blocked_id=?')->execute([$blockerId,$blockedId]);
    }
    return true;
}

function mark_direct_messages_read(int $userId, int $senderId): void
{
    db()->prepare('UPDATE direct_messages SET read_at=NOW() WHERE recipient_id=? AND sender_id=? AND read_at IS NULL')->execute([$userId,$senderId]);
}

function fetch_group_messages(int $sessionId, int $afterId = 0): array
{
    $stmt = db()->prepare('SELECT sm.*,u.first_name,u.last_name,u.avatar_path FROM session_messages sm INNER JOIN users u ON u.id=sm.sender_id WHERE sm.session_id=? AND sm.id>? ORDER BY sm.id ASC LIMIT 100');
    $stmt->execute([$sessionId,$afterId]);
    return $stmt->fetchAll();
}

function send_group_message(int $sessionId, int $senderId, string $body): bool
{
    $body = clean_text($body, 2000);
    if ($body === '' || !can_access_session_chat($sessionId,$senderId)) return false;
    db()->prepare('INSERT INTO session_messages (session_id,sender_id,body) VALUES (?,?,?)')->execute([$sessionId,$senderId,$body]);
    return true;
}
