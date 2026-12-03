<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/session_model.php';

$user = require_login();
$active = 'home';
$pageTitle = 'Study Sessions';
$pageSubtitle = 'Browse what is open on campus right now.';

$filter = $_GET['filter'] ?? 'all';
$allowedFilters = ['all', 'open', 'free', 'near', 'week'];
if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

$query = trim($_GET['q'] ?? '');
$sortOptions = [
    'soonest' => 'Soonest',
    'newest' => 'Newest',
    'popular' => 'Most joined',
    'cost' => 'Lowest cost',
];
$sort = $_GET['sort'] ?? 'soonest';
if (!isset($sortOptions[$sort])) {
    $sort = 'soonest';
}

$page=max(1,(int)($_GET['page']??1));
$perPage=18;
$sessions = fetch_sessions($filter, $query, $user, $sort, $perPage+1, ($page-1)*$perPage);
$hasMore=count($sessions)>$perPage;
if($hasMore) array_pop($sessions);
$savedSessionIds = [];
$stmt = db()->prepare('SELECT session_id FROM saved_sessions WHERE user_id=?');
$stmt->execute([(int)$user['id']]);
foreach ($stmt->fetchAll() as $savedRow) $savedSessionIds[(int)$savedRow['session_id']] = true;

$featuredSession = null;
foreach ($sessions as $candidateSession) {
    if (!is_session_past($candidateSession)) {
        $featuredSession = $candidateSession;
        break;
    }
}
if (!$featuredSession && $sessions) {
    $featuredSession = $sessions[0];
}
$visibleSubjectCount = count(array_unique(array_filter(array_column($sessions, 'subject'))));

function filter_url(string $filter, string $query, string $sort): string
{
    $params = ['filter' => $filter, 'sort' => $sort];
    if ($query !== '') {
        $params['q'] = $query;
    }
    return 'home.php?' . http_build_query($params);
}

function filter_class(string $name, string $activeFilter): string
{
    if ($name === $activeFilter) {
        return 'pill text-white';
    }

    return 'pill bg-white border border-[var(--line)] text-[var(--ink)]';
}

