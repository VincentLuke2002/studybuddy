<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/session_model.php';
require_once __DIR__ . '/includes/collaboration_model.php';
require_once __DIR__ . '/includes/session_tools_model.php';
require_once __DIR__ . '/includes/growth_model.php';

$user = require_login();
$active = 'home';
$sessionId = (int) ($_GET['id'] ?? 0);
$session = $sessionId ? fetch_session($sessionId) : null;

if (!$session) {
    set_flash('error', 'Session not found.');
    redirect('home.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'join') {
        if (join_study_session($sessionId, (int) $user['id'])) {
            set_flash('success', 'You joined the session.');
        } else {
            set_flash('error', 'This session cannot be joined.');
        }
        redirect('session_details.php?id=' . $sessionId);
    }

    if ($action === 'leave') {
        if (leave_study_session($sessionId, (int) $user['id'])) {
            set_flash('success', 'You left the session.');
        } else {
            set_flash('error', 'Could not leave this session.');
        }
        redirect('session_details.php?id=' . $sessionId);
    }

    if ($action === 'join_waitlist') {
        set_flash(join_session_waitlist($sessionId,(int)$user['id'])?'success':'error', user_waitlisted($sessionId,(int)$user['id'])?'You are on the waitlist. We will notify you when a spot opens.':'Could not join the waitlist.');
        redirect('session_details.php?id='.$sessionId);
    }

    if ($action === 'leave_waitlist') {
        $leftWaitlist=leave_session_waitlist($sessionId,(int)$user['id']);
        set_flash($leftWaitlist?'success':'error',$leftWaitlist?'You left the waitlist.':'Could not update the waitlist.');
        redirect('session_details.php?id='.$sessionId);
    }

    if ($action === 'invite_user') {
        $targetUserId = (int) ($_POST['user_id'] ?? 0);

        if (!user_joined_session($sessionId, (int) $user['id'])) {
            set_flash('error', 'Only session members can invite classmates.');
        } elseif (invite_user_to_session($sessionId, $targetUserId, (int) $user['id'])) {
            set_flash('success', 'Invitation sent. They can accept or decline it.');
        } else {
            set_flash('error', 'That invitation could not be sent.');
        }

        redirect('session_details.php?id=' . $sessionId);
    }

    if ($action === 'add_resource') {
        $added = add_session_resource($sessionId, (int) $user['id'], clean_text($_POST['label'] ?? '', 160), trim($_POST['resource_url'] ?? ''));
        set_flash($added ? 'success' : 'error', $added ? 'Resource shared with the group.' : 'Use a valid http or https link.');
        redirect('session_details.php?id=' . $sessionId . '#study-tools');
    }

    if ($action === 'delete_resource') {
        $deleted = delete_session_resource((int) ($_POST['resource_id'] ?? 0), $sessionId, (int) $user['id']);
        set_flash($deleted ? 'success' : 'error', $deleted ? 'Resource removed.' : 'You cannot remove that resource.');
        redirect('session_details.php?id=' . $sessionId . '#study-tools');
    }

    if ($action === 'add_task') {
        $added = add_session_task($sessionId, (int) $user['id'], clean_text($_POST['task_title'] ?? '', 220));
        set_flash($added ? 'success' : 'error', $added ? 'Checklist item added.' : 'Could not add that checklist item.');
        redirect('session_details.php?id=' . $sessionId . '#study-tools');
    }

    if ($action === 'toggle_task') {
        toggle_session_task((int) ($_POST['task_id'] ?? 0), $sessionId, (int) $user['id']);
        redirect('session_details.php?id=' . $sessionId . '#study-tools');
    }

    if ($action === 'delete_task') {
        $deleted = delete_session_task((int) ($_POST['task_id'] ?? 0), $sessionId, (int) $user['id']);
        set_flash($deleted ? 'success' : 'error', $deleted ? 'Checklist item removed.' : 'You cannot remove that item.');
        redirect('session_details.php?id=' . $sessionId . '#study-tools');
    }

    if ($action === 'set_reminder') {
        $minutes = (int) ($_POST['remind_minutes'] ?? 120);
        $saved = set_session_reminder($sessionId, (int) $user['id'], $minutes);
        set_flash($saved ? 'success' : 'error', $saved ? 'Your reminder is set.' : 'Join the session before setting a reminder.');
        redirect('session_details.php?id=' . $sessionId);
    }

    if ($action === 'remove_reminder') {
        remove_session_reminder($sessionId, (int) $user['id']);
        set_flash('success', 'Reminder turned off.');
        redirect('session_details.php?id=' . $sessionId);
    }

    if ($action === 'add_announcement') {
        $added=add_session_announcement($sessionId,(int)$user['id'],clean_text($_POST['announcement']??'',1000));
        set_flash($added?'success':'error',$added?'Announcement posted and members notified.':'Could not post that announcement.');
        redirect('session_details.php?id='.$sessionId.'#group-updates');
    }

    if ($action === 'delete_announcement') {
        $deleted=delete_session_announcement((int)($_POST['announcement_id']??0),$sessionId,(int)$user['id']);
        set_flash($deleted?'success':'error',$deleted?'Announcement removed.':'Could not remove that announcement.');
        redirect('session_details.php?id='.$sessionId.'#group-updates');
    }

    if ($action === 'create_poll') {
        $created=create_session_poll($sessionId,(int)$user['id'],clean_text($_POST['question']??'',300),is_array($_POST['options']??null)?$_POST['options']:[]);
        set_flash($created?'success':'error',$created?'Poll created for the group.':'Add a question and at least two different options.');
        redirect('session_details.php?id='.$sessionId.'#group-updates');
    }

    if ($action === 'vote_poll') {
        $voted=vote_session_poll((int)($_POST['poll_id']??0),(int)($_POST['option_id']??0),$sessionId,(int)$user['id']);
        set_flash($voted?'success':'error',$voted?'Vote saved. You can change it while the poll is open.':'Could not save that vote.');
        redirect('session_details.php?id='.$sessionId.'#group-updates');
    }

    if ($action === 'close_poll') {
        $closed=close_session_poll((int)($_POST['poll_id']??0),$sessionId,(int)$user['id']);
        set_flash($closed?'success':'error',$closed?'Poll closed.':'Could not close that poll.');
        redirect('session_details.php?id='.$sessionId.'#group-updates');
    }

    if ($action === 'remove_participant') {
        $removed=remove_session_participant($sessionId,(int)($_POST['user_id']??0),(int)$user['id'],clean_text($_POST['reason']??'',300));
        set_flash($removed?'success':'error',$removed?'Participant removed. They cannot rejoin unless you restore access.':'Could not remove that participant.');
        redirect('session_details.php?id='.$sessionId.'#participants');
    }

    if ($action === 'restore_access') {
        $restored=restore_session_access($sessionId,(int)($_POST['user_id']??0),(int)$user['id']);
        set_flash($restored?'success':'error',$restored?'Access restored. The user may join again.':'Could not restore access.');
        redirect('session_details.php?id='.$sessionId.'#participants');
    }

    if ($action === 'check_in') {
        $checkedIn=check_in_to_session($sessionId,(int)$user['id']);
        set_flash($checkedIn?'success':'error',$checkedIn?'You are checked in. Have a productive session!':'Check-in opens one hour before the session.');
        redirect('session_details.php?id='.$sessionId.'#attendance');
    }

    if ($action === 'mark_attendance') {
        $marked=mark_session_attendance($sessionId,(int)($_POST['user_id']??0),(int)$user['id'],$_POST['status']??'');
        set_flash($marked?'success':'error',$marked?'Attendance updated.':'Attendance cannot be updated yet.');
        redirect('session_details.php?id='.$sessionId.'#attendance');
    }

    if ($action === 'request_join') {
        $requested=request_to_join_session($sessionId,(int)$user['id'],clean_text($_POST['message']??'',500));
        set_flash($requested?'success':'error',$requested?'Request sent to the host.':'Could not send your request.');
        redirect('session_details.php?id='.$sessionId);
    }

    if ($action === 'cancel_join_request') {
        $canceled=cancel_join_request($sessionId,(int)$user['id']);
        set_flash($canceled?'success':'error',$canceled?'Join request canceled.':'Could not cancel that request.');
        redirect('session_details.php?id='.$sessionId);
    }

    if ($action === 'respond_join_request') {
        $decision=$_POST['decision']??'';
        $responded=respond_to_join_request((int)($_POST['request_id']??0),$sessionId,(int)$user['id'],$decision);
        set_flash($responded?'success':'error',$responded?'Join request '.$decision.'.':'Could not update the request. Check available capacity.');
        redirect('session_details.php?id='.$sessionId.'#join-requests');
    }

    if ($action === 'save_review') {
        $savedReview = save_session_review($sessionId, (int)$user['id'], (int)($_POST['reviewee_id']??0), (int)($_POST['rating']??0), clean_text($_POST['feedback']??'',600));
        set_flash($savedReview?'success':'error', $savedReview?'Review saved. Thanks for helping build a trusted study community.':'That review could not be saved. Reviews open after sessions end.');
        redirect('session_details.php?id='.$sessionId.'#session-reviews');
    }
}

