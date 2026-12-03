<?php
// Expects $active to be set by the including page, e.g. $active = 'home';
if (!function_exists('e')) {
    require_once __DIR__ . '/helpers.php';
}

if (!isset($active)) { $active = ''; }
function nav_attributes($name, $active) {
    return 'class="sb-link ' . ($name === $active ? 'active' : '') . '"'
        . ($name === $active ? ' aria-current="page"' : '');
}
$navigationGroups = [
    'sessions' => ['label' => 'Study sessions', 'pages' => ['home', 'my_sessions', 'saved', 'create_session']],
    'planning' => ['label' => 'Plan & focus', 'pages' => ['planner', 'calendar', 'focus', 'availability']],
    'connect' => ['label' => 'Connect', 'pages' => ['discover', 'buddies', 'invitations', 'messages']],
    'account' => ['label' => 'Account', 'pages' => ['profile', 'settings']],
];
$navigationGroup = 'sessions';
foreach ($navigationGroups as $key => $group) {
    if (in_array($active, $group['pages'], true)) $navigationGroup = $key;
}
$navigationSection = $navigationGroups[$navigationGroup]['label'];
$navInvitationCount = 0;
$navMessageCount = 0;
$navSavedCount = 0;
$navHostedRequestCount = 0;
$navPlannerCount = 0;
$navBuddyRequestCount = 0;
$navUser = function_exists('current_user') ? current_user() : null;
if ($navUser) {
    $stmt = db()->prepare("SELECT COUNT(*) FROM session_invitations WHERE invitee_id=? AND status='pending'");
    $stmt->execute([(int) $navUser['id']]);
    $navInvitationCount = (int) $stmt->fetchColumn();
    $stmt = db()->prepare("SELECT COUNT(*) FROM direct_messages dm INNER JOIN study_buddy_relationships br ON br.user_one_id=LEAST(dm.sender_id,dm.recipient_id) AND br.user_two_id=GREATEST(dm.sender_id,dm.recipient_id) AND br.status='accepted' WHERE dm.recipient_id=? AND dm.read_at IS NULL");
    $stmt->execute([(int) $navUser['id']]);
    $navMessageCount = (int) $stmt->fetchColumn();
    $stmt = db()->prepare('SELECT COUNT(*) FROM session_messages sm INNER JOIN session_participants sp ON sp.session_id=sm.session_id AND sp.user_id=? LEFT JOIN session_message_reads sr ON sr.session_id=sm.session_id AND sr.user_id=? WHERE sm.sender_id<>? AND sm.id>COALESCE(sr.last_read_message_id,0)');
    $stmt->execute([(int)$navUser['id'],(int)$navUser['id'],(int)$navUser['id']]);
    $navMessageCount += (int)$stmt->fetchColumn();
    $stmt = db()->prepare('SELECT COUNT(*) FROM saved_sessions WHERE user_id=?');
    $stmt->execute([(int) $navUser['id']]);
    $navSavedCount = (int) $stmt->fetchColumn();
    $stmt = db()->prepare("SELECT COUNT(*) FROM session_join_requests r INNER JOIN study_sessions s ON s.id=r.session_id WHERE s.host_id=? AND r.status='pending'");
    $stmt->execute([(int)$navUser['id']]);
    $navHostedRequestCount = (int)$stmt->fetchColumn();
    $stmt = db()->prepare('SELECT COUNT(*) FROM personal_study_tasks WHERE user_id=? AND is_done=0');
    $stmt->execute([(int)$navUser['id']]);
    $navPlannerCount = (int)$stmt->fetchColumn();
    $stmt = db()->prepare("SELECT COUNT(*) FROM study_buddy_relationships WHERE status='pending' AND requested_by<>? AND (user_one_id=? OR user_two_id=?)");
    $stmt->execute([(int)$navUser['id'],(int)$navUser['id'],(int)$navUser['id']]);
    $navBuddyRequestCount = (int)$stmt->fetchColumn();
}
$navigationCounts = [
    'sessions' => $navHostedRequestCount,
    'planning' => $navPlannerCount,
    'connect' => $navInvitationCount + $navBuddyRequestCount + $navMessageCount,
];
?>
<div id="page-progress" aria-hidden="true"></div>
<button type="button" id="mobile-nav-button" class="mobile-nav-button" aria-controls="studybuddy-sidebar" aria-expanded="false" aria-label="Open navigation">
  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
