<?php
if (!function_exists('current_user')) {
    require_once __DIR__ . '/auth.php';
}

if (!isset($pageTitle)) { $pageTitle = 'Dashboard'; }
if (!isset($pageSubtitle)) { $pageSubtitle = ''; }

$topbarUser = current_user();
$searchQuery = $_GET['q'] ?? '';
$topbarNotifications = [];
$unreadNotifications = 0;
$profileCompletion = 0;

if ($topbarUser) {
    require_once __DIR__ . '/notification_model.php';
    require_once __DIR__ . '/session_tools_model.php';
    process_due_session_reminders((int) $topbarUser['id']);
    $topbarNotifications = fetch_notifications((int) $topbarUser['id']);
    $unreadNotifications = unread_notifications_count((int) $topbarUser['id']);
    $profileSignals = ['first_name', 'last_name', 'school', 'course_strand', 'year_level', 'location', 'bio'];
    $completedSignals = 0;
    foreach ($profileSignals as $signal) {
        if (trim((string) ($topbarUser[$signal] ?? '')) !== '') {
            $completedSignals++;
        }
    }
    $profileCompletion = (int) round(($completedSignals / count($profileSignals)) * 100);
}
?>
<header class="app-topbar flex items-center justify-between mb-8 gap-6">
  <div class="page-title-block">
    <?php if (isset($navigationSection)): ?><nav class="page-breadcrumb" aria-label="Breadcrumb"><span><?= e($navigationSection) ?></span><span aria-hidden="true">/</span><span aria-current="page"><?= e($active === 'home' && $pageTitle === 'Study Sessions' ? 'Home' : $pageTitle) ?></span></nav><?php endif; ?>
    <h1 class="page-heading font-display text-[26px] font-bold text-[var(--ink)]"><?= e($pageTitle) ?></h1>
    <?php if ($pageSubtitle): ?>
      <p class="text-sm text-[var(--muted)] mt-0.5"><?= e($pageSubtitle) ?></p>
    <?php endif; ?>
  </div>

  <div class="flex items-center gap-4">
    <form action="home.php" method="GET" class="topbar-search hidden md:flex items-center gap-2 bg-white border border-[var(--line)] rounded-full pl-4 pr-2 py-2 w-[280px]">
      <?php if (isset($filter) && $filter !== 'all'): ?>
        <input type="hidden" name="filter" value="<?= e($filter) ?>">
      <?php endif; ?>
      <?php if (isset($sort) && $sort !== 'soonest'): ?>
        <input type="hidden" name="sort" value="<?= e($sort) ?>">
      <?php endif; ?>
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#83808F" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
      <input type="text" name="q" value="<?= e($searchQuery) ?>" aria-label="Search study sessions" placeholder="Search sessions, subjects..." class="bg-transparent text-sm outline-none w-full placeholder:text-[var(--muted)]">
    </form>
    <?php if ($topbarUser): ?>
    <div class="relative" id="notification-menu">
      <button type="button" id="notification-button" data-latest-notification-id="<?= (int) ($topbarNotifications[0]['id'] ?? 0) ?>" class="w-10 h-10 rounded-full bg-white border border-[var(--line)] flex items-center justify-center relative" aria-label="Notifications" aria-controls="notification-panel" aria-expanded="false">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#14151A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
        <?php if ($unreadNotifications > 0): ?>
          <span id="notification-dot" class="absolute top-2 right-2.5 w-1.5 h-1.5 rounded-full" style="background:var(--coral)"></span>
        <?php endif; ?>
      </button>
      <div id="notification-panel" class="hidden absolute right-0 mt-3 w-[330px] card overflow-hidden z-30">
        <div class="flex items-center justify-between px-4 py-3">
          <h2 class="font-display text-base font-bold">Notifications</h2>
          <?php if ($unreadNotifications > 0): ?>
            <span id="notification-count" class="pill" style="background:#FFEAE6; color:var(--coral)"><?= e((string) $unreadNotifications) ?> new</span>
          <?php endif; ?>
        </div>

        <?php if (!$topbarNotifications): ?>
          <div id="notification-list" class="max-h-[360px] overflow-y-auto scrollbar-thin border-t border-[var(--line)] px-4 py-6 text-center">
            <p class="text-sm font-semibold text-[var(--ink)]">No notifications yet</p>
            <p class="text-xs text-[var(--muted)] mt-1">Buddy requests and session updates will show here.</p>
          </div>
        <?php else: ?>
          <div id="notification-list" class="max-h-[360px] overflow-y-auto scrollbar-thin">
            <?php foreach ($topbarNotifications as $notification): ?>
              <?php
                $isUnread = !(bool) $notification['is_read'];
                $notificationHref = $notification['session_id'] ? 'session_details.php?id=' . (int) $notification['session_id'] : '';
                if (!$notificationHref && stripos((string) $notification['title'], 'Study Buddy request') !== false) {
                    $notificationHref = 'buddies.php';
                }
                $notificationClass = 'block border-t border-[var(--line)] px-4 py-3 hover:bg-[var(--paper)] transition';
              ?>
              <?php if ($notificationHref): ?>
                <a href="<?= e($notificationHref) ?>" class="<?= e($notificationClass) ?>" data-unread="<?= $isUnread ? '1' : '0' ?>">
              <?php else: ?>
                <div class="<?= e($notificationClass) ?>" data-unread="<?= $isUnread ? '1' : '0' ?>">
              <?php endif; ?>
                  <div class="flex items-start gap-3">
                    <span class="mt-1 w-2 h-2 rounded-full shrink-0" style="background:<?= $isUnread ? 'var(--coral)' : 'var(--line)' ?>"></span>
                    <span>
                      <span class="block text-sm <?= $isUnread ? 'font-semibold' : 'font-medium' ?> text-[var(--ink)]"><?= e($notification['title']) ?></span>
                      <span class="block text-xs text-[var(--muted)] mt-0.5 leading-relaxed"><?= e($notification['body']) ?></span>
                      <span class="block text-[11px] text-[var(--muted)] mt-1"><?= e(notification_time_label($notification['created_at'])) ?></span>
                    </span>
                  </div>
              <?php if ($notificationHref): ?>
                </a>
              <?php else: ?>
                </div>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
    <?php if ($topbarUser): ?>
    <a href="profile.php" class="flex items-center gap-2.5 pl-1" title="Signed in as <?= e(full_name($topbarUser)) ?>">
      <?= avatar_html($topbarUser, 'w-10 h-10 text-sm') ?>
      <span class="hidden lg:block">
        <span class="block text-sm font-semibold leading-tight"><?= e(full_name($topbarUser)) ?></span>
        <span class="block text-xs text-[var(--muted)] leading-tight">Signed in · <?= e($topbarUser['course_strand']) ?></span>
      </span>
    </a>
    <?php else: ?>
      <a href="login.php" class="btn-dark text-sm !py-2 !px-4">Log in</a>
    <?php endif; ?>
  </div>
