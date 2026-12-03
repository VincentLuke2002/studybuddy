<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/availability_model.php';

$user = require_login();
$active = 'availability';
$pageTitle = 'Weekly Availability';
$pageSubtitle = 'Help StudyBuddy find classmates who are free when you are.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $count = replace_user_availability((int) $user['id'], is_array($_POST['slots'] ?? null) ? $_POST['slots'] : []);
    set_flash('success', $count ? "Saved {$count} available time slots." : 'Availability cleared.');
    redirect('availability.php');
}

$selected = array_flip(availability_keys((int) $user['id']));
$days = availability_days();
$periods = availability_periods();
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Weekly Availability - StudyBuddy</title><link rel="stylesheet" href="assets/css/tailwind.css?v=20261203a"><link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/css/style.css?v=20261203b"></head>
<body class="bg-[var(--paper)]"><div class="flex"><?php include 'includes/sidebar.php'; ?><main class="flex-1 px-8 py-8 max-w-[1000px]"><?php include 'includes/topbar.php'; ?>
<div class="card p-7">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6"><div><h2 class="font-display text-xl font-bold">When do you usually study?</h2><p class="text-sm text-[var(--muted)] mt-1">Choose general time windows. Exact schedules and private calendar details are never shared.</p></div><a href="discover.php" class="btn-ghost bg-white text-sm text-center">See Better Matches</a></div>
  <form method="POST"><?= csrf_field() ?>
    <div class="availability-grid" role="group" aria-label="Weekly availability">
      <div class="availability-corner"></div><?php foreach ($periods as $periodLabel): ?><div class="availability-heading"><?= e($periodLabel) ?></div><?php endforeach; ?>
      <?php foreach ($days as $dayNumber => $dayLabel): ?>
        <div class="availability-day"><?= e($dayLabel) ?></div>
        <?php foreach ($periods as $periodValue => $periodLabel): $key = $dayNumber . '-' . $periodValue; ?>
          <label class="availability-slot"><input type="checkbox" name="slots[]" value="<?= e($key) ?>" <?= isset($selected[$key]) ? 'checked' : '' ?>><span><span class="availability-short"><?= e(substr($periodLabel, 0, 1)) ?></span><span class="availability-full"><?= e($periodLabel) ?></span></span></label>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </div>
    <div class="flex items-center justify-between gap-4 mt-6 pt-5 border-t border-[var(--line)]"><p class="text-xs text-[var(--muted)]">You can update this whenever your class schedule changes.</p><button class="btn-dark">Save Availability</button></div>
  </form>
</div>
</main></div></body></html>
