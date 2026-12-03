<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/growth_model.php';
$user = require_login();
$active = 'planner';
$pageTitle = 'Study Planner';
$pageSubtitle = 'Turn deadlines into a clear, realistic study plan.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $added = add_personal_task((int)$user['id'], clean_text($_POST['title'] ?? '', 220), clean_text($_POST['subject'] ?? '', 120), $_POST['due_at'] ?? null, $_POST['priority'] ?? 'medium', (int)($_POST['estimated_minutes'] ?? 25));
        set_flash($added ? 'success' : 'error', $added ? 'Task added to your study plan.' : 'Add a task title and a valid deadline.');
    } elseif ($action === 'toggle') {
        toggle_personal_task((int)($_POST['task_id'] ?? 0), (int)$user['id']);
    } elseif ($action === 'delete') {
        delete_personal_task((int)($_POST['task_id'] ?? 0), (int)$user['id']);
        set_flash('success', 'Task removed from your plan.');
    }
    redirect('planner.php');
}

$tasks = fetch_personal_tasks((int)$user['id']);
$stats = personal_task_stats((int)$user['id']);
$completion = $stats['total'] ? (int)round(($stats['completed'] / $stats['total']) * 100) : 0;
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Study Planner - StudyBuddy</title><link rel="stylesheet" href="assets/css/tailwind.css?v=20261203a"><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/css/style.css?v=20261203b"></head>
<body class="bg-[var(--paper)]"><div class="flex"><?php include 'includes/sidebar.php'; ?><main class="flex-1 px-8 py-8 max-w-[1400px]"><?php include 'includes/topbar.php'; ?>
  <section class="planner-hero card p-7 mb-6">
    <div class="planner-hero-copy"><span class="eyebrow">YOUR STUDY MAP</span><h2 class="font-display">Small tasks. Clear deadlines. Less panic.</h2><p>Plan what matters, estimate the effort, then launch a focused study block directly from any task.</p></div>
    <div class="planner-progress" style="--progress:<?= $completion ?>"><div><strong><?= $completion ?>%</strong><span>complete</span></div></div>
  </section>

  <div class="grid xl:grid-cols-[minmax(0,1fr)_360px] gap-6">
    <section class="card p-6">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-5"><div><p class="text-xs font-semibold uppercase tracking-widest text-[var(--muted)]">Your queue</p><h2 class="font-display text-xl font-bold mt-1"><?= $stats['open_tasks'] ?> task<?= $stats['open_tasks']===1?'':'s' ?> left</h2></div><div class="flex gap-2"><span class="pill" style="background:#FFF2CC"><?= $stats['due_today'] ?> due today</span><?php if($stats['overdue']): ?><span class="pill" style="background:#FFEAE6;color:var(--coral)"><?= $stats['overdue'] ?> overdue</span><?php endif; ?></div></div>
      <div class="planner-list">
        <?php if(!$tasks): ?><div class="planner-empty"><span>✓</span><h3 class="font-display">Your study plan is clear</h3><p>Add your next assignment, review topic, or exam goal.</p></div><?php endif; ?>
        <?php foreach($tasks as $task): $overdue=!$task['is_done']&&$task['due_at']&&strtotime($task['due_at'])<time(); ?>
          <article class="planner-task <?= $task['is_done']?'is-done':'' ?> priority-<?= e($task['priority']) ?>">
            <form method="POST"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><button class="planner-check" aria-label="<?= $task['is_done']?'Mark incomplete':'Mark complete' ?>"><?= $task['is_done']?'✓':'' ?></button></form>
            <div class="planner-task-copy"><div><h3><?= e($task['title']) ?></h3><span class="priority-label"><?= e(ucfirst($task['priority'])) ?></span></div><p><?php if($task['subject']): ?><span><?= e($task['subject']) ?></span><?php endif; ?><span><?= (int)$task['estimated_minutes'] ?> min focus</span><?php if($task['due_at']): ?><span class="<?= $overdue?'overdue':'' ?>"><?= $overdue?'Overdue · ':'' ?><?= e((new DateTimeImmutable($task['due_at']))->format('M j, g:i A')) ?></span><?php else: ?><span>No deadline</span><?php endif; ?></p></div>
            <?php if(!$task['is_done']): ?><a href="focus.php?task=<?= (int)$task['id'] ?>" class="task-focus-link">Focus</a><?php endif; ?>
            <form method="POST" data-confirm="Remove this task from your plan?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><button class="task-delete" aria-label="Delete <?= e($task['title']) ?>">×</button></form>
          </article>
        <?php endforeach; ?>
      </div>
    </section>

    <aside class="card p-6 h-fit planner-add-card">
      <span class="eyebrow">QUICK ADD</span><h2 class="font-display text-xl font-bold mt-2">Add a study task</h2><p class="text-sm text-[var(--muted)] mt-1 mb-5">Keep it specific enough to finish in one or two focus blocks.</p>
      <form method="POST" class="space-y-4"><?= csrf_field() ?><input type="hidden" name="action" value="add">
        <div class="field"><label for="planner-title">What needs to get done?</label><input id="planner-title" name="title" maxlength="220" required placeholder="e.g. Review binary trees"></div>
        <div class="field"><label for="planner-subject">Subject</label><input id="planner-subject" name="subject" maxlength="120" placeholder="Data Structures"></div>
        <div class="field"><label for="planner-due">Deadline</label><input id="planner-due" type="datetime-local" name="due_at"></div>
        <div class="grid grid-cols-2 gap-3"><div class="field"><label for="planner-priority">Priority</label><select id="planner-priority" name="priority"><option value="high">High</option><option value="medium" selected>Medium</option><option value="low">Low</option></select></div><div class="field"><label for="planner-minutes">Estimate</label><select id="planner-minutes" name="estimated_minutes"><option value="15">15 min</option><option value="25" selected>25 min</option><option value="50">50 min</option><option value="90">90 min</option></select></div></div>
        <button class="btn-primary w-full">Add to My Plan</button>
      </form>
    </aside>
  </div>
</main></div></body></html>