</header>
<?php render_flashes(); ?>
<?php if ($topbarUser): ?>
<aside class="workspace-rail" aria-label="Study workspace companion">
  <div class="workspace-rail-date">
    <span><?= e(strtoupper(date('D'))) ?></span>
    <strong class="font-display"><?= e(date('M j')) ?></strong>
    <small>Your study desk</small>
  </div>

  <section class="rail-card rail-profile-card">
    <span class="rail-tape rail-tape-violet"></span>
    <div class="rail-section-head">
      <div>
        <small>YOUR MATCH SIGNALS</small>
        <h2 class="font-display">Be easier to discover</h2>
      </div>
      <span class="rail-score"><?= $profileCompletion ?>%</span>
    </div>
    <div class="rail-progress"><i style="width:<?= $profileCompletion ?>%"></i></div>
    <div class="rail-signal-list">
      <span><i>⌂</i><b><?= e($topbarUser['school'] ?: 'Add your school') ?></b></span>
      <span><i>⌁</i><b><?= e($topbarUser['course_strand'] ?: 'Add your course') ?></b></span>
      <span><i>⌖</i><b><?= e($topbarUser['location'] ?: 'Add your campus area') ?></b></span>
    </div>
    <a href="edit_profile.php">Improve profile <span aria-hidden="true">→</span></a>
  </section>

  <section class="rail-card rail-quick-card">
    <span class="rail-tape rail-tape-lime"></span>
    <div class="rail-section-head">
      <div>
        <small>QUICK MOVES</small>
        <h2 class="font-display">What do you need?</h2>
      </div>
      <span class="rail-doodle" aria-hidden="true">✦</span>
    </div>
    <nav class="rail-actions" aria-label="Quick actions">
      <a href="create_session.php"><span>＋</span><b>Host a session</b><small>Set the plan</small></a>
      <a href="discover.php"><span>◎</span><b>Find buddies</b><small>Match nearby</small></a>
      <a href="availability.php"><span>▦</span><b>Add availability</b><small>Find overlap</small></a>
      <a href="messages.php"><span>◌</span><b>Open messages</b><small>Keep planning</small></a>
    </nav>
  </section>

  <section class="rail-card rail-tip-card">
    <span class="rail-pin" aria-hidden="true"></span>
    <small>BETTER SESSION RECIPE</small>
    <h2 class="font-display">Make it easy to say “I’m in.”</h2>
    <ol>
      <li><b>1</b><span>Use a specific goal</span></li>
      <li><b>2</b><span>Add the exact place</span></li>
      <li><b>3</b><span>Set a realistic group size</span></li>
    </ol>
  </section>
