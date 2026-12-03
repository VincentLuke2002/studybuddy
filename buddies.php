<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/collaboration_model.php';

$user = require_login();
$active = 'buddies';
$pageTitle = 'Study Buddies';
$pageSubtitle = 'Control who can message you and see trusted connections.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $otherId = (int) ($_POST['other_id'] ?? 0);
    $ok = false;
    $message = 'That Study Buddy request could not be updated.';
    if ($action === 'request') {
        $recipient = fetch_user_summary($otherId);
        $ok = request_study_buddy((int)$user['id'], $otherId);
        $message = $ok
            ? 'Study Buddy request sent to ' . full_name($recipient ?: []) . '.'
            : $message;
    } elseif (in_array($action, ['accepted','declined'], true)) {
        $ok = respond_study_buddy_request($otherId, (int)$user['id'], $action);
        $message = $ok ? ($action === 'accepted' ? 'You are now Study Buddies. Messaging is unlocked.' : 'Request declined.') : $message;
    } elseif (in_array($action, ['cancel','remove'], true)) {
        $ok = cancel_or_remove_study_buddy((int)$user['id'], $otherId);
        $message = $ok ? ($action === 'cancel' ? 'Request canceled.' : 'Study Buddy removed.') : $message;
    }
    set_flash($ok ? 'success' : 'error', $message);
    $returnTo = (string)($_POST['return_to'] ?? 'buddies.php');
    if (!preg_match('/^[a-z_]+\.php(?:\?[a-z_]+=[0-9]+)?$/', $returnTo)) $returnTo = 'buddies.php';
    redirect($returnTo);
}

$incoming = fetch_incoming_buddy_requests((int)$user['id']);
$outgoing = fetch_outgoing_buddy_requests((int)$user['id']);
$buddies = fetch_study_buddies((int)$user['id']);
$recommendations = array_values(array_filter(
    discover_buddies($user),
    static fn(array $person): bool => buddy_relationship_state((int)$user['id'], (int)$person['id']) === 'none'
));
$recommendations = array_slice($recommendations, 0, 6);
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Study Buddies - StudyBuddy</title><link rel="stylesheet" href="assets/css/tailwind.css?v=20261203a"><link rel="stylesheet" href="assets/css/style.css?v=20261203b"></head>
<body class="bg-[var(--paper)]"><div class="flex"><?php include 'includes/sidebar.php'; ?><main class="flex-1 px-8 py-8 max-w-[1100px]"><?php include 'includes/topbar.php'; ?>
<section class="buddy-privacy-banner"><span>✓</span><div><strong>Messaging with consent</strong><p>Only accepted Study Buddies can start a direct conversation. Group chats remain available to accepted session participants.</p></div><a href="discover.php">Find people</a></section>

<form method="GET" action="discover.php" class="card p-4 flex flex-col sm:flex-row gap-3 mb-8">
  <div class="field flex-1"><label for="people-search">Find another person</label><input id="people-search" name="q" placeholder="Search a name, school, course, or location"></div>
  <button class="btn-dark sm:self-end">Search people</button>
</form>

<?php if($incoming): ?><section class="mb-8"><div class="section-heading"><div><p>REQUESTS</p><h2 class="font-display">People who want to connect</h2></div><span class="nav-count nav-count-alert"><?= count($incoming) ?></span></div><div class="grid md:grid-cols-2 gap-4"><?php foreach($incoming as $person): ?><article class="card buddy-request-card"><?= avatar_html($person,'w-12 h-12 text-sm') ?><div><a href="profile.php?id=<?= (int)$person['id'] ?>"><strong><?= e(full_name($person)) ?></strong></a><p><?= (bool)$person['show_course'] ? e($person['course_strand']) : 'Course hidden' ?><?= (bool)$person['show_school'] ? ' · '.e($person['school']) : '' ?></p></div><form method="POST"><?= csrf_field() ?><input type="hidden" name="other_id" value="<?= (int)$person['id'] ?>"><button name="action" value="declined" class="btn-ghost bg-white text-xs">Decline</button><button name="action" value="accepted" class="btn-primary text-xs">Accept</button></form></article><?php endforeach; ?></div></section><?php endif; ?>

