<?php
require_once __DIR__ . '/db.php';

function fetch_personal_tasks(int $userId, bool $includeCompleted = true): array
{
    $sql = "SELECT * FROM personal_study_tasks WHERE user_id=?";
    if (!$includeCompleted) $sql .= ' AND is_done=0';
    $sql .= " ORDER BY is_done ASC, CASE priority WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END, due_at IS NULL, due_at ASC, created_at DESC";
    $stmt = db()->prepare($sql);
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function add_personal_task(int $userId, string $title, string $subject, ?string $dueAt, string $priority, int $minutes): bool
{
    if ($title === '') return false;
    if (!in_array($priority, ['low', 'medium', 'high'], true)) $priority = 'medium';
    $minutes = max(5, min(240, $minutes));
    if ($dueAt !== null && $dueAt !== '') {
        $parsed = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $dueAt);
        if (!$parsed) return false;
        $dueAt = $parsed->format('Y-m-d H:i:s');
    } else {
        $dueAt = null;
    }
    $stmt = db()->prepare('INSERT INTO personal_study_tasks(user_id,title,subject,due_at,priority,estimated_minutes) VALUES(?,?,?,?,?,?)');
    return $stmt->execute([$userId, $title, $subject ?: null, $dueAt, $priority, $minutes]);
}

function toggle_personal_task(int $taskId, int $userId): bool
{
    $stmt = db()->prepare('UPDATE personal_study_tasks SET completed_at=IF(is_done=0,NOW(),NULL),is_done=1-is_done WHERE id=? AND user_id=?');
    $stmt->execute([$taskId, $userId]);
    return $stmt->rowCount() > 0;
}

function delete_personal_task(int $taskId, int $userId): bool
{
    $stmt = db()->prepare('DELETE FROM personal_study_tasks WHERE id=? AND user_id=?');
    $stmt->execute([$taskId, $userId]);
    return $stmt->rowCount() > 0;
}

function personal_task_stats(int $userId): array
{
    $stmt = db()->prepare("SELECT COUNT(*) total,SUM(is_done=1) completed,SUM(is_done=0) open_tasks,SUM(is_done=0 AND due_at<NOW()) overdue,SUM(is_done=0 AND DATE(due_at)=CURDATE()) due_today FROM personal_study_tasks WHERE user_id=?");
    $stmt->execute([$userId]);
    $row = $stmt->fetch() ?: [];
    return array_map('intval', array_merge(['total'=>0,'completed'=>0,'open_tasks'=>0,'overdue'=>0,'due_today'=>0], $row));
}

function record_focus_log(int $userId, int $minutes, ?int $taskId = null): bool
{
    $minutes = max(1, min(240, $minutes));
    if ($taskId) {
        $check = db()->prepare('SELECT id FROM personal_study_tasks WHERE id=? AND user_id=?');
        $check->execute([$taskId, $userId]);
        if (!$check->fetchColumn()) $taskId = null;
    }
    $stmt = db()->prepare('INSERT INTO focus_logs(user_id,task_id,duration_minutes) VALUES(?,?,?)');
    return $stmt->execute([$userId, $taskId, $minutes]);
}

function focus_stats(int $userId): array
{
    $stmt = db()->prepare("SELECT COALESCE(SUM(duration_minutes),0) total_minutes,COALESCE(SUM(IF(DATE(completed_at)=CURDATE(),duration_minutes,0)),0) today_minutes,COALESCE(SUM(IF(completed_at>=DATE_SUB(CURDATE(),INTERVAL 6 DAY),duration_minutes,0)),0) week_minutes,COUNT(*) sessions FROM focus_logs WHERE user_id=?");
    $stmt->execute([$userId]);
    $stats = $stmt->fetch() ?: [];
    $days = db()->prepare('SELECT DISTINCT DATE(completed_at) day FROM focus_logs WHERE user_id=? ORDER BY day DESC LIMIT 365');
    $days->execute([$userId]);
    $set = array_flip(array_column($days->fetchAll(), 'day'));
    $streak = 0;
    $cursor = new DateTimeImmutable('today');
    if (!isset($set[$cursor->format('Y-m-d')])) $cursor = $cursor->modify('-1 day');
    while (isset($set[$cursor->format('Y-m-d')])) { $streak++; $cursor = $cursor->modify('-1 day'); }
    return [
        'total_minutes'=>(int)($stats['total_minutes']??0),
        'today_minutes'=>(int)($stats['today_minutes']??0),
        'week_minutes'=>(int)($stats['week_minutes']??0),
        'sessions'=>(int)($stats['sessions']??0),
        'streak'=>$streak,
    ];
}

function save_session_review(int $sessionId, int $reviewerId, int $revieweeId, int $rating, string $feedback): bool
{
    if ($reviewerId === $revieweeId || $rating < 1 || $rating > 5) return false;
    $stmt = db()->prepare("SELECT COUNT(*) FROM study_sessions s INNER JOIN session_participants reviewer ON reviewer.session_id=s.id AND reviewer.user_id=? INNER JOIN session_participants reviewee ON reviewee.session_id=s.id AND reviewee.user_id=? WHERE s.id=? AND TIMESTAMP(s.session_date,s.end_time)<NOW()");
    $stmt->execute([$reviewerId, $revieweeId, $sessionId]);
    if (!(int)$stmt->fetchColumn()) return false;
    $stmt = db()->prepare('INSERT INTO session_reviews(session_id,reviewer_id,reviewee_id,rating,feedback) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE rating=VALUES(rating),feedback=VALUES(feedback),updated_at=NOW()');
    return $stmt->execute([$sessionId, $reviewerId, $revieweeId, $rating, $feedback ?: null]);
}

function fetch_session_reviews(int $sessionId): array
{
    $stmt = db()->prepare('SELECT r.*,u.first_name,u.last_name,p.first_name reviewer_first_name,p.last_name reviewer_last_name FROM session_reviews r INNER JOIN users u ON u.id=r.reviewee_id INNER JOIN users p ON p.id=r.reviewer_id WHERE r.session_id=? ORDER BY r.updated_at DESC,r.created_at DESC');
    $stmt->execute([$sessionId]);
    return $stmt->fetchAll();
}

function fetch_user_review_map(int $sessionId, int $reviewerId): array
{
    $stmt = db()->prepare('SELECT * FROM session_reviews WHERE session_id=? AND reviewer_id=?');
    $stmt->execute([$sessionId, $reviewerId]);
    $result = [];
    foreach ($stmt->fetchAll() as $review) $result[(int)$review['reviewee_id']] = $review;
    return $result;
}

function profile_reputation(int $userId): array
{
    $stmt = db()->prepare('SELECT COUNT(*) review_count,COALESCE(AVG(rating),0) average_rating,SUM(rating=5) five_star_count FROM session_reviews WHERE reviewee_id=?');
    $stmt->execute([$userId]);
    $stats = $stmt->fetch() ?: [];
    $recent = db()->prepare('SELECT r.rating,r.feedback,r.created_at,s.title,u.first_name,u.last_name FROM session_reviews r INNER JOIN study_sessions s ON s.id=r.session_id INNER JOIN users u ON u.id=r.reviewer_id WHERE r.reviewee_id=? AND r.feedback IS NOT NULL AND r.feedback<>\'\' ORDER BY r.created_at DESC LIMIT 5');
    $recent->execute([$userId]);
    return ['review_count'=>(int)($stats['review_count']??0),'average_rating'=>(float)($stats['average_rating']??0),'five_star_count'=>(int)($stats['five_star_count']??0),'recent'=>$recent->fetchAll()];
}
