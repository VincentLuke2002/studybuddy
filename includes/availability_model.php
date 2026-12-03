<?php
require_once __DIR__ . '/db.php';

function availability_days(): array
{
    return [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
}

function availability_periods(): array
{
    return ['morning' => 'Morning', 'afternoon' => 'Afternoon', 'evening' => 'Evening'];
}

function fetch_user_availability(int $userId): array
{
    $stmt = db()->prepare('SELECT weekday,period FROM user_availability WHERE user_id=? ORDER BY weekday,FIELD(period,\'morning\',\'afternoon\',\'evening\')');
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function availability_keys(int $userId): array
{
    return array_map(static fn(array $slot): string => $slot['weekday'] . '-' . $slot['period'], fetch_user_availability($userId));
}

function replace_user_availability(int $userId, array $submittedSlots): int
{
    $validPeriods = array_keys(availability_periods());
    $slots = [];
    foreach ($submittedSlots as $submitted) {
        if (!preg_match('/^([1-7])-(morning|afternoon|evening)$/', (string) $submitted, $match)) continue;
        if (!in_array($match[2], $validPeriods, true)) continue;
        $slots[$match[1] . '-' . $match[2]] = [(int) $match[1], $match[2]];
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM user_availability WHERE user_id=?')->execute([$userId]);
        $insert = $pdo->prepare('INSERT INTO user_availability(user_id,weekday,period) VALUES(?,?,?)');
        foreach ($slots as [$weekday, $period]) $insert->execute([$userId, $weekday, $period]);
        $pdo->commit();
        return count($slots);
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function availability_summary(int $userId, int $limit = 6): array
{
    $days = availability_days();
    $periods = availability_periods();
    $summary = [];
    foreach (fetch_user_availability($userId) as $slot) {
        $summary[] = ($days[(int) $slot['weekday']] ?? '') . ' ' . strtolower($periods[$slot['period']] ?? '');
        if (count($summary) >= $limit) break;
    }
    return $summary;
}