<section class="mb-8"><div class="section-heading"><div><p>YOUR CIRCLE</p><h2 class="font-display"><?= count($buddies) ?> Study Budd<?= count($buddies)===1?'y':'ies' ?></h2></div></div><?php if(!$buddies): ?><div class="card p-8 text-center"><h3 class="font-display text-lg font-bold">Your Study Buddy circle starts here</h3><p class="text-sm text-[var(--muted)] mt-2">Connect with classmates before opening a private conversation.</p><a href="discover.php" class="btn-primary inline-block mt-4">Discover Buddies</a></div><?php else: ?><div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4"><?php foreach($buddies as $person): ?><article class="card buddy-person-card"><?= avatar_html($person,'w-12 h-12 text-sm') ?><div><a href="profile.php?id=<?= (int)$person['id'] ?>"><strong><?= e(full_name($person)) ?></strong></a><p><?= (bool)$person['show_course'] ? e($person['course_strand']) : 'Course hidden' ?></p></div><div><a href="messages.php?user=<?= (int)$person['id'] ?>" class="btn-dark text-xs">Message</a><form method="POST"><?= csrf_field() ?><input type="hidden" name="other_id" value="<?= (int)$person['id'] ?>"><button name="action" value="remove" class="text-xs text-[var(--muted)] hover:underline">Remove</button></form></div></article><?php endforeach; ?></div><?php endif; ?></section>

<?php if($outgoing): ?><section><div class="section-heading"><div><p>SENT</p><h2 class="font-display">Waiting for a response</h2></div></div><div class="grid md:grid-cols-2 gap-4"><?php foreach($outgoing as $person): ?><article class="card buddy-request-card"><?= avatar_html($person,'w-10 h-10 text-xs') ?><div><a href="profile.php?id=<?= (int)$person['id'] ?>"><strong><?= e(full_name($person)) ?></strong></a><p>Request pending</p></div><form method="POST"><?= csrf_field() ?><input type="hidden" name="other_id" value="<?= (int)$person['id'] ?>"><button name="action" value="cancel" class="btn-ghost bg-white text-xs">Cancel</button></form></article><?php endforeach; ?></div></section><?php endif; ?>

<?php if($recommendations): ?><section class="mt-8"><div class="section-heading"><div><p>RECOMMENDED FOR YOU</p><h2 class="font-display">People you may study well with</h2><span class="block text-xs text-[var(--muted)] mt-1">Same course and school appear first, followed by location and shared availability.</span></div><a href="discover.php" class="btn-ghost bg-white text-xs">See everyone</a></div><div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4"><?php foreach($recommendations as $person): ?><article class="card buddy-recommendation-card"><div class="buddy-recommendation-profile"><?= avatar_html($person,'w-12 h-12 text-sm') ?><div class="buddy-recommendation-copy"><a href="profile.php?id=<?= (int)$person['id'] ?>"><strong><?= e(full_name($person)) ?></strong></a><p><?= (bool)$person['show_course'] ? e($person['course_strand']) : 'Course hidden' ?></p><small><?= (bool)$person['show_school'] ? e($person['school']) : 'School hidden' ?></small></div></div><div class="buddy-recommendation-actions"><a href="profile.php?id=<?= (int)$person['id'] ?>" class="btn-ghost bg-white text-xs">View profile</a><form method="POST"><?= csrf_field() ?><input type="hidden" name="other_id" value="<?= (int)$person['id'] ?>"><button name="action" value="request" class="btn-dark text-xs">Add Study Buddy</button></form></div></article><?php endforeach; ?></div></section><?php endif; ?>
</main></div></body></html>