</aside>
<?php endif; ?>
<?php if ($topbarUser): ?>
<script>
(() => {
  const button = document.getElementById('notification-button');
  const panel = document.getElementById('notification-panel');
  const dot = document.getElementById('notification-dot');
  const count = document.getElementById('notification-count');
  let latestNotificationId = Number(button?.dataset.latestNotificationId || 0);
  let markedRead = false;
  let notificationSignature = '';
  const lifecycle = new AbortController();
  const listen = { signal: lifecycle.signal };

  if (!button || !panel) {
    return;
  }

  const closePanel = () => {
    panel.classList.add('hidden');
    button.setAttribute('aria-expanded', 'false');
  };

  const showNotificationToast = (notification) => {
    document.querySelector('.live-notification-toast')?.remove();
    const toast = document.createElement('a');
    toast.className = 'live-notification-toast';
    toast.href = notification.url || 'home.php';
    const eyebrow = document.createElement('span');
    eyebrow.textContent = 'NEW NOTIFICATION';
    const title = document.createElement('strong');
    title.textContent = notification.title || 'New update';
    const body = document.createElement('small');
    body.textContent = notification.body || 'Open to view the update.';
    toast.append(eyebrow, title, body);
    document.body.appendChild(toast);
    requestAnimationFrame(() => toast.classList.add('is-visible'));
    setTimeout(() => toast.remove(), 9000);
  };

  const syncUnreadBadge = (unreadCount) => {
    let liveDot = document.getElementById('notification-dot');
    let liveCount = document.getElementById('notification-count');
    if (unreadCount > 0) {
      if (!liveDot) {
        liveDot = document.createElement('span');
        liveDot.id = 'notification-dot';
        liveDot.className = 'absolute top-2 right-2.5 w-1.5 h-1.5 rounded-full';
        liveDot.style.background = 'var(--coral)';
        button.appendChild(liveDot);
      }
      if (!liveCount) {
        liveCount = document.createElement('span');
        liveCount.id = 'notification-count';
        liveCount.className = 'pill';
        liveCount.style.cssText = 'background:#FFEAE6;color:var(--coral)';
        panel.querySelector('.flex.items-center.justify-between')?.appendChild(liveCount);
      }
      liveCount.textContent = `${unreadCount} new`;
    } else {
      liveDot?.remove();
      liveCount?.remove();
    }
  };

  const pollNotifications = async () => {
    try {
      const response = await fetch('notification_api.php', {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        signal: lifecycle.signal
      });
      if (!response.ok) return;
      const data = await response.json();
      syncUnreadBadge(Number(data.unread_count || 0));
      const signature = JSON.stringify(data.notifications || []);
      const list = panel.querySelector('#notification-list');
      if (list && signature !== notificationSignature) {
        notificationSignature = signature;
        list.className = 'max-h-[360px] overflow-y-auto scrollbar-thin';
        list.replaceChildren(...(data.notifications || []).map(notification => {
          const item = document.createElement('a');
          item.href = notification.url || 'home.php';
          item.className = 'block border-t border-[var(--line)] px-4 py-3 hover:bg-[var(--paper)] transition';
          item.dataset.unread = notification.is_read ? '0' : '1';
          const title = document.createElement('strong');
          title.className = 'block text-sm';
          title.textContent = notification.title;
          const body = document.createElement('span');
          body.className = 'block text-xs text-[var(--muted)] mt-0.5 leading-relaxed';
          body.textContent = notification.body;
          const time = document.createElement('small');
          time.className = 'block text-[11px] text-[var(--muted)] mt-1';
          time.textContent = notification.time_label || '';
          item.append(title, body, time);
          return item;
        }));
        if (!list.childElementCount) list.textContent = 'No notifications yet.';
      }
      const newest = (data.notifications || []).find((item) => !item.is_read && Number(item.id) > latestNotificationId);
      if (newest) { markedRead = false; showNotificationToast(newest); }
      latestNotificationId = Math.max(latestNotificationId, ...(data.notifications || []).map((item) => Number(item.id || 0)));
      if (!panel.classList.contains('hidden') && Number(data.unread_count) > 0) markRead();
    } catch (error) {
      if (error.name !== 'AbortError') console.debug('Notification check skipped.');
    }
  };

  const markRead = () => {
    if (markedRead) {
      return;
    }

    markedRead = true;
    fetch('notifications.php', {
      method: 'POST',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': <?= json_encode(csrf_token()) ?> }
    }).then(response => {
      if (!response.ok) throw new Error('Could not mark notifications read.');
      document.getElementById('notification-dot')?.remove();
      document.getElementById('notification-count')?.remove();
      panel.querySelectorAll('[data-unread="1"]').forEach((item) => {
        item.setAttribute('data-unread', '0');
      });
    }).catch(() => { markedRead = false; });
  };

  button.addEventListener('click', (event) => {
    event.stopPropagation();
    const isOpen = !panel.classList.contains('hidden');

    if (isOpen) {
      closePanel();
      return;
    }

    panel.classList.remove('hidden');
    button.setAttribute('aria-expanded', 'true');
    pollNotifications();
  }, listen);

  panel.addEventListener('click', (event) => event.stopPropagation(), listen);
  document.addEventListener('click', closePanel, listen);
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      closePanel();
    }
  }, listen);
  window.addEventListener('studybuddy:before-swap', () => lifecycle.abort(), { once: true, signal: lifecycle.signal });
  const pollTimer = setInterval(pollNotifications, 10000);
  lifecycle.signal.addEventListener('abort', () => clearInterval(pollTimer), { once: true });
  document.addEventListener('visibilitychange', () => { if (!document.hidden) pollNotifications(); }, listen);
})();
</script>
<?php endif; ?>
