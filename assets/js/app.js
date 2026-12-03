(() => {
  const progress = document.getElementById('page-progress');
  const sidebar = document.getElementById('studybuddy-sidebar');
  const navButton = document.getElementById('mobile-nav-button');
  const overlay = document.getElementById('mobile-nav-overlay');
  const hasAppShell = Boolean(sidebar && document.querySelector('main'));
  const prefersReducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const mobileNavigation = matchMedia('(max-width: 900px)');
  let navigationController = null;

  if (hasAppShell && 'scrollRestoration' in history) history.scrollRestoration = 'manual';

  const setNavigating = (active, partial = false) => {
    document.documentElement.classList.toggle('is-navigating', active);
    document.documentElement.classList.toggle('is-partial-navigating', active && partial);
    if (active) progress?.setAttribute('aria-busy', 'true');
    else progress?.removeAttribute('aria-busy');
  };

  const setNavOpen = (open) => {
    open = Boolean(open && mobileNavigation.matches);
    document.documentElement.classList.toggle('nav-open', open);
    navButton?.setAttribute('aria-expanded', String(open));
    navButton?.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
    if (overlay) overlay.hidden = !open;
    if (sidebar) {
      sidebar.inert = mobileNavigation.matches && !open;
      if (sidebar.inert) sidebar.setAttribute('aria-hidden', 'true');
      else sidebar.removeAttribute('aria-hidden');
    }
    const main = document.querySelector('main');
    if (main) main.inert = open;
  };

  const closeNav = (restoreFocus = false) => {
    const wasOpen = document.documentElement.classList.contains('nav-open');
    setNavOpen(false);
    if (wasOpen && restoreFocus) navButton?.focus();
  };

  const scheduleFlashes = (root = document) => {
    root.querySelectorAll('.app-flash').forEach((flash) => {
      setTimeout(() => {
        flash.classList.add('app-flash-leaving');
        setTimeout(() => flash.remove(), 260);
      }, 5000);
    });
  };

  const fullNavigationRequired = (url, link = null) => {
    if (!hasAppShell || url.origin !== location.origin) return true;
    if (link?.target || link?.hasAttribute('download') || link?.dataset.noPartial !== undefined) return true;
    if (/\/(logout|login|register|verify_email|reset_password|forgot_password|change_password|file)\.php$/i.test(url.pathname)) return true;
    if (/\.(pdf|zip|docx?|xlsx?|pptx?|png|jpe?g|gif|webp)$/i.test(url.pathname)) return true;
    return false;
  };

  const executeScripts = (root) => {
    root.querySelectorAll('script').forEach((oldScript) => {
      const script = document.createElement('script');
      [...oldScript.attributes].forEach((attribute) => script.setAttribute(attribute.name, attribute.value));
      script.textContent = oldScript.textContent;
      oldScript.replaceWith(script);
    });
  };

  const syncSidebar = (nextDocument) => {
    const currentNav = sidebar?.querySelector('nav');
    const nextNav = nextDocument.querySelector('#studybuddy-sidebar nav');
    if (currentNav && nextNav) {
      const openGroups = new Set([...currentNav.querySelectorAll('details[open]')].map(group => group.dataset.navGroup));
      nextNav.querySelectorAll('details').forEach(group => { if (openGroups.has(group.dataset.navGroup)) group.open = true; });
      currentNav.innerHTML = nextNav.innerHTML;
    }
  };

  const rememberScroll = () => {
    if (!hasAppShell) return;
    history.replaceState({ ...(history.state || {}), studyBuddyPartial: true, scrollX, scrollY }, '', location.href);
  };

  const swapWorkspace = (nextDocument, finalUrl, push, restoreScroll = null) => {
    const currentMain = document.querySelector('main');
    const nextMain = nextDocument.querySelector('main');
    if (!currentMain || !nextMain || !nextDocument.querySelector('#studybuddy-sidebar')) return false;

    window.dispatchEvent(new CustomEvent('studybuddy:before-swap'));
    const importedMain = document.importNode(nextMain, true);
    currentMain.replaceWith(importedMain);
    document.body.className = nextDocument.body.className;
    document.title = nextDocument.title || document.title;
    syncSidebar(nextDocument);
    if (push) history.pushState({ studyBuddyPartial: true, scrollX: 0, scrollY: 0 }, '', finalUrl);
    executeScripts(importedMain);
    scheduleFlashes(importedMain);

    closeNav();
    const hash = new URL(finalUrl, location.href).hash;
    if (hash) requestAnimationFrame(() => document.querySelector(hash)?.scrollIntoView({ block: 'start' }));
    else scrollTo({ left: restoreScroll?.x || 0, top: restoreScroll?.y || 0, behavior: 'instant' });
    const heading = importedMain.querySelector('h1');
    if (heading) {
      heading.setAttribute('tabindex', '-1');
      heading.focus({ preventScroll: true });
    }
    window.dispatchEvent(new CustomEvent('studybuddy:after-swap'));
    return true;
  };

  const fetchPage = async (url, signal) => {
      const response = await fetch(url.href, {
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'StudyBuddyNavigation', 'X-StudyBuddy-Navigation': 'partial' },
        cache: 'no-store',
        signal
      });
      if (!response.ok) throw new Error(`Navigation failed (${response.status})`);
      if (!(response.headers.get('content-type') || '').includes('text/html')) throw new Error('Not an HTML page');
      const html = await response.text();
      return { html, url: response.url };
  };

  const navigate = async (url, { push = true, fallback = true, restoreScroll = null } = {}) => {
    const target = new URL(url, location.href);
    if (fullNavigationRequired(target)) {
      if (fallback) location.assign(target.href);
      return;
    }
    navigationController?.abort();
    const controller = new AbortController();
    navigationController = controller;
    if (push) rememberScroll();
    setNavigating(true, true);
    try {
      const page = await fetchPage(target, controller.signal);
      if (controller.signal.aborted) return;
      const nextDocument = new DOMParser().parseFromString(page.html, 'text/html');
      const finalUrl = new URL(page.url, location.href);
      if (fullNavigationRequired(finalUrl) || !nextDocument.querySelector('#studybuddy-sidebar')) {
        if (fallback) location.assign(finalUrl.href);
        return;
      }
      let swapped = false;
      const update = () => { if (!controller.signal.aborted) swapped = swapWorkspace(nextDocument, finalUrl.href, push, restoreScroll); };
      if (document.startViewTransition && !prefersReducedMotion.matches) await document.startViewTransition(update).finished;
      else update();
      if (!swapped && fallback && !controller.signal.aborted) location.assign(finalUrl.href);
    } catch (error) {
      if (error.name !== 'AbortError' && fallback) location.assign(target.href);
    } finally {
      if (navigationController === controller) setNavigating(false);
    }
  };

  navButton?.addEventListener('click', () => {
    const opening = !document.documentElement.classList.contains('nav-open');
    setNavOpen(opening);
    if (opening) sidebar?.querySelector('nav a.active')?.focus({ preventScroll: true });
  });
  overlay?.addEventListener('click', () => closeNav(true));
  sidebar?.addEventListener('click', (event) => { if (event.target.closest('a')) closeNav(); });

  document.addEventListener('click', async (event) => {
    const copyButton = event.target.closest('[data-copy-url]');
    if (copyButton) {
      event.preventDefault();
      try {
        await navigator.clipboard.writeText(copyButton.dataset.copyUrl || location.href);
        const original = copyButton.textContent;
        copyButton.textContent = 'Link copied';
        setTimeout(() => { copyButton.textContent = original; }, 1600);
      } catch (_) {}
      return;
    }
    const link = event.target.closest('a[href]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const url = new URL(link.href, location.href);
    if (url.hash && url.pathname === location.pathname && url.search === location.search) {
      const target = document.getElementById(url.hash.slice(1));
      if (target instanceof HTMLDetailsElement) target.open = true;
      return;
    }
    if (fullNavigationRequired(url, link)) {
      if (url.origin === location.origin) setNavigating(true);
      return;
    }
    event.preventDefault();
    navigate(url.href);
  });

  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented || form.dataset.async === 'true' || form.method === 'dialog') return;
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
      event.preventDefault();
      return;
    }
    const method = (form.method || 'get').toLowerCase();
    if (method === 'get' && hasAppShell && form.target === '') {
      const url = new URL(form.action || location.href, location.href);
      new FormData(form).forEach((value, key) => url.searchParams.set(key, String(value)));
      event.preventDefault();
      navigate(url.href);
      return;
    }
    setNavigating(true);
    requestAnimationFrame(() => {
      form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((button) => {
        button.disabled = true;
        button.setAttribute('aria-disabled', 'true');
      });
    });
  });

  if (hasAppShell) {
    setNavOpen(false);
    mobileNavigation.addEventListener('change', () => closeNav());
    window.addEventListener('popstate', (event) => navigate(location.href, {
      push: false,
      restoreScroll: { x: event.state?.scrollX || 0, y: event.state?.scrollY || 0 }
    }));
  }

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeNav(true);
    if (event.key !== 'Tab' || !document.documentElement.classList.contains('nav-open')) return;
    const controls = [navButton, ...sidebar.querySelectorAll('summary, a[href], button:not(:disabled)')].filter(control => control.getClientRects().length);
    const first = controls[0], last = controls[controls.length - 1];
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
  });
  window.addEventListener('pageshow', () => setNavigating(false));
  scheduleFlashes();
  document.querySelectorAll('[data-legal-open]').forEach((button) => {
    button.addEventListener('click', () => {
      const dialog = document.getElementById(button.dataset.legalOpen);
      if (dialog instanceof HTMLDialogElement) dialog.showModal();
    });
  });
  document.querySelectorAll('.legal-dialog').forEach((dialog) => {
    dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
  });
})();
