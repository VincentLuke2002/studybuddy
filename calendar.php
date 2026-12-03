<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/session_model.php';
require_once __DIR__ . '/includes/growth_model.php';

$user = require_login();
$active = 'calendar';
$pageTitle = 'My Calendar';
$pageSubtitle = 'Sessions and study deadlines stay connected automatically.';
$monthValue = (string)($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthValue)) $monthValue = date('Y-m');
$monthStart = DateTimeImmutable::createFromFormat('!Y-m', $monthValue) ?: new DateTimeImmutable('first day of this month');
$monthEnd = $monthStart->modify('last day of this month');
$gridStart = $monthStart->modify('-' . $monthStart->format('w') . ' days');
$previousMonth = $monthStart->modify('-1 month')->format('Y-m');
$nextMonth = $monthStart->modify('+1 month')->format('Y-m');
$today = date('Y-m-d');

$sessionsById = [];
foreach (array_merge(fetch_hosted_sessions((int)$user['id']), fetch_joined_sessions((int)$user['id'])) as $session) $sessionsById[(int)$session['id']] = $session;
$sessions = array_values($sessionsById);
$tasks = array_values(array_filter(fetch_personal_tasks((int)$user['id'], false), static fn(array $task): bool => !empty($task['due_at'])));
$eventsByDate = [];
$upcoming = [];
foreach ($sessions as $session) {
    $event = ['type'=>'session','date'=>$session['session_date'],'time'=>$session['start_time'],'title'=>$session['title'],'subject'=>$session['subject'],'data'=>$session];
    $eventsByDate[$event['date']][] = $event;
    if ($event['date'] >= $today) $upcoming[] = $event;
}
foreach ($tasks as $task) {
    $event = ['type'=>'task','date'=>substr($task['due_at'],0,10),'time'=>substr($task['due_at'],11,8),'title'=>$task['title'],'subject'=>$task['subject'] ?: 'Study task','data'=>$task];
    $eventsByDate[$event['date']][] = $event;
    if ($event['date'] >= $today) $upcoming[] = $event;
}
usort($upcoming, static fn(array $a,array $b): int => strcmp($a['date'].' '.$a['time'],$b['date'].' '.$b['time']));
$upcoming = array_slice($upcoming, 0, 8);
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>My Calendar - StudyBuddy</title><link rel="stylesheet" href="assets/css/tailwind.css?v=20261203a"><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/css/style.css?v=20261203b"></head>
<body class="bg-[var(--paper)]"><div class="flex"><?php include 'includes/sidebar.php'; ?><main class="flex-1 px-8 py-8 max-w-[1400px]"><?php include 'includes/topbar.php'; ?>
<section class="calendar-connect-banner card p-6 mb-6"><div><span class="eyebrow">AUTOMATICALLY CONNECTED</span><h2 class="font-display text-xl font-bold mt-1">No files to download</h2><p class="text-sm text-[var(--muted)] mt-1">Joined and hosted sessions appear here automatically. Planner deadlines are included too.</p></div><div class="flex gap-2"><a href="planner.php" class="btn-ghost bg-white text-sm">Open Planner</a><a href="home.php" class="btn-primary text-sm">Find Sessions</a></div></section>
<div class="grid xl:grid-cols-[minmax(0,1fr)_330px] gap-6 items-start">
  <section class="card overflow-hidden calendar-shell">
    <header class="calendar-toolbar"><div><p class="eyebrow">YOUR SCHEDULE</p><h2 class="font-display"><?= e($monthStart->format('F Y')) ?></h2></div><nav><a href="calendar.php?month=<?= e($previousMonth) ?>" aria-label="Previous month">←</a><a href="calendar.php" class="today-link">Today</a><a href="calendar.php?month=<?= e($nextMonth) ?>" aria-label="Next month">→</a></nav></header>
    <div class="calendar-weekdays"><?php foreach(['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $weekday): ?><span><?= $weekday ?></span><?php endforeach; ?></div>
    <div class="calendar-grid"><?php for($index=0;$index<42;$index++): $day=$gridStart->modify("+$index days");$date=$day->format('Y-m-d');$outside=$day<$monthStart||$day>$monthEnd; ?><article class="calendar-day <?= $outside?'outside':'' ?> <?= $date===$today?'today':'' ?>"><header><span><?= e($day->format('j')) ?></span><?php if($date===$today): ?><b>Today</b><?php endif; ?></header><div><?php foreach(array_slice($eventsByDate[$date]??[],0,3) as $event): ?><?php if($event['type']==='session'): ?><a href="session_details.php?id=<?= (int)$event['data']['id'] ?>" class="calendar-event session"><time><?= e(format_time_value($event['time'])) ?></time><strong><?= e($event['title']) ?></strong></a><?php else: ?><a href="planner.php" class="calendar-event task"><time><?= e((new DateTimeImmutable($event['data']['due_at']))->format('g:i A')) ?></time><strong><?= e($event['title']) ?></strong></a><?php endif; ?><?php endforeach; ?><?php if(count($eventsByDate[$date]??[])>3): ?><small>+<?= count($eventsByDate[$date])-3 ?> more</small><?php endif; ?></div></article><?php endfor; ?></div>
  </section>
  <aside class="card p-6 calendar-agenda"><span class="eyebrow">UP NEXT</span><h2 class="font-display text-xl font-bold mt-1 mb-5">Your agenda</h2><?php if(!$upcoming): ?><div class="planner-empty"><span>✓</span><h3 class="font-display">Nothing scheduled</h3><p>Join a session or add a planner deadline.</p></div><?php else: ?><div class="space-y-3"><?php foreach($upcoming as $event): ?><article><div class="calendar-agenda-date"><strong><?= e((new DateTimeImmutable($event['date']))->format('M j')) ?></strong><span><?= e(format_time_value($event['time'])) ?></span></div><div><small><?= e($event['subject']) ?></small><a href="<?= $event['type']==='session'?'session_details.php?id='.(int)$event['data']['id']:'planner.php' ?>"><?= e($event['title']) ?></a><?php if($event['type']==='session'): ?><p><a href="<?= e(google_calendar_url($event['data'])) ?>" target="_blank" rel="noopener">Google</a><a href="<?= e(outlook_calendar_url($event['data'])) ?>" target="_blank" rel="noopener">Outlook</a></p><?php endif; ?></div></article><?php endforeach; ?></div><?php endif; ?></aside>
</div></main></div></body></html>
