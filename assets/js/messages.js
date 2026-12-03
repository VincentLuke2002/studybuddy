(() => {
  const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c]));
  const form = document.getElementById('message-form');
  const config = document.getElementById('chat-config');
  if (!config || config.dataset.ready) return;
  config.dataset.ready = 'true';
  const { csrf, me, mode, target } = JSON.parse(config.textContent);
  const inboxLifecycle = new AbortController();
  let inboxTimer, inboxSignature = '', inboxExpired = false;
  async function refreshInbox() {
    clearTimeout(inboxTimer);
    try {
      const data = new URLSearchParams({ csrf_token: csrf, action: 'inbox' });
      const response = await fetch('messages_api.php', { method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: inboxLifecycle.signal });
      if (response.status === 401) { inboxExpired = true; return; }
      if (!response.ok) throw new Error('Inbox unavailable');
      const inbox = await response.json(), nextSignature = JSON.stringify(inbox);
      if (nextSignature !== inboxSignature) {
        inboxSignature = nextSignature;
        document.getElementById('direct-contact-count').textContent = inbox.contacts.length;
        document.getElementById('group-contact-count').textContent = inbox.groups.length;
        document.getElementById('direct-conversation-list').innerHTML = inbox.contacts.map(person => {
          const name = `${person.first_name} ${person.last_name}`, active = mode === 'direct' && Number(person.id) === target;
          const image = person.avatar_path && /^(uploads\/avatars\/[a-zA-Z0-9_.-]+|file\.php\?id=\d+)$/.test(person.avatar_path);
          const avatar = image ? `<img src="${esc(person.avatar_path)}" alt="${esc(name)}" class="w-10 h-10 rounded-full object-cover">` : `<span class="avatar w-10 h-10 text-xs" style="background:var(--violet);color:#fff">${esc((person.first_name?.[0] || '') + (person.last_name?.[0] || ''))}</span>`;
          return `<a href="messages.php?user=${Number(person.id)}" data-conversation="${esc((name + ' ' + person.course_strand).toLowerCase())}" class="conversation-item ${active ? 'active' : ''}" ${active ? 'aria-current="page"' : ''}><span class="conversation-avatar-wrap">${avatar}<i class="presence-dot ${person.online ? 'online' : ''}"></i></span><span class="conversation-copy"><strong>${esc(name)}</strong><small>${esc(person.online ? 'Online now' : person.course_strand)}</small></span><span class="conversation-meta"><time>${esc(person.last_time)}</time>${person.unread_count ? `<b>${Number(person.unread_count)}</b>` : ''}</span></a>`;
        }).join('') || '<p class="conversation-none">No direct messages yet.</p>';
        document.getElementById('group-conversation-list').innerHTML = inbox.groups.map(group => `<a href="messages.php?session=${Number(group.id)}" data-conversation="${esc(group.title.toLowerCase())}" class="conversation-item group-item ${mode === 'group' && Number(group.id) === target ? 'active' : ''}"><span class="group-chat-icon">#</span><span class="conversation-copy"><strong>${esc(group.title)}</strong><small>Study group</small></span><span class="conversation-meta">${Number(group.unread_count) ? `<b>${Number(group.unread_count)}</b>` : '<i>→</i>'}</span></a>`).join('') || '<p class="conversation-none">Join a session to unlock its group chat.</p>';
        document.getElementById('conversation-filter')?.dispatchEvent(new Event('input'));
      }
    } catch (_) {
      // Keep the last inbox visible during a temporary connection failure.
    } finally {
      if (!inboxLifecycle.signal.aborted && !inboxExpired) inboxTimer = setTimeout(refreshInbox, document.hidden ? 30000 : 10000);
    }
  }
  window.addEventListener('studybuddy:before-swap', () => { inboxLifecycle.abort(); clearTimeout(inboxTimer); }, { once: true, signal: inboxLifecycle.signal });
  window.addEventListener('pagehide', () => { inboxLifecycle.abort(); clearTimeout(inboxTimer); }, { once: true, signal: inboxLifecycle.signal });
  document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshInbox(); }, { signal: inboxLifecycle.signal });
  refreshInbox();
  if (!form) return;
  form.dataset.ready = 'true';
  const list = document.getElementById('message-list');
  const input = document.getElementById('message-input');
  const file = document.getElementById('message-file');
  const send = document.getElementById('message-send');
  const status = document.getElementById('chat-status');
  const search = document.getElementById('message-search');
  const older = document.getElementById('load-older-messages');
  const jump = document.getElementById('jump-latest-message');
  const retry = document.getElementById('retry-message');
  const preview = document.getElementById('reply-preview');
  const messages = new Map();
  const lifecycle = new AbortController();
  const listen = { signal: lifecycle.signal };
  const reactions = ['👍', '❤️', '😂', '😮', '👏', '✅'];
  const draftKey = `studybuddy-draft-${me}-${mode}-${target}`;
  let busy = false, sending = false, expired = false, failures = 0, editingId = 0;
  let query = '', signature = '', requestId = '', failedSend = '', pollTimer, typingTimer, searchTimer;
  let queuedRefresh = false, lastTyping = 0;

  const makeId = () => [...crypto.getRandomValues(new Uint8Array(16))].map(n => n.toString(16).padStart(2, '0')).join('');
  const saveDraft = () => { try { if (!editingId) sessionStorage.setItem(draftKey, input.value); } catch (_) {} };
  const resize = () => { input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight, 128) + 'px'; };
  const bottom = () => list.scrollHeight - list.scrollTop - list.clientHeight < 100;
  const scrollBottom = () => { list.scrollTop = list.scrollHeight; jump.hidden = true; };
  function setStatus(text, error = false) {
    status.innerHTML = `<i class="${error ? 'error' : 'live'}"></i><span>${esc(text)}</span>`;
    if (expired) {
      const link = document.createElement('a');
      link.href = `login.php?next=${encodeURIComponent(location.pathname + location.search)}`;
      link.textContent = 'Log in again';
      status.appendChild(link);
    }
  }
  async function request(action, values = {}) {
    const data = new FormData();
    Object.entries({ csrf_token: csrf, action, mode, target, ...values }).forEach(([key, value]) => {
      if (value !== undefined && value !== null) data.append(key, value);
    });
    const controller = new AbortController();
    const abort = () => controller.abort();
    lifecycle.signal.addEventListener('abort', abort, { once: true });
    const timeout = setTimeout(abort, 15000);
    try {
      const response = await fetch('messages_api.php', { method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: controller.signal });
      const result = await response.json().catch(() => ({ error: 'The server returned an unexpected response. Please try again.' }));
      if (response.status === 401) {
        expired = true; send.disabled = true; clearTimeout(pollTimer);
        setStatus(result.error || 'Please log in again to continue.', true);
      }
      if (!response.ok || result.ok === false) throw new Error(result.error || 'The request could not be completed.');
      return result;
    } catch (error) {
      if (error.name === 'AbortError' && !lifecycle.signal.aborted) throw new Error('The request timed out. Your message is still here; you can retry.');
      if (error instanceof TypeError && !lifecycle.signal.aborted) throw new Error('Connection lost. Your message is still here; please retry.');
      throw error;
    } finally {
      clearTimeout(timeout);
      lifecycle.signal.removeEventListener('abort', abort);
    }
  }
  function attachment(message) {
    if (!message.attachment_path) return '';
    const url = esc(message.attachment_path), name = esc(message.attachment_name || 'Attachment');
    return (message.attachment_mime || '').startsWith('image/')
      ? `<a href="${url}" target="_blank" rel="noopener" class="message-image-link"><img src="${url}" alt="${name}" loading="lazy"></a>`
      : `<a href="${url}" target="_blank" rel="noopener" class="message-file-link"><span aria-hidden="true">↗</span><span class="truncate">${name}</span><small>${Math.max(1, Math.round(Number(message.attachment_size || 0) / 1024))} KB</small></a>`;
  }
  function messageHtml(message) {
    const id = Number(message.id), mine = Number(message.sender_id) === me, deleted = !!message.deleted_at;
    const name = esc(`${message.first_name} ${message.last_name}`);
    const initials = esc((message.first_name?.[0] || '') + (message.last_name?.[0] || ''));
    const body = esc(message.body).replace(/(^|\s)(@[a-z][a-z0-9._-]*)/giu, '$1<mark class="message-mention">$2</mark>');
    const receipt = !mine ? '' : mode === 'direct' ? (message.read_at ? 'Read' : 'Sent') : Number(message.read_count) > 0 ? `Seen by ${message.read_count}` : 'Sent';
    const quote = message.reply_to_id ? `<div class="message-reply-quote"><strong>${esc(message.reply_sender || 'Message')}</strong><span>${message.reply_deleted_at ? 'Message deleted' : esc(message.reply_body || 'Attachment')}</span></div>` : '';
    const reactionHtml = deleted ? '' : (message.reactions || []).map(r => `<button type="button" class="reaction-chip ${Number(r.user_reacted) ? 'active' : ''}" data-action="react" data-id="${id}" data-emoji="${esc(r.emoji)}" aria-label="React ${esc(r.emoji)}">${esc(r.emoji)} ${Number(r.reaction_count)}</button>`).join('');
    const actions = deleted ? '' : `<div class="message-actions"><button type="button" data-action="reply" data-id="${id}" data-name="${name}" data-body="${esc(message.body || message.attachment_name || 'Attachment')}">Reply</button><details><summary>React</summary><div class="reaction-picker">${reactions.map(emoji => `<button type="button" data-action="react" data-id="${id}" data-emoji="${emoji}" aria-label="React ${emoji}">${emoji}</button>`).join('')}</div></details><button type="button" data-action="pin" data-id="${id}">${Number(message.is_pinned) ? 'Unpin' : 'Pin'}</button>${mine ? `<button type="button" data-action="edit" data-id="${id}" data-body="${esc(message.body)}">Edit</button><button type="button" data-action="delete" data-id="${id}" class="danger">Delete</button>` : ''}</div>`;
    return `<article class="message-row ${mine ? 'is-mine' : 'is-theirs'}" data-message-id="${id}">${mine ? '' : `<span class="message-avatar" aria-hidden="true">${initials}</span>`}<div class="message-wrap"><div class="message-bubble ${mine ? 'mine' : 'theirs'}">${Number(message.is_pinned) ? '<span class="pinned-label">Pinned for you</span>' : ''}<p class="sender-name">${name}</p>${quote}${deleted ? '<p class="message-deleted">Message deleted</p>' : attachment(message) + (message.body ? `<p class="message-body">${body}</p>` : '')}<p class="message-meta">${esc(message.time_label)}${message.edited_at ? ' · edited' : ''}${receipt ? ' · ' + esc(receipt) : ''}</p></div>${reactionHtml ? `<div class="reaction-row">${reactionHtml}</div>` : ''}${actions}</div></article>`;
  }
  async function load(forceBottom = false, beforeId = 0) {
    if (lifecycle.signal.aborted || expired) return;
    if (busy) { if (forceBottom) queuedRefresh = true; return; }
    busy = true;
    older.disabled = true;
    const wasBottom = bottom(), height = list.scrollHeight, scroll = list.scrollTop, searchAtStart = query;
    try {
      const data = await request('poll', { q: query, before_id: beforeId, mark_read: document.visibilityState === 'visible' && document.hasFocus() ? '1' : '0' });
      if (searchAtStart !== query) { queuedRefresh = true; return; }
      const previousNewest = Math.max(0, ...messages.keys());
      data.messages.forEach(message => messages.set(Number(message.id), message));
      const sorted = [...messages.values()].sort((a, b) => Number(a.id) - Number(b.id));
      const nextSignature = JSON.stringify(sorted);
      if (nextSignature !== signature) {
        signature = nextSignature;
        list.innerHTML = sorted.length ? sorted.map(messageHtml).join('') : `<div class="chat-no-results"><span aria-hidden="true">${query ? '⌕' : '✦'}</span><strong>${query ? 'No matching messages' : 'Start the conversation'}</strong><p>${query ? 'Try a different word or phrase.' : 'Say hello, share the plan, or attach your notes.'}</p></div>`;
        if (beforeId) list.scrollTop = scroll + list.scrollHeight - height;
        else if (forceBottom || wasBottom) scrollBottom();
        else { list.scrollTop = scroll; if (sorted.some(m => Number(m.id) > previousNewest)) jump.hidden = false; }
      }
      if (beforeId || !older.dataset.initialized) { older.hidden = !data.has_more; older.dataset.initialized = 'true'; }
      if (data.presence) document.getElementById('conversation-presence').textContent = data.presence.label;
      failures = 0;
      if (!sending && !failedSend && !expired) setStatus(data.typing?.length ? `${data.typing.join(', ')} typing…` : query ? `Search results for “${query}”` : 'Connected');
    } catch (error) {
      if (!lifecycle.signal.aborted) { failures++; if (!sending && !failedSend) setStatus(expired ? error.message : `${error.message} Reconnecting…`, true); }
    } finally {
      busy = false;
      older.disabled = false;
      if (queuedRefresh && !lifecycle.signal.aborted) { queuedRefresh = false; queueMicrotask(() => load(true)); }
    }
  }
  function clearMode() {
    editingId = 0;
    document.getElementById('reply-to-id').value = '';
    preview.hidden = true;
    send.querySelector('span').textContent = 'Send';
  }
  function clearFile() { file.value = ''; document.getElementById('file-preview').hidden = true; }
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (sending || expired) return;
    const body = input.value.trim(), upload = file.files[0];
    if ((!body && !upload) || (editingId && !body)) return;
    sending = true;
    retry.hidden = true;
    form.setAttribute('aria-busy', 'true');
    input.disabled = file.disabled = send.disabled = true;
    setStatus(editingId ? 'Saving changes…' : 'Sending…');
    try {
      if (editingId) await request('edit', { message_id: editingId, body });
      else {
        requestId ||= makeId();
        await request('send', { body, request_id: requestId, reply_to_id: document.getElementById('reply-to-id').value, attachment: upload });
      }
      input.value = '';
      requestId = failedSend = '';
      clearMode(); clearFile(); resize(); saveDraft();
      signature = '';
      if (query) { messages.clear(); delete older.dataset.initialized; }
      query = ''; if (search) search.value = '';
      await load(true);
      setStatus('Sent');
    } catch (error) {
      if (!lifecycle.signal.aborted) { failedSend = error.message; setStatus(error.message, true); retry.hidden = expired; }
    } finally {
      sending = false;
      input.disabled = file.disabled = false;
      send.disabled = expired;
      form.removeAttribute('aria-busy');
      if (!lifecycle.signal.aborted && document.hasFocus()) input.focus({ preventScroll: true });
    }
  });
  retry.addEventListener('click', () => form.requestSubmit(), listen);
  input.addEventListener('input', () => {
    requestId = failedSend = ''; retry.hidden = true; resize(); saveDraft();
    if (Date.now() - lastTyping > 2000 && !expired) { request('typing', { typing: '1' }).catch(() => {}); lastTyping = Date.now(); }
    clearTimeout(typingTimer);
    typingTimer = setTimeout(() => request('typing', { typing: '0' }).catch(() => {}), 2600);
  }, listen);
  input.addEventListener('keydown', event => {
    if (event.key === 'Enter' && !event.isComposing && (event.ctrlKey || event.metaKey || (!event.shiftKey && matchMedia('(pointer: fine)').matches))) { event.preventDefault(); form.requestSubmit(); }
  }, listen);
  file.addEventListener('change', () => {
    requestId = ''; failedSend = ''; retry.hidden = true;
    if (file.files[0]?.size > 4 * 1024 * 1024) { clearFile(); setStatus('Choose a file of 4 MB or smaller.', true); return; }
    if (file.files[0]) { document.getElementById('file-name').textContent = file.files[0].name; document.getElementById('file-preview').hidden = false; }
    else clearFile();
  }, listen);
  document.getElementById('file-cancel').addEventListener('click', () => { requestId = ''; clearFile(); }, listen);
  document.getElementById('reply-cancel').addEventListener('click', () => {
    if (editingId) { try { input.value = sessionStorage.getItem(draftKey) || ''; } catch (_) { input.value = ''; } resize(); }
    clearMode(); requestId = ''; input.focus();
  }, listen);
  form.querySelectorAll('[data-insert-emoji]').forEach(button => button.addEventListener('click', () => {
    if (sending) return;
    input.setRangeText(button.dataset.insertEmoji, input.selectionStart, input.selectionEnd, 'end');
    input.dispatchEvent(new Event('input')); input.focus(); button.closest('details').open = false;
  }, listen));
  list.addEventListener('click', async event => {
    const button = event.target.closest('[data-action]');
    if (!button || sending || expired) return;
    const { action, id } = button.dataset;
    if (action === 'reply' || action === 'edit') {
      clearMode(); requestId = '';
      if (action === 'edit') { saveDraft(); editingId = Number(id); input.value = button.dataset.body; send.querySelector('span').textContent = 'Save'; clearFile(); }
      else document.getElementById('reply-to-id').value = id;
      preview.querySelector('p').textContent = action === 'edit' ? 'Editing your message' : `Replying to ${button.dataset.name}`;
      document.getElementById('reply-text').textContent = button.dataset.body;
      preview.hidden = false; resize(); input.focus(); return;
    }
    if (action === 'delete' && !confirm('Delete this message and its attachment?')) return;
    button.disabled = true;
    try { await request(action, { message_id: id, emoji: button.dataset.emoji }); signature = ''; await load(); }
    catch (error) { if (!lifecycle.signal.aborted) setStatus(error.message, true); }
    finally { button.disabled = false; }
  }, listen);
  search?.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => { query = search.value.trim(); messages.clear(); signature = ''; delete older.dataset.initialized; load(true); }, 250);
  }, listen);
  older.addEventListener('click', () => load(false, Math.min(...messages.keys())), listen);
  jump.addEventListener('click', scrollBottom, listen);
  list.addEventListener('scroll', () => { if (bottom()) jump.hidden = true; }, { passive: true, ...listen });
  list.addEventListener('load', event => { if (event.target.tagName === 'IMG' && jump.hidden && bottom()) scrollBottom(); }, { capture: true, ...listen });
  function schedulePoll() {
    clearTimeout(pollTimer);
    if (lifecycle.signal.aborted || expired) return;
    pollTimer = setTimeout(async () => { await load(); schedulePoll(); }, document.hidden ? 15000 : Math.min(30000, 3000 * 2 ** Math.min(failures, 3)));
  }
  const refresh = () => { if (!document.hidden) load().finally(schedulePoll); };
  document.addEventListener('visibilitychange', refresh, listen);
  window.addEventListener('focus', refresh, listen);
  window.addEventListener('online', refresh, listen);
  window.addEventListener('resize', resize, listen);
  window.addEventListener('offline', () => setStatus('You are offline. Your message will stay here until you retry.', true), listen);
  const cleanup = () => {
    saveDraft(); lifecycle.abort(); clearTimeout(pollTimer); clearTimeout(typingTimer); clearTimeout(searchTimer);
    navigator.sendBeacon?.('messages_api.php', new URLSearchParams({ csrf_token: csrf, action: 'typing', mode, target: String(target), typing: '0' }));
  };
  window.addEventListener('studybuddy:before-swap', cleanup, { once: true, ...listen });
  window.addEventListener('pagehide', cleanup, { once: true, ...listen });
  window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
  try { input.value = sessionStorage.getItem(draftKey) || ''; } catch (_) {}
  resize(); load(true).finally(schedulePoll);
})();