function page_url(int $page,string $filter,string $query,string $sort): string
{
    $params=['filter'=>$filter,'sort'=>$sort,'page'=>$page];
    if($query!=='')$params['q']=$query;
    return 'home.php?'.http_build_query($params);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Home - StudyBuddy Finder</title>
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

    <section class="study-hero mb-8" aria-labelledby="study-hero-title">
      <div class="study-hero-copy">
        <span class="study-hero-kicker"><i></i> Your campus study network</span>
        <h2 id="study-hero-title" class="font-display">Make progress feel <span>less lonely.</span></h2>
        <p>Match with classmates, build a focused crew, and turn the next deadline into a shared win.</p>
        <div class="study-hero-actions">
          <a href="create_session.php" class="btn-primary">Create a session <span aria-hidden="true">→</span></a>
          <a href="discover.php" class="btn-ghost">Find study buddies</a>
        </div>
        <div class="study-hero-stats" aria-label="Current session overview">
          <span><strong><?= count($sessions) ?></strong> matches on this page</span>
          <span><strong><?= $visibleSubjectCount ?></strong> subjects</span>
          <span><b></b> Campus activity live</span>
        </div>
      </div>

      <div class="study-hero-visual" aria-hidden="true">
        <span class="hero-scribble">study together!</span>
        <div class="hero-paper hero-paper-back"></div>
        <div class="hero-paper hero-paper-main">
          <span class="hero-tape"></span>
          <?php if ($featuredSession): ?>
            <small><?= e($featuredSession['subject']) ?></small>
            <h3 class="font-display"><?= e($featuredSession['title']) ?></h3>
            <p><?= e($featuredSession['location']) ?> · <?= e(format_session_date($featuredSession['session_date'])) ?></p>
            <div><span><?= e(spots_label($featuredSession)) ?> joined</span><strong><?= e(format_expenses($featuredSession['estimated_expenses'])) ?></strong></div>
          <?php else: ?>
            <small>Your next session</small>
            <h3 class="font-display">Start a study crew</h3>
            <p>Pick a subject and invite classmates.</p>
            <div><span>Open now</span><strong>Free</strong></div>
          <?php endif; ?>
        </div>
        <span class="hero-star hero-star-one">✦</span>
        <span class="hero-star hero-star-two">✦</span>
      </div>
    </section>

    <div class="flex flex-wrap items-center gap-2 mb-7">
      <a href="<?= e(filter_url('all', $query, $sort)) ?>" class="<?= filter_class('all', $filter) ?>" style="<?= $filter === 'all' ? 'background:var(--ink)' : '' ?>">All</a>
      <a href="<?= e(filter_url('open', $query, $sort)) ?>" class="<?= filter_class('open', $filter) ?>" style="<?= $filter === 'open' ? 'background:var(--ink)' : '' ?>">Open now</a>
      <a href="<?= e(filter_url('free', $query, $sort)) ?>" class="<?= filter_class('free', $filter) ?>" style="<?= $filter === 'free' ? 'background:var(--ink)' : '' ?>">Free</a>
      <a href="<?= e(filter_url('near', $query, $sort)) ?>" class="<?= filter_class('near', $filter) ?>" style="<?= $filter === 'near' ? 'background:var(--ink)' : '' ?>">Near me</a>
      <a href="<?= e(filter_url('week', $query, $sort)) ?>" class="<?= filter_class('week', $filter) ?>" style="<?= $filter === 'week' ? 'background:var(--ink)' : '' ?>">This week</a>
      <form action="home.php" method="GET" class="ml-auto flex items-center gap-2 text-sm text-[var(--muted)]">
        <input type="hidden" name="filter" value="<?= e($filter) ?>">
        <?php if ($query !== ''): ?>
          <input type="hidden" name="q" value="<?= e($query) ?>">
        <?php endif; ?>
        <label for="sort" class="whitespace-nowrap">Sort by</label>
        <div class="relative flex items-center">
          <select id="sort" name="sort" class="appearance-none bg-transparent pr-5 font-semibold text-[var(--ink)] outline-none cursor-pointer" onchange="this.form.submit()">
            <?php foreach ($sortOptions as $value => $label): ?>
              <option value="<?= e($value) ?>" <?= selected_attr($sort, $value) ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
          <svg class="pointer-events-none absolute right-0" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#83808F" stroke-width="2.5"><path d="M6 9l6 6 6-6"/></svg>
        </div>
      </form>
    </div>

    <?php if ($query !== ''): ?>
      <p class="text-sm text-[var(--muted)] mb-5">Search results for <span class="font-semibold text-[var(--ink)]"><?= e($query) ?></span></p>
    <?php endif; ?>

    <?php if (!$sessions): ?>
      <div class="card p-10 text-center">
        <h2 class="font-display text-xl font-bold mb-2">No sessions found</h2>
        <p class="text-sm text-[var(--muted)] mb-6">Try a different search or host the session your classmates need.</p>
        <a href="create_session.php" class="btn-primary inline-block">Create Session</a>
      </div>
    <?php else: ?>
      <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-5">
        <?php foreach ($sessions as $session): ?>
          <?php
            $tab = session_tab($session['subject']);
            $full = is_session_full($session);
            $past = is_session_past($session);
            $approvalMode = ($session['join_mode'] ?? 'open') === 'approval';
            $statusLabel = $past ? 'Ended' : ($full ? 'Full' : ($approvalMode ? 'Request to join' : 'Open'));
            $statusStyle = $past
                ? 'background:#F0EEF5; color:var(--muted)'
                : ($full ? 'background:#FFEAE6; color:var(--coral)' : ($approvalMode ? 'background:#F0EEFF;color:var(--violet)' : 'background:#EFFFD1; color:var(--lime-deep)'));
          ?>
          <div class="session-card p-5">
            <div class="tab tab-<?= e($tab) ?>"></div>
            <div class="flex items-start justify-between mt-2">
              <p class="text-xs font-semibold" style="color:<?= e(tab_text_color($tab)) ?>"><?= e($session['subject']) ?></p>
              <span class="pill" style="<?= e($statusStyle) ?>"><?= e($statusLabel) ?></span>
            </div>
            <h3 class="font-display font-bold text-[17px] mt-1 leading-snug"><?= e($session['title']) ?></h3>
            <p class="text-xs text-[var(--muted)] mt-1">Hosted by <a class="hover:underline" href="profile.php?id=<?= (int) $session['host_id'] ?>"><?= e($session['host_first_name'] . ' ' . $session['host_last_name']) ?></a> - <?= e($session['course_strand']) ?></p>

            <div class="mt-4 flex flex-col gap-1.5 text-xs text-[var(--muted)]">
              <span class="flex items-center gap-1.5">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#83808F" stroke-width="2"><path d="M21 10c0 7-9 12-9 12s-9-5-9-12a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                <?= e($session['location']) ?>
              </span>
              <span class="flex items-center gap-1.5">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#83808F" stroke-width="2"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M3 9h18M8 3v3M16 3v3"/></svg>
                <?= e(format_session_date($session['session_date'])) ?> - <?= e(format_time_value($session['start_time'])) ?>
              </span>
            </div>

            <div class="flex items-center justify-between mt-5 pt-4 border-t border-[var(--line)]">
              <span class="font-mono-data text-xs text-[var(--muted)]"><?= e(spots_label($session)) ?> joined - <?= e(format_expenses($session['estimated_expenses'])) ?></span>
              <div class="flex items-center gap-2">
                <form action="saved.php" method="POST"><?= csrf_field() ?><input type="hidden" name="session_id" value="<?= (int)$session['id'] ?>"><input type="hidden" name="saved" value="<?= isset($savedSessionIds[(int)$session['id']])?'0':'1' ?>"><input type="hidden" name="return_to" value="<?= e($_SERVER['REQUEST_URI']??'home.php') ?>"><button class="btn-ghost bg-white text-xs !py-2 !px-3" title="<?= isset($savedSessionIds[(int)$session['id']])?'Remove from saved':'Save for later' ?>"><?= isset($savedSessionIds[(int)$session['id']])?'Saved ✓':'Save' ?></button></form>
                <a href="session_details.php?id=<?= (int) $session['id'] ?>" class="btn-dark text-xs !py-2 !px-4">View</a>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if($page>1||$hasMore): ?><nav class="flex justify-center items-center gap-3 mt-8" aria-label="Session pages"><?php if($page>1): ?><a class="btn-ghost bg-white" href="<?= e(page_url($page-1,$filter,$query,$sort)) ?>">Previous</a><?php endif; ?><span class="text-sm text-[var(--muted)]">Page <?= $page ?></span><?php if($hasMore): ?><a class="btn-dark" href="<?= e(page_url($page+1,$filter,$query,$sort)) ?>">Next</a><?php endif; ?></nav><?php endif; ?>
    <?php endif; ?>
  </main>
</div>
</body>
</html>
