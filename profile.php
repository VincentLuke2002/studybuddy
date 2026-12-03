<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/session_model.php';
require_once __DIR__ . '/includes/collaboration_model.php';
require_once __DIR__ . '/includes/availability_model.php';
require_once __DIR__ . '/includes/growth_model.php';

$user = require_login();
$profileId = (int) ($_GET['id'] ?? $user['id']);
$profileUser = fetch_user_summary($profileId);
$isOwnProfile = $profileId === (int) $user['id'];
$buddyState = $isOwnProfile || !$profileUser ? 'self' : buddy_relationship_state((int)$user['id'], $profileId);
if (!$profileUser || (!$isOwnProfile && !can_view_full_profile((int)$user['id'], $profileUser))) {
    set_flash('error', 'That profile is not available.');
    redirect('discover.php');
}
$blockedByMe = !$isOwnProfile && user_blocked_by((int)$user['id'], $profileId);
$showSchool = $isOwnProfile || (bool)($profileUser['show_school'] ?? true);
$showCourse = $isOwnProfile || (bool)($profileUser['show_course'] ?? true);
$showLocation = $isOwnProfile || (bool)($profileUser['show_location'] ?? true);
$showAvailability = $isOwnProfile || (bool)($profileUser['show_availability'] ?? true);
$active = 'profile';
$pageTitle = 'Profile';
$pageSubtitle = 'Your account and academic info.';

$stmt = db()->prepare('SELECT COUNT(*) FROM study_sessions WHERE host_id = ?');
$stmt->execute([$profileId]);
$hostedCount = (int) $stmt->fetchColumn();

