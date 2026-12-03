<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/collaboration_model.php';

$user = require_login();
$active = 'settings';
$pageTitle = 'Settings';
$pageSubtitle = 'Control your privacy, communication, and account preferences.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'save';

    if ($action === 'unblock') {
        $targetId = (int)($_POST['target_user_id'] ?? 0);
        $ok = $targetId > 0 && set_user_blocked((int)$user['id'], $targetId, false);
        set_flash($ok ? 'success' : 'error', $ok ? 'User unblocked.' : 'That user could not be unblocked.');
        redirect('settings.php#blocked-users');
    }

    $profileVisibility = in_array($_POST['profile_visibility'] ?? '', ['public','buddies'], true) ? $_POST['profile_visibility'] : 'public';
    $messagePrivacy = in_array($_POST['message_privacy'] ?? '', ['buddies','nobody'], true) ? $_POST['message_privacy'] : 'buddies';
    $groupInvitePrivacy = in_array($_POST['group_invite_privacy'] ?? '', ['everyone','buddies','nobody'], true) ? $_POST['group_invite_privacy'] : 'everyone';
    $checkbox = static fn(string $name): int => isset($_POST[$name]) ? 1 : 0;

    $settings = [
        'is_discoverable' => $checkbox('is_discoverable'),
        'show_online_status' => $checkbox('show_online_status'),
        'show_school' => $checkbox('show_school'),
        'show_course' => $checkbox('show_course'),
        'show_location' => $checkbox('show_location'),
        'show_availability' => $checkbox('show_availability'),
        'notify_buddy_requests' => $checkbox('notify_buddy_requests'),
        'notify_session_invites' => $checkbox('notify_session_invites'),
        'notify_mentions' => $checkbox('notify_mentions'),
    ];

    $stmt = db()->prepare("UPDATE users SET profile_visibility=?,message_privacy=?,group_invite_privacy=?,is_discoverable=?,show_online_status=?,show_school=?,show_course=?,show_location=?,show_availability=?,notify_buddy_requests=?,notify_session_invites=?,notify_mentions=?,last_seen_at=IF(?=1,last_seen_at,NULL) WHERE id=?");
    $stmt->execute([
        $profileVisibility, $messagePrivacy, $groupInvitePrivacy,
        $settings['is_discoverable'], $settings['show_online_status'],
        $settings['show_school'], $settings['show_course'], $settings['show_location'], $settings['show_availability'],
        $settings['notify_buddy_requests'], $settings['notify_session_invites'], $settings['notify_mentions'],
        $settings['show_online_status'], (int)$user['id'],
    ]);
    unset($_SESSION['presence_updated_at']);
    set_flash('success', 'Settings saved. Your privacy choices are active now.');
    redirect('settings.php');
}

$user = db()->query('SELECT * FROM users WHERE id=' . (int)$user['id'])->fetch();
$blockedStmt = db()->prepare('SELECT u.id,u.first_name,u.last_name,u.course_strand,u.avatar_path FROM user_blocks b INNER JOIN users u ON u.id=b.blocked_id WHERE b.blocker_id=? ORDER BY u.first_name,u.last_name');
$blockedStmt->execute([(int)$user['id']]);
$blockedUsers = $blockedStmt->fetchAll();
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Settings - StudyBuddy</title><link rel="stylesheet" href="assets/css/tailwind.css?v=20261203a"><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/css/style.css?v=20261203b"></head>
<body class="bg-[var(--paper)]"><div class="flex"><?php include 'includes/sidebar.php'; ?><main class="flex-1 px-8 py-8 max-w-[1050px]"><?php include 'includes/topbar.php'; ?>

