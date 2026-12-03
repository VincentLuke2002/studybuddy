<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/collaboration_model.php';
$user=require_login();$active='messages';$pageTitle='Messages';$pageSubtitle='Direct messages and study-group conversations.';
$otherId=(int)($_GET['user']??0);$sessionId=(int)($_GET['session']??0);$other=$otherId?fetch_user_summary($otherId):null;
if ($otherId) $sessionId = 0;
if($otherId&&(!$other||$otherId===(int)$user['id'])){$otherId=0;$other=null;}
$groupSession=$sessionId?fetch_session($sessionId):null;
if($sessionId&&(!$groupSession||!can_access_session_chat($sessionId,(int)$user['id']))){$sessionId=0;$groupSession=null;set_flash('error','Join that session before opening its group chat.');}
$contacts=fetch_message_contacts((int)$user['id']);
$people=fetch_study_buddies((int)$user['id']);
$groups=fetch_message_groups((int)$user['id']);
$groupParticipants=$sessionId?fetch_participants($sessionId):[];$chatTitle=$other?full_name($other):($groupSession?$groupSession['title']:'Choose a conversation');$conversationBlocked=$other&&users_blocked((int)$user['id'],$otherId);$directPrivacyLocked=$other&&!$conversationBlocked&&are_study_buddies((int)$user['id'],$otherId)&&!can_receive_direct_messages($other);$directLocked=$other&&!$conversationBlocked&&(!are_study_buddies((int)$user['id'],$otherId)||$directPrivacyLocked);$hasConversation=(bool)($otherId||$sessionId);
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Messages - StudyBuddy</title><link rel="stylesheet" href="assets/css/tailwind.css?v=20261203a"><link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/css/style.css?v=20261203b"></head>
<body class="messaging-page <?= $hasConversation?'has-active-chat':'chat-inbox-only' ?> bg-[var(--paper)]"><div class="flex"><?php include 'includes/sidebar.php'; ?><main class="flex-1 px-8 py-8 max-w-[1400px]"><?php include 'includes/topbar.php'; ?>
<div class="messaging-shell card <?= $sessionId?'has-group':'' ?>">
  <aside class="conversation-sidebar">
    <div class="conversation-sidebar-head">
      <div><span>INBOX</span><strong class="font-display">Conversations</strong></div>
      <a href="#new-chat" aria-label="Start a new conversation">＋</a>
    </div>
    <label class="conversation-filter">
      <span aria-hidden="true">⌕</span><span class="sr-only">Filter conversations</span>
      <input id="conversation-filter" placeholder="Find people or groups" autocomplete="off">
    </label>

    <div class="conversation-scroll scrollbar-thin">
      <p class="conversation-label">Direct messages <b id="direct-contact-count"><?= count($contacts) ?></b></p>
      <div id="direct-conversation-list" class="conversation-list">
      <?php if(!$contacts): ?><p class="conversation-none">No direct messages yet.</p><?php endif; ?>
      <?php foreach($contacts as $contact): $contactOnline=user_is_online($contact); ?>
        <a href="messages.php?user=<?= (int)$contact['id'] ?>" data-conversation="<?= e(strtolower(full_name($contact).' '.$contact['course_strand'])) ?>" class="conversation-item <?= $otherId===(int)$contact['id']?'active':'' ?>">
          <span class="conversation-avatar-wrap"><?= avatar_html($contact,'w-10 h-10 text-xs') ?><i class="presence-dot <?= $contactOnline?'online':'' ?>"></i></span>
          <span class="conversation-copy"><strong><?= e(full_name($contact)) ?></strong><small><?= e($contactOnline?'Online now':$contact['course_strand']) ?></small></span>
          <span class="conversation-meta"><time><?= e(date('g:i A',strtotime($contact['last_message_at']))) ?></time><?php if((int)$contact['unread_count']): ?><b><?= (int)$contact['unread_count'] ?></b><?php endif; ?></span>
        </a>
      <?php endforeach; ?>
      </div>

      <details id="new-chat" class="new-chat-picker">
        <summary><span>＋</span> Start a new chat</summary>
        <div><?php foreach($people as $person): ?><a href="messages.php?user=<?= (int)$person['id'] ?>" data-conversation="<?= e(strtolower(full_name($person).' '.$person['course_strand'])) ?>"><?= avatar_html($person,'w-8 h-8 text-[10px]') ?><span><strong><?= e(full_name($person)) ?></strong><small><?= e($person['course_strand']) ?></small></span></a><?php endforeach; ?></div>
      </details>

      <p class="conversation-label group-label">Study groups <b id="group-contact-count"><?= count($groups) ?></b></p>
      <div id="group-conversation-list" class="conversation-list">
      <?php if(!$groups): ?><p class="conversation-none">Join a session to unlock its group chat.</p><?php endif; ?>
      <?php foreach($groups as $group): ?>
        <a href="messages.php?session=<?= (int)$group['id'] ?>" data-conversation="<?= e(strtolower($group['title'])) ?>" class="conversation-item group-item <?= $sessionId===(int)$group['id']?'active':'' ?>">
          <span class="group-chat-icon">#</span>
          <span class="conversation-copy"><strong><?= e($group['title']) ?></strong><small>Study group</small></span>
          <span class="conversation-meta"><?php if((int)$group['unread_count']): ?><b><?= (int)$group['unread_count'] ?></b><?php else: ?><i>→</i><?php endif; ?></span>
        </a>
      <?php endforeach; ?>
      </div>
      <p id="conversation-filter-empty" class="conversation-filter-empty" hidden>No conversations match that search.</p>
    </div>
  </aside>

  <section class="chat-panel">
    <div class="chat-heading">
      <div class="chat-identity">
        <?php if($hasConversation): ?><a href="messages.php" class="mobile-chat-back" aria-label="Back to conversations">←</a><?php endif; ?>
        <?php if($other): ?>
          <a href="profile.php?id=<?= $otherId ?>" class="chat-avatar"><?= avatar_html($other,'w-11 h-11 text-sm') ?></a>
        <?php elseif($sessionId): ?>
          <span class="chat-group-avatar">#</span>
        <?php else: ?>
          <span class="chat-empty-avatar">•••</span>
        <?php endif; ?>
        <div class="chat-title-copy">
          <div><h2 class="font-display"><?= e($chatTitle) ?></h2><?php if($hasConversation): ?><span class="conversation-type"><?= $sessionId?'Group':'Direct' ?></span><?php endif; ?></div>
          <p id="conversation-presence"><?php if($other): ?><?= e(user_presence_label($other)) ?><?php elseif($sessionId): ?><a href="session_details.php?id=<?= $sessionId ?>"><?= count($groupParticipants) ?> members · View session</a><?php else: ?>Select a chat to start messaging<?php endif; ?></p>
        </div>
      </div>
      <?php if($hasConversation): ?>
      <div class="chat-heading-actions">
        <label class="message-search"><span aria-hidden="true">⌕</span><span class="sr-only">Search messages</span><input id="message-search" maxlength="100" placeholder="Search in chat"></label>
        <?php if($other): ?><a href="profile.php?id=<?= $otherId ?>" class="chat-icon-button" title="View profile" aria-label="View profile">◎</a><?php endif; ?>
        <?php if($sessionId): ?><details class="mobile-members-menu"><summary class="chat-icon-button" aria-label="View group members">♟</summary><div><?php foreach($groupParticipants as $member): ?><a href="profile.php?id=<?= (int)$member['id'] ?>"><?= avatar_html($member,'w-8 h-8 text-[10px]') ?><span><?= e(full_name($member)) ?></span></a><?php endforeach; ?></div></details><?php endif; ?>
      </div>
      <?php endif; ?>
    </div>

    <button type="button" id="load-older-messages" class="chat-history-button" hidden>Load earlier messages</button>
    <button type="button" id="jump-latest-message" class="chat-history-button" hidden>New messages ↓</button>
    <div id="message-list" class="chat-canvas" role="log" aria-label="Conversation messages" aria-live="polite" aria-relevant="additions text">
      <?php if(!$hasConversation): ?><div class="chat-welcome"><span class="chat-empty-icon">•••</span><small>YOUR STUDY INBOX</small><h3 class="font-display">Plans move faster in one place.</h3><p>Choose an accepted Study Buddy or study group. Replies, files, reactions, search, and read receipts are ready.</p><div><span>↩ Replies</span><span>☺ Reactions</span><span>↗ Files</span></div></div><?php elseif($directPrivacyLocked): ?><div class="chat-welcome"><span class="chat-empty-icon">🔒</span><small>MESSAGES PAUSED</small><h3 class="font-display">This person is not accepting direct messages.</h3><p><?= e(full_name($other)) ?> has paused incoming messages in their privacy settings.</p></div><?php elseif($directLocked): ?><div class="chat-welcome"><span class="chat-empty-icon">🔒</span><small>STUDY BUDDY REQUIRED</small><h3 class="font-display">Connect before you message.</h3><p><?= e(full_name($other)) ?> must accept your Study Buddy request before either of you can send a direct message.</p><?php $lockState=buddy_relationship_state((int)$user['id'],$otherId); if($lockState==='none'): ?><form method="POST" action="buddies.php"><?= csrf_field() ?><input type="hidden" name="action" value="request"><input type="hidden" name="other_id" value="<?= $otherId ?>"><input type="hidden" name="return_to" value="messages.php?user=<?= $otherId ?>"><button class="btn-primary">Send Study Buddy Request</button></form><?php elseif($lockState==='incoming'): ?><a href="buddies.php" class="btn-primary">Review their request</a><?php else: ?><span class="pill" style="background:#FFF2CC;color:#8A6200">Request pending</span><?php endif; ?></div><?php endif; ?>
    </div>

    <?php if($hasConversation): ?><?php if($conversationBlocked): ?><div class="chat-blocked">Messaging is unavailable because one of you has blocked the other.</div><?php elseif($directLocked): ?><div class="chat-blocked">Direct messages unlock after the Study Buddy request is accepted.</div><?php else: ?>
      <div id="reply-preview" class="message-compose-preview" hidden><div><p>Replying to <span id="reply-name"></span></p><small id="reply-text"></small></div><button type="button" id="reply-cancel" aria-label="Cancel reply">×</button></div>
      <div id="file-preview" class="message-compose-preview" hidden><div><p>Attachment ready</p><small id="file-name"></small></div><button type="button" id="file-cancel" aria-label="Remove attachment">×</button></div>
      <div class="composer-zone">
        <form id="message-form" data-async="true" class="chat-composer">
          <input type="hidden" id="reply-to-id">
          <label class="attachment-button" title="Attach an image or file"><input id="message-file" type="file" accept="image/jpeg,image/png,image/gif,image/webp,.pdf,.txt,.doc,.docx,.ppt,.pptx,.xls,.xlsx"><span aria-hidden="true">＋</span><span class="sr-only">Attach file</span></label>
          <details class="emoji-insert"><summary title="Add emoji" aria-label="Add emoji">☺</summary><div><?php foreach(['👍','❤️','😂','😮','👏','✅'] as $emoji): ?><button type="button" data-insert-emoji="<?= $emoji ?>"><?= $emoji ?></button><?php endforeach; ?></div></details>
          <label for="message-input" class="sr-only">Message</label><textarea id="message-input" maxlength="2000" rows="1" placeholder="Message <?= e($sessionId?$groupSession['title']:full_name($other)) ?><?= $sessionId?' · use @FirstName to mention':'' ?>" autocomplete="off"></textarea>
          <button id="message-send" class="message-send"><span>Send</span><b aria-hidden="true">↑</b></button>
        </form>
        <p id="chat-status" role="status"><i></i><span>Connecting…</span></p>
        <div class="chat-composer-footer"><small>Up to 2,000 characters · files up to 4 MB · Shift+Enter for a new line</small><button type="button" id="retry-message" hidden>Retry message</button></div>
      </div>
    <?php endif; ?><?php endif; ?>
  </section>

  <?php if($sessionId): ?><aside id="group-members" class="chat-members-panel">
    <div class="members-panel-head"><div><small>STUDY CREW</small><h2 class="font-display">Members</h2><p><?= count($groupParticipants) ?> of <?= (int)$groupSession['capacity'] ?> spots filled</p></div><a href="session_details.php?id=<?= $sessionId ?>">Manage</a></div>
    <div class="member-stack"><?php foreach($groupParticipants as $member): $online=user_is_online($member); ?><div class="member-row"><a href="profile.php?id=<?= (int)$member['id'] ?>" class="conversation-avatar-wrap"><?= avatar_html($member,'w-10 h-10 text-xs') ?><i class="presence-dot <?= $online?'online':'' ?>"></i></a><div><a href="profile.php?id=<?= (int)$member['id'] ?>"><?= e(full_name($member)) ?></a><p><?= e((int)$member['id']===(int)$groupSession['host_id']?'Host · '.user_presence_label($member):user_presence_label($member)) ?><?= (int)$member['id']!==(int)$user['id']&&are_study_buddies((int)$user['id'],(int)$member['id'])?' · Study Buddy':'' ?></p></div><?php if((int)$member['id']!==(int)$user['id']): ?><a href="<?= are_study_buddies((int)$user['id'],(int)$member['id'])?'messages.php?user='.(int)$member['id']:'profile.php?id='.(int)$member['id'] ?>" class="member-message" title="<?= are_study_buddies((int)$user['id'],(int)$member['id'])?'Message':'Connect with' ?> <?= e(full_name($member)) ?>">•••</a><?php endif; ?></div><?php endforeach; ?></div>
    <div class="members-note"><span>✦</span><p><strong>Keep everyone aligned</strong><small>Mention a member with @FirstName.</small></p></div>
  </aside><?php endif; ?>
</div>
<script>
(() => {
  const filter = document.getElementById('conversation-filter');
  const empty = document.getElementById('conversation-filter-empty');
  filter?.addEventListener('input', () => {
    const items = [...document.querySelectorAll('[data-conversation]')];
    const query = filter.value.trim().toLowerCase();
    let visible = 0;
    items.forEach(item => { const show = !query || item.dataset.conversation.includes(query); item.hidden = !show; if(show) visible++; });
    if(empty) empty.hidden = visible > 0;
  });
})();
</script>
<script type="application/json" id="chat-config"><?= json_encode(['csrf'=>csrf_token(),'me'=>(int)$user['id'],'mode'=>$otherId?'direct':'group','target'=>$otherId?:$sessionId], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?></script>
<script src="assets/js/messages.js?v=20261203c" defer></script>
</main></div></body></html>
