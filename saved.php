<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/session_model.php';
$user = require_login();
$active = 'saved';
$pageTitle = 'Saved Sessions';
$pageSubtitle = 'Keep interesting study plans close without joining yet.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $sessionId = (int) ($_POST['session_id'] ?? 0);
    $saved = ($_POST['saved'] ?? '1') === '1';
    if (set_session_saved($sessionId, (int) $user['id'], $saved)) {
        set_flash('success', $saved ? 'Session saved.' : 'Session removed from saved.');
    }
    redirect(safe_return_path($_POST['return_to'] ?? 'saved.php', 'saved.php'));
}

$sessions = fetch_saved_sessions((int) $user['id']);
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Saved Sessions - StudyBuddy</title><link rel="stylesheet" href="assets/css/tailwind.css?v=20261203a"><link rel="stylesheet" href="assets/css/style.css?v=20261203b"></head><body class="bg-[var(--paper)]"><div class="flex"><?php include 'includes/sidebar.php'; ?><main class="flex-1 px-8 py-8 max-w-[1200px]"><?php include 'includes/topbar.php'; ?>
<?php if (!$sessions): ?><div class="card p-10 text-center"><h2 class="font-display text-xl font-bold">Nothing saved yet</h2><p class="text-sm text-[var(--muted)] mt-2 mb-6">Save sessions while browsing and return to them here.</p><a href="home.php" class="btn-primary inline-block">Browse Sessions</a></div><?php else: ?><div class="grid md:grid-cols-2 xl:grid-cols-3 gap-5"><?php foreach ($sessions as $session): $tab=session_tab($session['subject']); ?><article class="session-card p-5"><div class="tab tab-<?= e($tab) ?>"></div><p class="text-xs font-semibold mt-2" style="color:<?= e(tab_text_color($tab)) ?>"><?= e($session['subject']) ?></p><h2 class="font-display font-bold text-[17px] mt-1"><?= e($session['title']) ?></h2><p class="text-xs text-[var(--muted)] mt-2"><?= e(format_long_session_date($session['session_date'])) ?> · <?= e(format_time_value($session['start_time'])) ?></p><p class="text-xs text-[var(--muted)] mt-1"><?= e($session['location']) ?></p><div class="flex gap-2 mt-5 pt-4 border-t border-[var(--line)]"><a href="session_details.php?id=<?= (int)$session['id'] ?>" class="btn-dark text-xs flex-1 text-center">View</a><form method="POST"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="session_id" value="<?= (int)$session['id'] ?>"><input type="hidden" name="saved" value="0"><input type="hidden" name="return_to" value="saved.php"><button class="btn-ghost bg-white text-xs">Remove</button></form></div></article><?php endforeach; ?></div><?php endif; ?>
</main></div></body></html>