<form method="POST" class="grid lg:grid-cols-[220px_1fr] gap-6 items-start"><?= csrf_field() ?><input type="hidden" name="action" value="save">
  <nav class="card p-3 lg:sticky lg:top-6" aria-label="Settings sections">
    <a href="#privacy" class="block rounded-xl px-3 py-2.5 text-sm font-semibold hover:bg-[var(--paper)]">Privacy</a>
    <a href="#communication" class="block rounded-xl px-3 py-2.5 text-sm font-semibold hover:bg-[var(--paper)]">Communication</a>
    <a href="#profile-details" class="block rounded-xl px-3 py-2.5 text-sm font-semibold hover:bg-[var(--paper)]">Profile details</a>
    <a href="#notifications" class="block rounded-xl px-3 py-2.5 text-sm font-semibold hover:bg-[var(--paper)]">Notifications</a>
    <a href="#account" class="block rounded-xl px-3 py-2.5 text-sm font-semibold hover:bg-[var(--paper)]">Account & safety</a>
  </nav>

  <div class="space-y-6">
    <section id="privacy" class="card p-7 scroll-mt-6"><p class="text-xs font-semibold tracking-widest text-[var(--muted)]">PRIVACY</p><h2 class="font-display text-xl font-bold mt-1">Control how people find you</h2>
      <div class="grid md:grid-cols-2 gap-5 mt-6"><div class="field"><label for="profile_visibility">Who can view my full profile?</label><select id="profile_visibility" name="profile_visibility"><option value="public" <?= selected_attr($user['profile_visibility'],'public') ?>>All verified users</option><option value="buddies" <?= selected_attr($user['profile_visibility'],'buddies') ?>>Accepted Study Buddies only</option></select></div>
      <label class="rounded-2xl border border-[var(--line)] p-4 flex gap-3"><input type="checkbox" name="is_discoverable" value="1" class="mt-1 accent-[var(--lime-deep)]" <?= checked_attr((bool)$user['is_discoverable']) ?>><span><strong class="block text-sm">Appear in Buddy Discovery</strong><small class="text-[var(--muted)]">Allow verified users to find and add you.</small></span></label>
      <label class="rounded-2xl border border-[var(--line)] p-4 flex gap-3 md:col-span-2"><input type="checkbox" name="show_online_status" value="1" class="mt-1 accent-[var(--lime-deep)]" <?= checked_attr((bool)$user['show_online_status']) ?>><span><strong class="block text-sm">Show when I’m online</strong><small class="text-[var(--muted)]">Friends see “Active now” while StudyBuddy is open. When disabled, they see “Activity hidden.”</small></span></label></div>
    </section>

    <section id="communication" class="card p-7 scroll-mt-6"><p class="text-xs font-semibold tracking-widest text-[var(--muted)]">COMMUNICATION</p><h2 class="font-display text-xl font-bold mt-1">Choose who can contact you</h2><div class="grid md:grid-cols-2 gap-5 mt-6">
      <div class="field"><label for="message_privacy">Who can direct-message me?</label><select id="message_privacy" name="message_privacy"><option value="buddies" <?= selected_attr($user['message_privacy'],'buddies') ?>>Accepted Study Buddies</option><option value="nobody" <?= selected_attr($user['message_privacy'],'nobody') ?>>Nobody</option></select><p class="text-xs text-[var(--muted)] mt-2">Messages always require accepted Study Buddy status.</p></div>
      <div class="field"><label for="group_invite_privacy">Who can invite me to study groups?</label><select id="group_invite_privacy" name="group_invite_privacy"><option value="everyone" <?= selected_attr($user['group_invite_privacy'],'everyone') ?>>All verified users</option><option value="buddies" <?= selected_attr($user['group_invite_privacy'],'buddies') ?>>Study Buddies only</option><option value="nobody" <?= selected_attr($user['group_invite_privacy'],'nobody') ?>>Nobody</option></select></div>
    </div></section>

    <section id="profile-details" class="card p-7 scroll-mt-6"><p class="text-xs font-semibold tracking-widest text-[var(--muted)]">PROFILE DETAILS</p><h2 class="font-display text-xl font-bold mt-1">Information other people can see</h2><div class="grid sm:grid-cols-2 gap-3 mt-6">
      <?php foreach(['show_school'=>'School','show_course'=>'Course and year level','show_location'=>'General location','show_availability'=>'Weekly availability'] as $name=>$label): ?><label class="rounded-2xl border border-[var(--line)] p-4 flex items-center gap-3"><input type="checkbox" name="<?= e($name) ?>" value="1" class="accent-[var(--lime-deep)]" <?= checked_attr((bool)$user[$name]) ?>><span class="text-sm font-semibold"><?= e($label) ?></span></label><?php endforeach; ?>
    </div></section>

    <section id="notifications" class="card p-7 scroll-mt-6"><p class="text-xs font-semibold tracking-widest text-[var(--muted)]">NOTIFICATIONS</p><h2 class="font-display text-xl font-bold mt-1">Notify me about</h2><div class="grid sm:grid-cols-3 gap-3 mt-6">
      <?php foreach(['notify_buddy_requests'=>'Buddy requests','notify_session_invites'=>'Session invitations','notify_mentions'=>'Group mentions'] as $name=>$label): ?><label class="rounded-2xl border border-[var(--line)] p-4 flex items-center gap-3"><input type="checkbox" name="<?= e($name) ?>" value="1" class="accent-[var(--lime-deep)]" <?= checked_attr((bool)$user[$name]) ?>><span class="text-sm font-semibold"><?= e($label) ?></span></label><?php endforeach; ?>
    </div></section>

    <section id="account" class="card p-7 scroll-mt-6"><p class="text-xs font-semibold tracking-widest text-[var(--muted)]">ACCOUNT & SAFETY</p><h2 class="font-display text-xl font-bold mt-1">Secure your account</h2><div class="mt-6 flex flex-wrap gap-3"><a href="change_password.php" class="btn-ghost bg-white">Change password</a><a href="profile.php" class="btn-ghost bg-white">View profile</a></div><p class="text-xs text-[var(--muted)] mt-3">Signed in as <?= e($user['email']) ?></p>
      <div id="blocked-users" class="mt-7 pt-6 border-t border-[var(--line)]"><h3 class="font-display font-bold">Blocked users</h3><?php if(!$blockedUsers): ?><p class="text-sm text-[var(--muted)] mt-2">You have not blocked anyone.</p><?php else: ?><div class="space-y-2 mt-3"><?php foreach($blockedUsers as $blocked): ?><div class="flex items-center gap-3 rounded-xl bg-[var(--paper)] p-3"><?= avatar_html($blocked,'w-9 h-9 text-xs') ?><span class="flex-1"><strong class="block text-sm"><?= e(full_name($blocked)) ?></strong><small class="text-[var(--muted)]"><?= e($blocked['course_strand']) ?></small></span><button form="unblock-<?= (int)$blocked['id'] ?>" class="btn-ghost bg-white text-xs">Unblock</button></div><?php endforeach; ?></div><?php endif; ?></div>
    </section>
    <div class="sticky bottom-4 card p-4 flex items-center justify-between gap-4 shadow-lg"><span class="text-sm text-[var(--muted)]">Changes apply immediately.</span><button class="btn-primary">Save Settings</button></div>
  </div>
</form>
<?php foreach($blockedUsers as $blocked): ?><form id="unblock-<?= (int)$blocked['id'] ?>" method="POST" class="hidden"><?= csrf_field() ?><input type="hidden" name="action" value="unblock"><input type="hidden" name="target_user_id" value="<?= (int)$blocked['id'] ?>"></form><?php endforeach; ?>
</main></div></body></html>