$session = fetch_session($sessionId);
$participants = fetch_participants($sessionId);
$sessionStudyBuddies = fetch_session_study_buddies($sessionId, (int)$user['id']);
$joined = user_joined_session($sessionId, (int) $user['id']);
$isHost = (int) $session['host_id'] === (int) $user['id'];
$isFull = is_session_full($session);
$isPast = is_session_past($session);
$sessionReviews = $isPast ? fetch_session_reviews($sessionId) : [];
$mySessionReviews = ($isPast && $joined) ? fetch_user_review_map($sessionId,(int)$user['id']) : [];
$isSaved = user_saved_session($sessionId, (int) $user['id']);
$isWaitlisted = user_waitlisted($sessionId, (int)$user['id']);
$isRestricted = user_restricted_from_session($sessionId,(int)$user['id']);
$joinRequest = !$joined ? fetch_user_join_request($sessionId,(int)$user['id']) : null;
$pendingJoinRequests = $isHost ? fetch_pending_join_requests($sessionId,(int)$user['id']) : [];
$waitlistTotal = waitlist_count($sessionId);
$resources = fetch_session_resources($sessionId);
$tasks = fetch_session_tasks($sessionId);
$reminder = fetch_session_reminder($sessionId, (int) $user['id']);
$completedTaskCount = count(array_filter($tasks, static fn(array $task): bool => (bool) $task['is_done']));
$announcements = $joined ? fetch_session_announcements($sessionId) : [];
$polls = $joined ? fetch_session_polls($sessionId,(int)$user['id']) : [];
$removedMembers = $isHost ? fetch_removed_session_members($sessionId,(int)$user['id']) : [];
$attendance = $joined ? fetch_session_attendance($sessionId) : [];
$checkinAvailable = $joined && session_checkin_available($session);
$attendanceOpenForHost = new DateTimeImmutable() >= (new DateTimeImmutable($session['session_date'].' '.$session['start_time']))->modify('-60 minutes');
$availableUsers = ($joined && !$isFull && !$isPast) ? fetch_available_users_for_session($sessionId, (int) $user['id']) : [];
$tab = session_tab($session['subject']);
$pageTitle = 'Session Details';
$pageSubtitle = 'Everything you need before you join.';
$progress = min(100, ((int) $session['participant_count'] / max(1, (int) $session['capacity'])) * 100);
$host = [
    'first_name' => $session['host_first_name'],
    'last_name' => $session['host_last_name'],
    'avatar_path' => $session['host_avatar_path'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($session['title']) ?> - StudyBuddy Finder</title>
<link rel="stylesheet" href="assets/css/tailwind.css?v=20261203a">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css?v=20261203b">
</head>
<body class="bg-[var(--paper)]">
<div class="flex">
  <?php include 'includes/sidebar.php'; ?>

  <main class="flex-1 px-8 py-8 max-w-[1200px]">
    <?php include 'includes/topbar.php'; ?>

    <a href="home.php" class="inline-flex items-center gap-1.5 text-sm font-medium text-[var(--muted)] hover:text-[var(--ink)] mb-6">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M15 18l-6-6 6-6"/></svg>
      Back to sessions
    </a>

    <div class="grid lg:grid-cols-3 gap-6">

      <div class="lg:col-span-2 card p-8 relative overflow-hidden">
        <div class="tab tab-<?= e($tab) ?>"></div>
        <p class="text-xs font-semibold mt-2" style="color:<?= e(tab_text_color($tab)) ?>"><?= e($session['subject']) ?></p>
        <div class="flex items-start justify-between gap-4">
          <div>
            <h1 class="font-display text-[28px] font-bold mt-1"><?= e($session['title']) ?></h1>
            <p class="text-sm text-[var(--muted)] mt-1">Hosted by <a href="profile.php?id=<?= (int) $session['host_id'] ?>" class="font-semibold text-[var(--ink)] hover:underline"><?= e($session['host_first_name'] . ' ' . $session['host_last_name']) ?></a> - <?= e($session['course_strand']) ?></p>
          </div>
          <?php if ($isHost): ?>
            <a href="edit_session.php?id=<?= $sessionId ?>" class="btn-ghost bg-white text-sm">Edit</a>
          <?php endif; ?>
        </div>

        <div class="grid sm:grid-cols-3 gap-4 mt-7">
          <div class="rounded-2xl p-4" style="background:var(--paper)">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--muted)" stroke-width="2"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M3 9h18M8 3v3M16 3v3"/></svg>
            <p class="text-xs text-[var(--muted)] mt-2">Date</p>
            <p class="text-sm font-semibold mt-0.5"><?= e(format_long_session_date($session['session_date'])) ?></p>
          </div>
          <div class="rounded-2xl p-4" style="background:var(--paper)">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--muted)" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>
            <p class="text-xs text-[var(--muted)] mt-2">Time</p>
            <p class="text-sm font-semibold mt-0.5"><?= e(format_time_range($session['start_time'], $session['end_time'])) ?></p>
          </div>
          <div class="rounded-2xl p-4" style="background:var(--paper)">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--muted)" stroke-width="2"><path d="M21 10c0 7-9 12-9 12s-9-5-9-12a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
            <p class="text-xs text-[var(--muted)] mt-2">Location</p>
            <p class="text-sm font-semibold mt-0.5"><?= e($session['location']) ?></p>
          </div>
        </div>

        <div id="participants" class="mt-7 scroll-mt-6">
          <p class="text-xs font-semibold uppercase tracking-widest text-[var(--muted)] mb-3">Description</p>
          <p class="text-sm text-[var(--ink)] leading-relaxed"><?= nl2br(e($session['description'])) ?></p>
        </div>

        <div id="study-tools" class="mt-7 grid md:grid-cols-2 gap-4 scroll-mt-6">
          <section class="study-tool rounded-2xl p-5 border border-[var(--line)]" aria-labelledby="checklist-heading">
            <div class="flex items-start justify-between gap-3 mb-4">
              <div><p id="checklist-heading" class="text-sm font-semibold">Group checklist</p><p class="text-xs text-[var(--muted)] mt-0.5"><?= $completedTaskCount ?> of <?= count($tasks) ?> completed</p></div>
              <span class="pill !py-1" style="background:#EFFFD1;color:var(--lime-deep)">Shared</span>
            </div>
            <div class="space-y-2">
              <?php if (!$tasks): ?><p class="text-xs text-[var(--muted)] py-2">Add what the group should prepare or finish.</p><?php endif; ?>
              <?php foreach ($tasks as $task): ?>
                <div class="flex items-center gap-2 rounded-xl bg-white px-3 py-2.5">
                  <?php if ($joined && !$isPast): ?>
                    <form method="POST" class="shrink-0"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_task"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><button class="task-check <?= $task['is_done'] ? 'done' : '' ?>" aria-label="<?= $task['is_done'] ? 'Mark incomplete' : 'Mark complete' ?>"><?= $task['is_done'] ? '✓' : '' ?></button></form>
                  <?php else: ?><span class="task-check <?= $task['is_done'] ? 'done' : '' ?>"><?= $task['is_done'] ? '✓' : '' ?></span><?php endif; ?>
                  <span class="text-sm flex-1 min-w-0 <?= $task['is_done'] ? 'line-through text-[var(--muted)]' : '' ?>"><?= e($task['title']) ?></span>
                  <?php if ($joined && ((int)$task['created_by'] === (int)$user['id'] || $isHost)): ?><form method="POST"><?= csrf_field() ?><input type="hidden" name="action" value="delete_task"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><button class="text-[var(--muted)] hover:text-[var(--coral)]" aria-label="Delete checklist item">×</button></form><?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
            <?php if ($joined && !$isPast): ?>
              <form method="POST" class="flex gap-2 mt-3"><?= csrf_field() ?><input type="hidden" name="action" value="add_task"><input name="task_title" maxlength="220" required placeholder="Add a checklist item" class="tool-input flex-1 min-w-0"><button class="btn-dark text-xs">Add</button></form>
            <?php endif; ?>
          </section>

          <section class="study-tool rounded-2xl p-5 border border-[var(--line)]" aria-labelledby="resources-heading">
            <div class="flex items-start justify-between gap-3 mb-4">
              <div><p id="resources-heading" class="text-sm font-semibold">Study resources</p><p class="text-xs text-[var(--muted)] mt-0.5">Notes, documents, and useful links</p></div>
              <span class="pill !py-1" style="background:#F0EEFF;color:var(--violet)"><?= count($resources) ?> links</span>
            </div>
            <div class="space-y-2">
              <?php if (!$resources): ?><p class="text-xs text-[var(--muted)] py-2">No resources shared yet.</p><?php endif; ?>
              <?php foreach ($resources as $resource): ?>
                <div class="flex items-center gap-2 rounded-xl bg-white px-3 py-2.5">
                  <span aria-hidden="true">↗</span><a href="<?= e($resource['resource_url']) ?>" target="_blank" rel="noopener noreferrer" class="text-sm font-semibold flex-1 min-w-0 truncate hover:underline" title="<?= e($resource['resource_url']) ?>"><?= e($resource['label']) ?></a>
                  <?php if ($joined && ((int)$resource['added_by'] === (int)$user['id'] || $isHost)): ?><form method="POST"><?= csrf_field() ?><input type="hidden" name="action" value="delete_resource"><input type="hidden" name="resource_id" value="<?= (int)$resource['id'] ?>"><button class="text-[var(--muted)] hover:text-[var(--coral)]" aria-label="Delete resource">×</button></form><?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
            <?php if ($joined && !$isPast): ?>
              <form method="POST" class="mt-3 space-y-2"><?= csrf_field() ?><input type="hidden" name="action" value="add_resource"><input name="label" maxlength="160" required placeholder="Resource name" class="tool-input w-full"><div class="flex gap-2"><input type="url" name="resource_url" maxlength="1000" required placeholder="https://..." class="tool-input flex-1 min-w-0"><button class="btn-dark text-xs">Share</button></div></form>
            <?php endif; ?>
          </section>
        </div>

        <?php if ($joined): ?>
        <section id="group-updates" class="mt-7 scroll-mt-6" aria-labelledby="group-updates-heading">
          <div class="flex items-center justify-between gap-3 mb-3"><div><p id="group-updates-heading" class="text-xs font-semibold uppercase tracking-widest text-[var(--muted)]">Group updates</p><p class="text-sm font-semibold mt-1">Announcements and polls</p></div></div>
          <div class="grid md:grid-cols-2 gap-4">
            <div class="rounded-2xl p-5 border border-[var(--line)]" style="background:var(--paper)">
              <div class="flex items-center justify-between mb-4"><p class="text-sm font-semibold">Announcements</p><span class="pill bg-white"><?= count($announcements) ?></span></div>
              <div class="space-y-3">
                <?php if (!$announcements): ?><p class="text-xs text-[var(--muted)] py-2">The host has not posted an announcement.</p><?php endif; ?>
                <?php foreach ($announcements as $announcement): ?><article class="rounded-xl bg-white p-3"><div class="flex items-start gap-2"><span class="announcement-pin" aria-hidden="true">!</span><div class="flex-1 min-w-0"><p class="text-sm leading-relaxed"><?= nl2br(e($announcement['body'])) ?></p><p class="text-[11px] text-[var(--muted)] mt-2"><?= e($announcement['first_name'].' '.$announcement['last_name']) ?> · <?= e(notification_time_label($announcement['created_at'])) ?></p></div><?php if ($isHost): ?><form method="POST"><?= csrf_field() ?><input type="hidden" name="action" value="delete_announcement"><input type="hidden" name="announcement_id" value="<?= (int)$announcement['id'] ?>"><button class="text-[var(--muted)] hover:text-[var(--coral)]" aria-label="Delete announcement">×</button></form><?php endif; ?></div></article><?php endforeach; ?>
              </div>
              <?php if ($isHost && !$isPast): ?><form method="POST" class="mt-3"><?= csrf_field() ?><input type="hidden" name="action" value="add_announcement"><textarea name="announcement" maxlength="1000" required rows="2" class="tool-input w-full resize-none" placeholder="Post an important update"></textarea><button class="btn-dark text-xs mt-2">Post Announcement</button></form><?php endif; ?>
            </div>

            <div class="rounded-2xl p-5 border border-[var(--line)]" style="background:var(--paper)">
              <div class="flex items-center justify-between mb-4"><p class="text-sm font-semibold">Group polls</p><span class="pill bg-white"><?= count($polls) ?></span></div>
              <div class="space-y-3">
                <?php if (!$polls): ?><p class="text-xs text-[var(--muted)] py-2">Create a poll for schedules, topics, or meeting places.</p><?php endif; ?>
                <?php foreach ($polls as $poll): ?><article class="rounded-xl bg-white p-4"><div class="flex items-start justify-between gap-3"><div><p class="text-sm font-semibold"><?= e($poll['question']) ?></p><p class="text-[11px] text-[var(--muted)] mt-1"><?= (int)$poll['total_votes'] ?> vote<?= (int)$poll['total_votes']===1?'':'s' ?><?= $poll['is_closed']?' · Closed':'' ?></p></div><?php if (!$poll['is_closed'] && ((int)$poll['created_by']===(int)$user['id'] || $isHost)): ?><form method="POST"><?= csrf_field() ?><input type="hidden" name="action" value="close_poll"><input type="hidden" name="poll_id" value="<?= (int)$poll['id'] ?>"><button class="text-xs text-[var(--muted)] hover:underline">Close</button></form><?php endif; ?></div>
                  <form method="POST" class="mt-3 space-y-2"><?= csrf_field() ?><input type="hidden" name="action" value="vote_poll"><input type="hidden" name="poll_id" value="<?= (int)$poll['id'] ?>">
                    <?php foreach ($poll['options'] as $option): $percent=$poll['total_votes']?round(((int)$option['vote_count']/(int)$poll['total_votes'])*100):0; ?><label class="poll-option <?= $option['user_voted']?'selected':'' ?>"><input type="radio" name="option_id" value="<?= (int)$option['id'] ?>" <?= $option['user_voted']?'checked':'' ?> <?= $poll['is_closed']?'disabled':'' ?> required><span class="poll-option-content"><span class="poll-option-fill" style="width:<?= $percent ?>%"></span><span class="relative flex justify-between gap-2"><span><?= e($option['label']) ?></span><span class="font-mono-data"><?= (int)$option['vote_count'] ?></span></span></span></label><?php endforeach; ?>
                    <?php if (!$poll['is_closed']): ?><button class="btn-ghost bg-white text-xs w-full">Save Vote</button><?php endif; ?>
                  </form>
                </article><?php endforeach; ?>
              </div>
              <?php if (!$isPast): ?><details class="mt-3"><summary class="text-xs font-semibold cursor-pointer hover:underline">+ Create a poll</summary><form method="POST" class="mt-3 space-y-2"><?= csrf_field() ?><input type="hidden" name="action" value="create_poll"><input name="question" maxlength="300" required class="tool-input w-full" placeholder="What should the group decide?"><input name="options[]" maxlength="180" required class="tool-input w-full" placeholder="Option 1"><input name="options[]" maxlength="180" required class="tool-input w-full" placeholder="Option 2"><input name="options[]" maxlength="180" class="tool-input w-full" placeholder="Option 3 (optional)"><button class="btn-dark text-xs">Create Poll</button></form></details><?php endif; ?>
            </div>
          </div>
        </section>
        <?php endif; ?>

        <div class="mt-7">
          <p class="text-xs font-semibold uppercase tracking-widest text-[var(--muted)] mb-3">Participants (<?= e(spots_label($session)) ?>)</p>
          <div class="flex items-center gap-3 flex-wrap">
            <?php foreach ($participants as $participant): ?>
              <a href="profile.php?id=<?= (int) $participant['id'] ?>" title="<?= e(full_name($participant)) ?>">
                <?= avatar_html($participant, 'w-10 h-10 text-sm') ?>
              </a>
            <?php endforeach; ?>
            <?php if ($joined && !$isFull && !$isPast): ?>
              <span class="w-10 h-10 rounded-full border-2 border-dashed border-[var(--line)] flex items-center justify-center text-[var(--muted)]">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
              </span>
            <?php endif; ?>
          </div>

          <div class="mt-5 grid sm:grid-cols-2 gap-2" aria-label="Session participant list">
            <?php foreach ($participants as $participant): ?>
              <?php $isParticipantHost = (int)$participant['id'] === (int)$session['host_id']; $isOnline = user_is_online($participant); ?>
              <div class="member-row rounded-xl p-3 flex items-center gap-3 border border-transparent">
                <a href="profile.php?id=<?= (int)$participant['id'] ?>" class="shrink-0"><?= avatar_html($participant, 'w-10 h-10 text-xs') ?></a>
                <div class="min-w-0 flex-1">
                  <div class="flex items-center gap-2"><a href="profile.php?id=<?= (int)$participant['id'] ?>" class="text-sm font-semibold truncate hover:underline"><?= e(full_name($participant)) ?></a><?php if ($isParticipantHost): ?><span class="pill !py-0.5" style="background:#EFFFD1;color:var(--lime-deep)">Host</span><?php endif; ?><?php if((int)$participant['id']!==(int)$user['id']&&are_study_buddies((int)$user['id'],(int)$participant['id'])): ?><span class="pill !py-0.5" style="background:#F0EEFF;color:var(--violet)">Study Buddy</span><?php endif; ?></div>
                  <p class="text-xs text-[var(--muted)] truncate"><?= e($participant['course_strand']) ?></p>
                  <p class="text-[11px] text-[var(--muted)] flex items-center gap-1.5 mt-0.5"><span class="presence-dot <?= $isOnline ? 'online' : '' ?>"></span><?= e(user_presence_label($participant)) ?></p>
                </div>
                <?php if ((int)$participant['id'] !== (int)$user['id']): ?><div class="flex flex-col items-end gap-1"><?php if(are_study_buddies((int)$user['id'],(int)$participant['id'])): ?><a href="messages.php?user=<?= (int)$participant['id'] ?>" class="text-xs font-semibold hover:underline">Message</a><?php else: ?><a href="profile.php?id=<?= (int)$participant['id'] ?>" class="text-xs font-semibold hover:underline">Connect</a><?php endif; ?><?php if ($isHost && !$isPast): ?><details class="relative"><summary class="text-[11px] cursor-pointer text-[var(--coral)] hover:underline">Remove</summary><form method="POST" class="member-action-popover" data-confirm="Remove <?= e(full_name($participant)) ?> from this session? They will not be able to rejoin until you restore access."><?= csrf_field() ?><input type="hidden" name="action" value="remove_participant"><input type="hidden" name="user_id" value="<?= (int)$participant['id'] ?>"><label class="text-[11px] font-semibold" for="reason-<?= (int)$participant['id'] ?>">Optional reason</label><input id="reason-<?= (int)$participant['id'] ?>" name="reason" maxlength="300" class="tool-input w-full mt-1" placeholder="Brief explanation"><button class="btn-danger text-xs w-full mt-2">Remove Participant</button></form></details><?php endif; ?></div><?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>

          <?php if ($isHost && $removedMembers): ?><details class="mt-4 rounded-xl border border-[var(--line)] bg-white p-4"><summary class="text-xs font-semibold cursor-pointer">Removed members (<?= count($removedMembers) ?>)</summary><div class="space-y-2 mt-3"><?php foreach($removedMembers as $removed): ?><div class="flex items-center gap-3 rounded-xl p-2" style="background:var(--paper)"><?= avatar_html($removed,'w-8 h-8 text-[10px]') ?><div class="flex-1 min-w-0"><p class="text-xs font-semibold truncate"><?= e(full_name($removed)) ?></p><p class="text-[11px] text-[var(--muted)] truncate"><?= e($removed['reason']?:'No reason provided') ?></p></div><form method="POST"><?= csrf_field() ?><input type="hidden" name="action" value="restore_access"><input type="hidden" name="user_id" value="<?= (int)$removed['user_id'] ?>"><button class="btn-ghost bg-white text-xs">Restore Access</button></form></div><?php endforeach; ?></div></details><?php endif; ?>

          <?php if ($isHost && $pendingJoinRequests): ?><section id="join-requests" class="mt-5 rounded-2xl border border-[var(--line)] p-4 scroll-mt-6" style="background:#F0EEFF"><div class="flex items-center justify-between gap-3 mb-3"><div><p class="text-sm font-semibold">Join requests</p><p class="text-xs text-[var(--muted)]">Review who can enter this session.</p></div><span class="nav-count nav-count-alert"><?= count($pendingJoinRequests) ?></span></div><div class="space-y-2"><?php foreach($pendingJoinRequests as $request): $requestLobbyBuddies=fetch_session_study_buddies($sessionId,(int)$request['id']); ?><div class="rounded-xl bg-white p-3 flex flex-col sm:flex-row sm:items-center gap-3"><?= avatar_html($request,'w-9 h-9 text-xs') ?><div class="flex-1 min-w-0"><p class="text-sm font-semibold"><?= e(full_name($request)) ?></p><p class="text-xs text-[var(--muted)]"><?= e($request['course_strand'].' · '.$request['year_level']) ?></p><?php if($requestLobbyBuddies): ?><p class="mutual-buddy-note">✓ Knows <?= e(implode(', ',array_map('full_name',array_slice($requestLobbyBuddies,0,2)))) ?><?= count($requestLobbyBuddies)>2?' and '.(count($requestLobbyBuddies)-2).' more':'' ?> in this group</p><?php else: ?><p class="mutual-buddy-note is-empty">No Study Buddy connections in this group yet</p><?php endif; ?><?php if($request['message']): ?><p class="text-xs mt-2">“<?= e($request['message']) ?>”</p><?php endif; ?></div><form method="POST" class="flex gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="respond_join_request"><input type="hidden" name="request_id" value="<?= (int)$request['id'] ?>"><button name="decision" value="declined" class="btn-ghost bg-white text-xs">Decline</button><button name="decision" value="approved" class="btn-dark text-xs" <?= $isFull?'disabled title="Session is full"':'' ?>>Approve</button></form></div><?php endforeach; ?></div></section><?php endif; ?>

          <?php if ($joined): ?>
            <div class="mt-5 pt-5 border-t border-[var(--line)]">
              <p class="text-xs font-semibold uppercase tracking-widest text-[var(--muted)] mb-3">Invite a classmate</p>
              <?php if ($isPast): ?>
                <p class="text-xs text-[var(--muted)]">This session has ended, so classmates cannot be added.</p>
              <?php elseif ($isFull): ?>
                <p class="text-xs text-[var(--muted)]">This session is full. Increase capacity before adding more classmates.</p>
              <?php elseif ($availableUsers): ?>
                <form action="session_details.php?id=<?= $sessionId ?>" method="POST" class="flex flex-col sm:flex-row sm:items-end gap-3">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="invite_user">
                  <div class="field flex-1">
                    <label for="user_id">User</label>
                    <select id="user_id" name="user_id" required>
                      <option value="" disabled selected>Choose a user</option>
                      <?php foreach ($availableUsers as $availableUser): ?>
                        <option value="<?= (int) $availableUser['id'] ?>"><?= e(full_name($availableUser)) ?> - <?= e($availableUser['course_strand']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <button type="submit" class="btn-dark text-sm">Send Invitation</button>
                </form>
              <?php else: ?>
                <p class="text-xs text-[var(--muted)]">Everyone available is already a member or has a pending invitation.</p>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <?php if ($joined): ?>
          <section id="attendance" class="mt-6 pt-5 border-t border-[var(--line)] scroll-mt-6" aria-labelledby="attendance-heading">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3"><div><p id="attendance-heading" class="text-xs font-semibold uppercase tracking-widest text-[var(--muted)]">Attendance</p><p class="text-sm font-semibold mt-1"><?= count(array_filter($attendance,static fn(array $entry):bool=>$entry['status']==='present')) ?> checked in</p></div>
              <?php $myAttendance=$attendance[(int)$user['id']]??null; if($checkinAvailable && (!$myAttendance || $myAttendance['status']!=='present')): ?><form method="POST"><?= csrf_field() ?><input type="hidden" name="action" value="check_in"><button class="btn-primary text-sm">Check In Now</button></form><?php elseif($myAttendance): ?><span class="pill" style="background:<?= $myAttendance['status']==='present'?'#EFFFD1':'#FFF2CC' ?>;color:var(--ink)"><?= $myAttendance['status']==='present'?'✓ Checked in':'Excused' ?></span><?php elseif(!$attendanceOpenForHost): ?><span class="text-xs text-[var(--muted)]">Check-in opens 1 hour before</span><?php endif; ?>
            </div>
            <?php if($isHost && $attendanceOpenForHost): ?><div class="grid sm:grid-cols-2 gap-2 mt-4"><?php foreach($participants as $participant): $entry=$attendance[(int)$participant['id']]??null; ?><form method="POST" class="flex items-center gap-2 rounded-xl bg-white p-2"><?= csrf_field() ?><input type="hidden" name="action" value="mark_attendance"><input type="hidden" name="user_id" value="<?= (int)$participant['id'] ?>"><span class="text-xs font-semibold flex-1 truncate"><?= e(full_name($participant)) ?></span><select name="status" class="tool-input !py-1.5" aria-label="Attendance for <?= e(full_name($participant)) ?>"><option value="clear" <?= !$entry?'selected':'' ?>>Not marked</option><option value="present" <?= ($entry['status']??'')==='present'?'selected':'' ?>>Present</option><option value="excused" <?= ($entry['status']??'')==='excused'?'selected':'' ?>>Excused</option></select><button class="text-xs font-semibold hover:underline">Save</button></form><?php endforeach; ?></div><?php endif; ?>
          </section>
          <?php endif; ?>

          <?php if($joined && $isPast): ?>
          <section id="session-reviews" class="session-reviews mt-7 pt-6 border-t border-[var(--line)] scroll-mt-6">
            <div class="flex flex-wrap items-start justify-between gap-3 mb-4"><div><p class="text-xs font-semibold uppercase tracking-widest text-[var(--muted)]">Session reviews</p><h2 class="font-display text-xl font-bold mt-1">Help great study buddies stand out</h2><p class="text-sm text-[var(--muted)] mt-1">Rate classmates based on this session only. Reviews appear on their profiles.</p></div><span class="pill" style="background:#FFF2CC"><?= count($sessionReviews) ?> shared</span></div>
            <div class="grid md:grid-cols-2 gap-3">
              <?php foreach($participants as $participant): if((int)$participant['id']===(int)$user['id'])continue;$existingReview=$mySessionReviews[(int)$participant['id']]??null; ?>
                <details class="review-person-card" <?= $existingReview?'':'open' ?>><summary><?= avatar_html($participant,'w-10 h-10 text-xs') ?><span><strong><?= e(full_name($participant)) ?></strong><small><?= $existingReview?'Your rating: '.str_repeat('★',(int)$existingReview['rating']):'Add your review' ?></small></span><b><?= $existingReview?'Edit':'Rate' ?></b></summary>
                  <form method="POST" class="review-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_review"><input type="hidden" name="reviewee_id" value="<?= (int)$participant['id'] ?>">
                    <fieldset><legend>Rating</legend><div class="star-rating"><?php for($rating=5;$rating>=1;$rating--): ?><input type="radio" id="rating-<?= (int)$participant['id'] ?>-<?= $rating ?>" name="rating" value="<?= $rating ?>" <?= (int)($existingReview['rating']??0)===$rating?'checked':'' ?> required><label for="rating-<?= (int)$participant['id'] ?>-<?= $rating ?>" title="<?= $rating ?> stars">★</label><?php endfor; ?></div></fieldset>
                    <label><span>What made them a good study buddy?</span><textarea name="feedback" maxlength="600" rows="2" placeholder="Helpful, prepared, reliable…"><?= e($existingReview['feedback']??'') ?></textarea></label><button class="btn-dark text-xs">Save Review</button>
                  </form>
                </details>
              <?php endforeach; ?>
            </div>
            <?php if($sessionReviews): ?><div class="review-feed mt-5"><p class="text-xs font-semibold uppercase tracking-widest text-[var(--muted)] mb-3">What the group shared</p><?php foreach(array_slice($sessionReviews,0,6) as $review): ?><article><span class="review-stars"><?= str_repeat('★',(int)$review['rating']) ?></span><p><?= e($review['feedback']?:'Positive study-buddy experience.') ?></p><small>For <?= e($review['first_name'].' '.$review['last_name']) ?> · from <?= e($review['reviewer_first_name'].' '.$review['reviewer_last_name']) ?></small></article><?php endforeach; ?></div><?php endif; ?>
          </section>
          <?php endif; ?>
        </div>
      </div>

      <div class="card p-7 h-fit sticky top-8">
        <div class="progress-track h-2 mb-2">
          <div class="progress-fill h-2" style="width:<?= e((string) $progress) ?>%"></div>
        </div>
        <p class="text-xs font-mono-data text-[var(--muted)] mb-6"><?= e((string) $session['participant_count']) ?> of <?= e((string) $session['capacity']) ?> spots filled</p>
        <?php if($waitlistTotal): ?><p class="text-xs text-[var(--muted)] mb-5"><?= $waitlistTotal ?> <?= $waitlistTotal===1?'person':'people' ?> waiting for a spot</p><?php endif; ?>

        <div class="flex items-center justify-between text-sm mb-3">
          <span class="text-[var(--muted)]">Estimated expenses</span>
          <span class="font-semibold"><?= e(format_expenses($session['estimated_expenses'])) ?></span>
        </div>
        <div class="flex items-center justify-between text-sm mb-6 pb-6 border-b border-[var(--line)]">
          <span class="text-[var(--muted)]">Course focus</span>
          <span class="font-semibold"><?= e($session['course_strand']) ?></span>
        </div>

        <div class="flex items-center justify-between text-sm mb-6 pb-6 border-b border-[var(--line)]"><span class="text-[var(--muted)]">Joining policy</span><span class="pill" style="background:<?= ($session['join_mode']??'open')==='approval'?'#F0EEFF':'#EFFFD1' ?>;color:var(--ink)"><?= ($session['join_mode']??'open')==='approval'?'Host approval':'Open joining' ?></span></div>

        <?php if(!$joined): ?><div class="lobby-connections mb-5"><div class="lobby-avatars"><?php foreach(array_slice($sessionStudyBuddies,0,4) as $buddy): ?><?= avatar_html($buddy,'w-8 h-8 text-[10px]') ?><?php endforeach; ?></div><?php if($sessionStudyBuddies): ?><p><strong><?= count($sessionStudyBuddies) ?> of your Study Budd<?= count($sessionStudyBuddies)===1?'y is':'ies are' ?> here</strong><span><?= e(implode(', ',array_map('full_name',array_slice($sessionStudyBuddies,0,3)))) ?><?= count($sessionStudyBuddies)>3?' and more':'' ?></span></p><?php else: ?><p><strong>No mutual Study Buddies yet</strong><span>You can still join and make new connections.</span></p><?php endif; ?></div><?php endif; ?>

        <div class="grid grid-cols-3 gap-2 mb-4">
          <form action="saved.php" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="session_id" value="<?= $sessionId ?>">
            <input type="hidden" name="saved" value="<?= $isSaved ? '0' : '1' ?>">
            <input type="hidden" name="return_to" value="session_details.php?id=<?= $sessionId ?>">
            <button class="btn-ghost bg-white text-sm w-full" aria-pressed="<?= $isSaved ? 'true' : 'false' ?>"><?= $isSaved ? 'Saved ✓' : 'Save' ?></button>
          </form>
          <button type="button" class="btn-ghost bg-white text-sm" data-copy-url="<?= e(APP_URL . '/session_details.php?id=' . $sessionId) ?>">Share</button>
          <details class="relative calendar-options"><summary class="btn-ghost bg-white text-sm text-center">Calendar</summary><div><a href="calendar.php">StudyBuddy Calendar</a><a href="<?= e(google_calendar_url($session)) ?>" target="_blank" rel="noopener">Google Calendar</a><a href="<?= e(outlook_calendar_url($session)) ?>" target="_blank" rel="noopener">Outlook Calendar</a></div></details>
        </div>

        <?php if ($joined && !$isPast): ?>
          <div class="rounded-2xl p-4 mb-4" style="background:var(--paper)">
            <p class="text-xs font-semibold mb-2">Session reminder</p>
            <form method="POST" class="flex gap-2">
              <?= csrf_field() ?><input type="hidden" name="action" value="set_reminder">
              <select name="remind_minutes" class="tool-input flex-1 min-w-0" aria-label="Reminder time">
                <option value="30" <?= selected_attr((int)($reminder['remind_minutes'] ?? 120), 30) ?>>30 minutes before</option>
                <option value="120" <?= selected_attr((int)($reminder['remind_minutes'] ?? 120), 120) ?>>2 hours before</option>
                <option value="1440" <?= selected_attr((int)($reminder['remind_minutes'] ?? 120), 1440) ?>>1 day before</option>
              </select>
              <button class="btn-dark text-xs"><?= $reminder ? 'Update' : 'Set' ?></button>
            </form>
            <?php if ($reminder): ?><form method="POST" class="mt-2 text-right"><?= csrf_field() ?><input type="hidden" name="action" value="remove_reminder"><button class="text-xs text-[var(--muted)] hover:underline">Turn reminder off</button></form><?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if ($isHost): ?>
          <a href="messages.php?session=<?= $sessionId ?>" class="btn-dark block text-center w-full mb-3">Open Group Chat</a>
          <a href="edit_session.php?id=<?= $sessionId ?>" class="btn-dark block text-center w-full">Edit Session</a>
          <p class="text-xs text-center text-[var(--muted)] mt-3">You are hosting this session.</p>
        <?php elseif ($isPast): ?>
          <button class="btn-ghost bg-white w-full cursor-not-allowed" disabled>Session Ended</button>
        <?php elseif ($joined): ?>
          <a href="messages.php?session=<?= $sessionId ?>" class="btn-dark block text-center w-full mb-3">Open Group Chat</a>
          <div class="pill w-full justify-center mb-3" style="background:#EFFFD1; color:var(--lime-deep)">You have already joined this session</div>
          <form action="session_details.php?id=<?= $sessionId ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="leave">
            <button type="submit" class="btn-ghost bg-white w-full" style="color:var(--coral); border-color:#FFDAD3">Leave Session</button>
          </form>
        <?php elseif ($isRestricted): ?>
          <div class="rounded-2xl p-4 text-center" style="background:#FFEAE6;color:var(--coral)"><p class="text-sm font-semibold">Session access removed</p><p class="text-xs mt-1">Contact the host if you believe this was a mistake.</p></div>
        <?php elseif (($session['join_mode']??'open') === 'approval'): ?>
          <?php if (($joinRequest['status']??'') === 'pending'): ?><div class="rounded-2xl p-4 text-center mb-3" style="background:#F0EEFF;color:var(--violet)"><p class="text-sm font-semibold">Request pending</p><p class="text-xs mt-1">The host will notify you after reviewing it.</p></div><form method="POST"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_join_request"><button class="btn-ghost bg-white w-full">Cancel Request</button></form><?php else: ?><form method="POST" class="space-y-3"><?= csrf_field() ?><input type="hidden" name="action" value="request_join"><textarea name="message" maxlength="500" rows="2" class="tool-input w-full resize-none" placeholder="Optional note to the host"></textarea><button class="btn-primary w-full">Request to Join</button></form><p class="text-xs text-center text-[var(--muted)] mt-3">The host must approve your request before you enter.</p><?php endif; ?>
        <?php elseif ($isFull): ?>
          <?php if($isWaitlisted): ?><form action="session_details.php?id=<?= $sessionId ?>" method="POST"><?= csrf_field() ?><input type="hidden" name="action" value="leave_waitlist"><div class="pill w-full justify-center mb-3" style="background:#F0EEFF;color:var(--violet)">You are on the waitlist</div><button class="btn-ghost bg-white w-full">Leave Waitlist</button></form><?php else: ?><form action="session_details.php?id=<?= $sessionId ?>" method="POST"><?= csrf_field() ?><input type="hidden" name="action" value="join_waitlist"><button class="btn-primary w-full">Join Waitlist</button></form><p class="text-xs text-center text-[var(--muted)] mt-3">You will be added automatically when a spot opens.</p><?php endif; ?>
        <?php else: ?>
          <form action="session_details.php?id=<?= $sessionId ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="join">
            <button class="btn-primary w-full">Join Session</button>
          </form>
          <p class="text-xs text-center text-[var(--muted)] mt-3">You'll get a confirmation once you join.</p>
        <?php endif; ?>
      </div>
    </div>
  </main>
</div>
</body>
</html>