</button>
<div id="mobile-nav-overlay" class="mobile-nav-overlay" hidden></div>
<aside id="studybuddy-sidebar" class="sb-nav w-[240px] shrink-0 flex flex-col py-6 px-4" aria-label="Main navigation">
  <div class="sidebar-content">
    <a href="home.php" class="sidebar-brand flex items-center gap-2 px-2 mb-9">
      <span class="sidebar-brand-mark w-8 h-8 rounded-lg flex items-center justify-center" style="background:var(--lime)">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#14151A" stroke-width="2.4" stroke-linecap="round"><path d="M4 6h16M4 12h10M4 18h16"/></svg>
      </span>
      <span class="font-display text-white text-[17px] font-bold tracking-tight">StudyBuddy</span>
    </a>

    <nav class="sidebar-links flex flex-col gap-1" aria-label="StudyBuddy pages">
      <a href="home.php" <?= nav_attributes('home', $active) ?>>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11l9-7 9 7"/><path d="M5 10v9a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1v-9"/></svg>
        Home
      </a>
      <details class="sidebar-section" data-nav-group="sessions" <?= $navigationGroup === 'sessions' ? 'open' : '' ?>>
        <summary><span>Study sessions</span><?php if ($navigationCounts['sessions']): ?><span class="nav-count nav-count-alert"><?= $navigationCounts['sessions'] ?></span><?php endif; ?></summary>
      <a href="my_sessions.php" <?= nav_attributes('my_sessions', $active) ?>>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M3 9h18M8 3v3M16 3v3"/></svg>
        <span class="flex-1">My Sessions</span>
        <?php if($navHostedRequestCount): ?><span class="nav-count nav-count-alert"><?= $navHostedRequestCount ?></span><?php endif; ?>
      </a>
      <a href="saved.php" <?= nav_attributes('saved', $active) ?>>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M6 3h12v18l-6-4-6 4z"/></svg>
        <span class="flex-1">Saved</span>
        <?php if ($navSavedCount): ?><span class="nav-count"><?= $navSavedCount ?></span><?php endif; ?>
      </a>
      <a href="create_session.php" <?= nav_attributes('create_session', $active) ?>>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>
        Create Session
      </a>
      </details>
      <details class="sidebar-section" data-nav-group="planning" <?= $navigationGroup === 'planning' ? 'open' : '' ?>>
        <summary><span>Plan & focus</span><?php if ($navigationCounts['planning']): ?><span class="nav-count"><?= $navigationCounts['planning'] ?></span><?php endif; ?></summary>
      <a href="planner.php" <?= nav_attributes('planner', $active) ?>>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5h11M9 12h11M9 19h11"/><path d="M4 5l1 1 2-2M4 12l1 1 2-2M4 19l1 1 2-2"/></svg>
        <span class="flex-1">Study Planner</span>
        <?php if($navPlannerCount): ?><span class="nav-count"><?= $navPlannerCount ?></span><?php endif; ?>
      </a>
      <a href="calendar.php" <?= nav_attributes('calendar', $active) ?>>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M3 9h18M8 3v3M16 3v3"/><path d="M8 13h3v3H8z"/></svg>
        My Calendar
      </a>
      <a href="focus.php" <?= nav_attributes('focus', $active) ?>>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8"/><path d="M12 8v4l3 2M9 2h6"/></svg>
        Focus Room
      </a>
      <a href="availability.php" <?= nav_attributes('availability', $active) ?>>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke-width="2"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M3 9h18M8 3v3M16 3v3M8 13h2M14 13h2M8 17h2"/></svg>
        Availability
      </a>
      </details>
      <details class="sidebar-section" data-nav-group="connect" <?= $navigationGroup === 'connect' ? 'open' : '' ?>>
        <summary><span>Connect</span><?php if ($navigationCounts['connect']): ?><span class="nav-count nav-count-alert"><?= $navigationCounts['connect'] ?></span><?php endif; ?></summary>
      <a href="discover.php" <?= nav_attributes('discover', $active) ?>>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke-width="2"><circle cx="8" cy="8" r="3"/><circle cx="17" cy="9" r="2.5"/><path d="M2 20c0-4 2.5-7 6-7s6 3 6 7M14 14c4 0 7 2 7 6"/></svg>
        Discover Buddies
      </a>
      <a href="buddies.php" <?= nav_attributes('buddies', $active) ?>>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m17 11 2 2 4-4"/></svg>
        <span class="flex-1">Study Buddies</span>
        <?php if($navBuddyRequestCount): ?><span class="nav-count nav-count-alert"><?= $navBuddyRequestCount ?></span><?php endif; ?>
      </a>
      <a href="invitations.php" <?= nav_attributes('invitations', $active) ?>>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M4 5h16v14H4zM4 7l8 6 8-6"/></svg>
        <span class="flex-1">Invitations</span>
        <?php if ($navInvitationCount): ?><span class="nav-count nav-count-alert"><?= $navInvitationCount ?></span><?php endif; ?>
      </a>
      <a href="messages.php" <?= nav_attributes('messages', $active) ?>>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M4 4h16v13H8l-4 4z"/></svg>
        <span class="flex-1">Messages</span>
        <?php if ($navMessageCount): ?><span class="nav-count nav-count-alert"><?= $navMessageCount ?></span><?php endif; ?>
      </a>
      </details>
      <details class="sidebar-section" data-nav-group="account" <?= $navigationGroup === 'account' ? 'open' : '' ?>>
        <summary>Account</summary>
      <a href="profile.php" <?= nav_attributes('profile', $active) ?>>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/></svg>
        Profile
      </a>
      <a href="settings.php" <?= nav_attributes('settings', $active) ?>>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1-2.8 2.8-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.6v.2h-4V21a1.7 1.7 0 0 0-1-1.6 1.7 1.7 0 0 0-1.9.3l-.1.1L4.2 17l.1-.1a1.7 1.7 0 0 0 .3-1.9A1.7 1.7 0 0 0 3 14H2.8v-4H3a1.7 1.7 0 0 0 1.6-1 1.7 1.7 0 0 0-.3-1.9L4.2 7 7 4.2l.1.1A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-1.6v-.2h4V3a1.7 1.7 0 0 0 1 1.6 1.7 1.7 0 0 0 1.9-.3l.1-.1L19.8 7l-.1.1a1.7 1.7 0 0 0-.3 1.9 1.7 1.7 0 0 0 1.6 1h.2v4H21a1.7 1.7 0 0 0-1.6 1z"/></svg>
        Settings
      </a>
      </details>
    </nav>
  </div>

  <div class="sidebar-footer flex flex-col gap-1">
    <div class="sidebar-promo rounded-2xl p-4 mb-2" style="background:var(--ink-soft)">
      <p class="text-white text-sm font-semibold mb-1">Find your next study buddy</p>
      <p class="text-[#B7B5C2] text-xs leading-relaxed mb-3">Browse open sessions happening on campus this week.</p>
      <a href="home.php" class="btn-primary block text-center text-xs !py-2">Browse Sessions</a>
    </div>
    <form action="logout.php" method="POST">
      <?= csrf_field() ?>
    <button type="submit" class="sb-link w-full">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5M21 12H9"/></svg>
      Logout
    </button>
    </form>
  </div>
</aside>
<?php include __DIR__ . '/legal.php'; ?>
<script src="assets/js/app.js?v=20261203a" defer></script>