$stmt = db()->prepare('
    SELECT COUNT(*)
    FROM session_participants sp
    INNER JOIN study_sessions s ON s.id = sp.session_id
    WHERE sp.user_id = ? AND s.host_id <> ?
');
$stmt->execute([$profileId, $profileId]);
$joinedCount = (int) $stmt->fetchColumn();

$stmt=db()->prepare("SELECT COUNT(*) total_sessions,SUM(a.status='present') present_sessions,SUM(a.status='excused') excused_sessions FROM session_participants sp INNER JOIN study_sessions s ON s.id=sp.session_id LEFT JOIN session_attendance a ON a.session_id=sp.session_id AND a.user_id=sp.user_id WHERE sp.user_id=? AND TIMESTAMP(s.session_date,s.end_time)<NOW()");
$stmt->execute([$profileId]);
$attendanceStats=$stmt->fetch()?:['total_sessions'=>0,'present_sessions'=>0,'excused_sessions'=>0];
$attendanceExpected=max(0,(int)$attendanceStats['total_sessions']-(int)$attendanceStats['excused_sessions']);
$attendanceRate=$attendanceExpected>0?(int)round(((int)$attendanceStats['present_sessions']/$attendanceExpected)*100):null;

$memberSince = (new DateTimeImmutable($profileUser['created_at']))->format('F Y');
$availabilitySummary = availability_summary($profileId);
$reputation = profile_reputation($profileId);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Profile - StudyBuddy Finder</title>
<link rel="stylesheet" href="assets/css/tailwind.css?v=20261203a">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css?v=20261203b">
</head>
<body class="bg-[var(--paper)]">
<div class="flex">
  <?php include 'includes/sidebar.php'; ?>

  <main class="flex-1 px-8 py-8 max-w-[900px]">
    <?php include 'includes/topbar.php'; ?>

    <div class="card p-8">
      <div class="flex flex-wrap items-center justify-between mb-8 gap-5">
        <div class="flex min-w-0 items-center gap-5">
          <?= avatar_html($profileUser, 'w-20 h-20 text-2xl') ?>
          <div class="min-w-0">
            <h2 class="font-display text-2xl font-bold break-words"><?= e(full_name($profileUser)) ?></h2>
            <?php if ($isOwnProfile): ?><p class="text-sm text-[var(--muted)] mt-0.5 break-all"><?= e($profileUser['email']) ?></p><?php endif; ?>
            <?php if($showCourse): ?><span class="pill mt-2" style="background:#EFFFD1; color:var(--lime-deep)"><?= e($profileUser['year_level']) ?> - <?= e($profileUser['course_strand']) ?></span><?php endif; ?>
          </div>
        </div>
        <?php if ($isOwnProfile): ?><a href="edit_profile.php" class="btn-dark text-sm">Edit Profile</a><?php elseif ($blockedByMe): ?><span class="pill" style="background:#FFEAE6;color:var(--coral)">Blocked</span><?php elseif($buddyState==='accepted'): ?><div class="flex gap-2"><span class="pill" style="background:#EFFFD1;color:var(--lime-deep)">✓ Study Buddy</span><a href="messages.php?user=<?= $profileId ?>" class="btn-dark text-sm">Message</a></div><?php elseif($buddyState==='outgoing'): ?><span class="pill" style="background:#FFF2CC;color:#8A6200">Request pending</span><?php elseif($buddyState==='incoming'): ?><a href="buddies.php" class="btn-primary text-sm">Respond to Request</a><?php else: ?><form method="POST" action="buddies.php"><?= csrf_field() ?><input type="hidden" name="action" value="request"><input type="hidden" name="other_id" value="<?= $profileId ?>"><input type="hidden" name="return_to" value="profile.php?id=<?= $profileId ?>"><button class="btn-dark text-sm">Add Study Buddy</button></form><?php endif; ?>
      </div>

      <div class="grid sm:grid-cols-2 gap-5 mb-8">
        <?php if($showSchool): ?><div class="rounded-2xl p-4" style="background:var(--paper)">
          <p class="text-xs text-[var(--muted)]">School</p>
          <p class="text-sm font-semibold mt-1"><?= e($profileUser['school']) ?></p>
        </div><?php endif; ?>
        <?php if($showCourse): ?><div class="rounded-2xl p-4" style="background:var(--paper)">
          <p class="text-xs text-[var(--muted)]">Course / Strand</p>
          <p class="text-sm font-semibold mt-1"><?= e($profileUser['course_strand']) ?></p>
        </div><?php endif; ?>
        <?php if($showCourse): ?><div class="rounded-2xl p-4" style="background:var(--paper)">
          <p class="text-xs text-[var(--muted)]">Year level</p>
          <p class="text-sm font-semibold mt-1"><?= e($profileUser['year_level']) ?></p>
        </div><?php endif; ?>
        <div class="rounded-2xl p-4" style="background:var(--paper)">
          <p class="text-xs text-[var(--muted)]">Member since</p>
          <p class="text-sm font-semibold mt-1"><?= e($memberSince) ?></p>
        </div>
      </div>

      <?php if (!$isOwnProfile): ?>
      <div class="mt-8 pt-6 border-t border-[var(--line)] flex flex-wrap items-start gap-3">
        <form action="safety.php" method="POST"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $blockedByMe?'unblock':'block' ?>"><input type="hidden" name="target_user_id" value="<?= $profileId ?>"><input type="hidden" name="return_to" value="profile.php?id=<?= $profileId ?>"><button class="btn-ghost bg-white text-sm" style="<?= !$blockedByMe?'color:var(--coral);border-color:#FFDAD3':'' ?>"><?= $blockedByMe?'Unblock user':'Block user' ?></button></form>
        <details class="flex-1 min-w-[240px]"><summary class="btn-ghost bg-white text-sm inline-block cursor-pointer">Report concern</summary><form action="safety.php" method="POST" class="mt-3 rounded-xl p-4 bg-[var(--paper)] flex flex-col gap-3"><?= csrf_field() ?><input type="hidden" name="action" value="report"><input type="hidden" name="target_user_id" value="<?= $profileId ?>"><input type="hidden" name="return_to" value="profile.php?id=<?= $profileId ?>"><div class="field"><label for="report_reason">Reason</label><select id="report_reason" name="reason" required><option value="spam">Spam</option><option value="harassment">Harassment</option><option value="unsafe">Unsafe behavior</option><option value="impersonation">Impersonation</option><option value="other">Other</option></select></div><div class="field"><label for="report_details">What happened?</label><textarea id="report_details" name="details" maxlength="1000" required></textarea></div><button class="btn-dark self-start text-sm">Submit report</button></form></details>
      </div>
      <?php endif; ?>

      <?php if ($showLocation && !empty($profileUser['location'])): ?>
      <div class="rounded-2xl p-4 mb-8" style="background:var(--paper)"><p class="text-xs text-[var(--muted)]">General location</p><p class="text-sm font-semibold mt-1"><?= e($profileUser['location']) ?></p></div>
      <?php endif; ?>

      <?php if($showAvailability): ?><div class="rounded-2xl p-4 mb-8" style="background:var(--paper)"><div class="flex items-center justify-between gap-3"><div><p class="text-xs text-[var(--muted)]">Usually available</p><?php if ($availabilitySummary): ?><div class="flex flex-wrap gap-2 mt-2"><?php foreach ($availabilitySummary as $slot): ?><span class="pill bg-white"><?= e($slot) ?></span><?php endforeach; ?></div><?php else: ?><p class="text-sm font-semibold mt-1">No availability added yet</p><?php endif; ?></div><?php if ($isOwnProfile): ?><a href="availability.php" class="text-xs font-semibold hover:underline">Update</a><?php endif; ?></div></div><?php endif; ?>

      <div class="pt-6 border-t border-[var(--line)]">
        <p class="text-xs font-semibold uppercase tracking-widest text-[var(--muted)] mb-3">Bio</p>
        <p class="text-sm text-[var(--ink)] leading-relaxed">
          <?= nl2br(e($profileUser['bio'] ?: 'No bio yet.')) ?>
        </p>
      </div>

      <div class="grid grid-cols-2 sm:grid-cols-5 gap-4 mt-8 pt-6 border-t border-[var(--line)]">
        <div>
          <p class="font-display text-2xl font-bold"><?= $hostedCount ?></p>
          <p class="text-xs text-[var(--muted)] mt-1">Sessions hosted</p>
        </div>
        <div>
          <p class="font-display text-2xl font-bold"><?= $joinedCount ?></p>
          <p class="text-xs text-[var(--muted)] mt-1">Sessions joined</p>
        </div>
        <div>
          <p class="font-display text-2xl font-bold"><?= $hostedCount + $joinedCount > 0 ? 'Active' : 'New' ?></p>
          <p class="text-xs text-[var(--muted)] mt-1">Buddy status</p>
        </div>
        <div>
          <p class="font-display text-2xl font-bold"><?= $attendanceRate!==null?$attendanceRate.'%':'New' ?></p>
          <p class="text-xs text-[var(--muted)] mt-1">Attendance reliability</p>
        </div>
        <div>
          <p class="font-display text-2xl font-bold"><?= $reputation['review_count']?number_format($reputation['average_rating'],1).'★':'New' ?></p>
          <p class="text-xs text-[var(--muted)] mt-1">Buddy rating</p>
        </div>
      </div>

      <section class="profile-reputation mt-8 pt-6 border-t border-[var(--line)]">
        <div class="flex flex-wrap items-start justify-between gap-3"><div><p class="text-xs font-semibold uppercase tracking-widest text-[var(--muted)]">Study reputation</p><h2 class="font-display text-xl font-bold mt-1"><?= $reputation['review_count']?number_format($reputation['average_rating'],1).' out of 5':'No reviews yet' ?></h2><p class="text-sm text-[var(--muted)] mt-1"><?= $reputation['review_count'] ?> verified session review<?= $reputation['review_count']===1?'':'s' ?></p></div><?php if($reputation['review_count']): ?><div class="reputation-badge"><strong><?= str_repeat('★',max(1,(int)round($reputation['average_rating']))) ?></strong><span><?= $reputation['five_star_count'] ?> five-star review<?= $reputation['five_star_count']===1?'':'s' ?></span></div><?php endif; ?></div>
        <?php if($reputation['recent']): ?><div class="profile-review-grid mt-5"><?php foreach($reputation['recent'] as $review): ?><article><div><span><?= str_repeat('★',(int)$review['rating']) ?></span><small><?= e((new DateTimeImmutable($review['created_at']))->format('M j')) ?></small></div><p>“<?= e($review['feedback']) ?>”</p><small><?= e($review['title']) ?> · <?= e($review['first_name'].' '.$review['last_name']) ?></small></article><?php endforeach; ?></div><?php else: ?><div class="rounded-2xl p-5 mt-5 text-sm text-[var(--muted)]" style="background:var(--paper)">Verified reviews appear after completed study sessions.</div><?php endif; ?>
      </section>
    </div>
  </main>
</div>
</body>
</html>
