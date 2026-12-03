<?php
require_once __DIR__ . '/session_model.php';

function buddy_pair(int $firstId, int $secondId): array
{
    return [min($firstId, $secondId), max($firstId, $secondId)];
}

function buddy_relationship(int $userId, int $otherId): ?array
{
    if ($userId === $otherId || $userId <= 0 || $otherId <= 0) return null;
    [$one, $two] = buddy_pair($userId, $otherId);
    $stmt = db()->prepare('SELECT * FROM study_buddy_relationships WHERE user_one_id=? AND user_two_id=? LIMIT 1');
    $stmt->execute([$one, $two]);
    return $stmt->fetch() ?: null;
}

function buddy_relationship_state(int $userId, int $otherId): string
{
    $relationship = buddy_relationship($userId, $otherId);
    if (!$relationship) return 'none';
    if ($relationship['status'] === 'accepted') return 'accepted';
    if ($relationship['status'] === 'pending') return (int)$relationship['requested_by'] === $userId ? 'outgoing' : 'incoming';
    return 'none';
}

function are_study_buddies(int $firstId, int $secondId): bool
{
    return buddy_relationship_state($firstId, $secondId) === 'accepted';
}

function can_view_full_profile(int $viewerId, array $profile): bool
{
    $profileId = (int) ($profile['id'] ?? 0);
    if ($profileId <= 0 || buddy_users_blocked($viewerId, $profileId)) return false;
    if ($viewerId === $profileId || ($profile['profile_visibility'] ?? 'public') === 'public') return true;
    return are_study_buddies($viewerId, $profileId);
}

function can_receive_direct_messages(array $recipient): bool
{
    return ($recipient['message_privacy'] ?? 'buddies') === 'buddies';
}

function request_study_buddy(int $requesterId, int $recipientId): bool
{
    if ($requesterId === $recipientId || buddy_users_blocked($requesterId, $recipientId)) return false;
    $recipient = fetch_user_summary($recipientId);
    $requester = fetch_user_summary($requesterId);
    if (!$recipient || !$requester || !(int)$recipient['is_discoverable']) return false;
    $existing = buddy_relationship($requesterId, $recipientId);
    if ($existing && in_array($existing['status'], ['pending','accepted'], true)) return false;
    [$one, $two] = buddy_pair($requesterId, $recipientId);
    $stmt = db()->prepare("INSERT INTO study_buddy_relationships(user_one_id,user_two_id,requested_by,status,created_at,responded_at) VALUES(?,?,?,'pending',NOW(),NULL) ON DUPLICATE KEY UPDATE requested_by=VALUES(requested_by),status='pending',created_at=NOW(),responded_at=NULL");
    $stmt->execute([$one, $two, $requesterId]);
    if ((bool) ($recipient['notify_buddy_requests'] ?? true)) {
        create_notification($recipientId, full_name($requester) . ' sent a Study Buddy request', 'Accept the request before direct messaging is unlocked.', null, $requesterId);
    }
    return true;
}

function buddy_users_blocked(int $firstId, int $secondId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM user_blocks WHERE (blocker_id=? AND blocked_id=?) OR (blocker_id=? AND blocked_id=?) LIMIT 1');
    $stmt->execute([$firstId,$secondId,$secondId,$firstId]);
    return (bool)$stmt->fetchColumn();
}

function respond_study_buddy_request(int $requesterId, int $recipientId, string $decision): bool
{
    if (!in_array($decision, ['accepted','declined'], true)) return false;
    [$one, $two] = buddy_pair($requesterId, $recipientId);
    $stmt = db()->prepare("UPDATE study_buddy_relationships SET status=?,responded_at=NOW() WHERE user_one_id=? AND user_two_id=? AND requested_by=? AND requested_by<>? AND status='pending'");
    $stmt->execute([$decision, $one, $two, $requesterId, $recipientId]);
    if (!$stmt->rowCount()) return false;
    $recipient = fetch_user_summary($recipientId);
    $requester = fetch_user_summary($requesterId);
    if ((bool) ($requester['notify_buddy_requests'] ?? true)) {
        create_notification($requesterId, 'Study Buddy request ' . $decision, full_name($recipient ?: []) . ($decision === 'accepted' ? ' is now your Study Buddy. You can message each other.' : ' declined your Study Buddy request.'), null, $recipientId);
    }
    return true;
}

function cancel_or_remove_study_buddy(int $userId, int $otherId): bool
{
    [$one, $two] = buddy_pair($userId, $otherId);
    $stmt = db()->prepare("DELETE FROM study_buddy_relationships WHERE user_one_id=? AND user_two_id=? AND (status='accepted' OR (status='pending' AND requested_by=?))");
    $stmt->execute([$one, $two, $userId]);
    return $stmt->rowCount() > 0;
}

function fetch_incoming_buddy_requests(int $userId): array
{
    $stmt = db()->prepare("SELECT r.*,u.id,u.first_name,u.last_name,u.school,u.course_strand,u.year_level,u.avatar_path,u.show_school,u.show_course FROM study_buddy_relationships r INNER JOIN users u ON u.id=r.requested_by WHERE r.status='pending' AND r.requested_by<>? AND (r.user_one_id=? OR r.user_two_id=?) ORDER BY r.created_at DESC");
    $stmt->execute([$userId,$userId,$userId]);
    return $stmt->fetchAll();
}

function fetch_outgoing_buddy_requests(int $userId): array
{
    $stmt = db()->prepare("SELECT r.*,u.id,u.first_name,u.last_name,u.school,u.course_strand,u.year_level,u.avatar_path,u.show_school,u.show_course FROM study_buddy_relationships r INNER JOIN users u ON u.id=IF(r.user_one_id=?,r.user_two_id,r.user_one_id) WHERE r.status='pending' AND r.requested_by=? ORDER BY r.created_at DESC");
    $stmt->execute([$userId,$userId]);
    return $stmt->fetchAll();
}

function fetch_study_buddies(int $userId): array
{
    $stmt = db()->prepare("SELECT u.id,u.first_name,u.last_name,u.school,u.course_strand,u.year_level,u.location,u.avatar_path,u.last_seen_at,u.show_online_status,u.show_school,u.show_course,u.show_location FROM study_buddy_relationships r INNER JOIN users u ON u.id=IF(r.user_one_id=?,r.user_two_id,r.user_one_id) WHERE r.status='accepted' AND (r.user_one_id=? OR r.user_two_id=?) ORDER BY u.first_name,u.last_name");
    $stmt->execute([$userId,$userId,$userId]);
    return $stmt->fetchAll();
}

function fetch_session_study_buddies(int $sessionId, int $userId): array
{
    $stmt = db()->prepare("SELECT u.id,u.first_name,u.last_name,u.avatar_path FROM session_participants sp INNER JOIN users u ON u.id=sp.user_id INNER JOIN study_buddy_relationships r ON r.user_one_id=LEAST(?,u.id) AND r.user_two_id=GREATEST(?,u.id) AND r.status='accepted' WHERE sp.session_id=? AND u.id<>? ORDER BY u.first_name,u.last_name");
    $stmt->execute([$userId,$userId,$sessionId,$userId]);
    return $stmt->fetchAll();
}
