const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const base = 'http://localhost:8080/';
const routes = ['home.php', 'my_sessions.php', 'saved.php', 'planner.php', 'calendar.php', 'focus.php', 'create_session.php', 'profile.php', 'settings.php', 'discover.php', 'buddies.php', 'availability.php', 'invitations.php', 'messages.php'];
const output = path.resolve(__dirname, '../test-results');
fs.mkdirSync(output, { recursive: true });

(async () => {
  if (!process.env.STUDYBUDDY_TEST_EMAIL || !process.env.STUDYBUDDY_TEST_PASSWORD || !process.env.STUDYBUDDY_TEST_BUDDY_ID) throw new Error('Set STUDYBUDDY_TEST_EMAIL, STUDYBUDDY_TEST_PASSWORD and STUDYBUDDY_TEST_BUDDY_ID for an existing accepted buddy pair. Demo accounts have been removed.');
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({ viewport: { width: 1366, height: 768 }, reducedMotion: 'reduce' });
  const page = await context.newPage();
  page.setDefaultTimeout(8000);
  const errors = [];
  const results = [];
  page.on('pageerror', error => errors.push({ url: page.url(), message: error.message }));
  async function goto(route) {
    const response = await page.goto(base + route);
    assert.equal(response.status(), 200, route);
    assert.ok(!(await page.locator('body').innerText()).includes('Fatal error'), route);
  }
  async function navigate(route) {
    const link = page.locator(`#studybuddy-sidebar nav a[href="${route}"]`);
    const group = link.locator('xpath=ancestor::details');
    if (await group.count() && await group.getAttribute('open') === null) await group.locator('summary').click();
    await link.click();
    await page.waitForURL(base + route);
    await page.waitForFunction(() => !document.documentElement.classList.contains('is-navigating'));
    assert.equal(await link.getAttribute('aria-current'), 'page');
  }
  try {
    await goto('login.php');
    await page.locator('#email').fill(process.env.STUDYBUDDY_TEST_EMAIL);
    await page.locator('#password').fill(process.env.STUDYBUDDY_TEST_PASSWORD);
    await Promise.all([page.waitForURL('**/home.php'), page.getByRole('button', { name: 'Log in', exact: true }).click()]);

    const widths = [320, 390, 768, 901, 1024, 1366, 1920];
    for (const width of widths) {
      await page.setViewportSize({ width, height: 844 });
      for (const route of routes) {
        await goto(route);
        assert.equal(await page.locator('#studybuddy-sidebar nav a[aria-current="page"]').count(), 1, route + ' active link');
        assert.equal(await page.locator('#studybuddy-sidebar details[open]').count(), 1, route + ' auto-open active section');
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth);
        if (overflow) {
          console.log('OVERFLOW', width, route, await page.evaluate(() => [...document.querySelectorAll('main *')].filter(el => el.getBoundingClientRect().right > innerWidth + 1).slice(0, 12).map(el => ({ tag: el.tagName, class: el.className, right: el.getBoundingClientRect().right, text: el.textContent.trim().slice(0, 90) }))));
          await page.screenshot({ path: path.join(output, 'overflow.png') });
        }
        assert.equal(overflow, false, route + ' horizontal overflow');
        results.push(`${width}px ${route}: OK`);
      }
    }
    console.log(`PASS: ${routes.length * widths.length} authenticated page/viewport checks`);

    await page.setViewportSize({ width: 1366, height: 650 });
    await goto('home.php');
    await page.evaluate(() => scrollTo(0, 650));
    assert.equal(await page.locator('#studybuddy-sidebar').evaluate(el => Math.round(el.getBoundingClientRect().top)), 0);
    const logout = await page.getByRole('button', { name: 'Logout', exact: true }).boundingBox();
    assert.ok(logout.y >= 0 && logout.y + logout.height <= 650);
    await page.evaluate(() => { window.__partialNavigationSentinel = 'preserved'; });
    for (const route of ['planner.php', 'focus.php', 'discover.php', 'messages.php', 'buddies.php', 'home.php']) await navigate(route);
    assert.equal(await page.evaluate(() => window.__partialNavigationSentinel), 'preserved');
    let settingsLoads = 0;
    page.on('request', request => { if (new URL(request.url()).pathname === '/settings.php') settingsLoads++; });
    await navigate('settings.php');
    await navigate('home.php');
    await navigate('settings.php');
    assert.equal(settingsLoads, 2, 'User-specific pages must be fetched again, not cached');
    await page.goBack();
    await page.waitForURL(base + 'home.php');
    await page.waitForFunction(() => document.querySelector('#studybuddy-sidebar a[aria-current="page"]').getAttribute('href') === 'home.php');
    console.log('PASS: fixed menu, grouped navigation, partial page switches, fresh data and browser Back');

    await page.getByRole('button', { name: /^Terms of Service/ }).click();
    await page.locator('#terms-dialog button').last().click();
    assert.equal(await page.locator('#terms-dialog').evaluate(el => el.open), false);
    assert.equal(await page.evaluate(() => document.documentElement.classList.contains('is-navigating')), false);
    await page.getByRole('button', { name: /^Terms of Service/ }).click();
    assert.ok(await page.locator('#terms-dialog').evaluate(el => el.open));
    await page.keyboard.press('Escape');
    console.log('PASS: legal dialogs close and reopen without entering navigation state');

    for (const width of [320, 390, 768, 900]) {
      await page.setViewportSize({ width, height: 740 });
      await goto('home.php');
      assert.ok(await page.locator('#studybuddy-sidebar').evaluate(el => el.inert));
      await page.getByRole('button', { name: 'Open navigation', exact: true }).click();
      assert.ok(await page.locator('main').evaluate(el => el.inert));
      const bounds = await page.evaluate(() => ({ button: document.querySelector('#mobile-nav-button').getBoundingClientRect().toJSON(), brand: document.querySelector('.sidebar-brand').getBoundingClientRect().toJSON(), viewport: innerWidth }));
      assert.ok(bounds.button.x >= bounds.brand.right && bounds.button.right <= bounds.viewport, 'Close button must not cover branding');
      assert.equal(await page.evaluate(() => getComputedStyle(document.documentElement).overflow), 'hidden');
      await page.getByRole('button', { name: 'Logout', exact: true }).focus();
      await page.keyboard.press('Tab');
      assert.equal(await page.evaluate(() => document.activeElement.id), 'mobile-nav-button');
      await page.keyboard.press('Shift+Tab');
      assert.equal(await page.evaluate(() => document.activeElement.textContent.trim()), 'Logout');
      await page.keyboard.press('Escape');
      assert.equal(await page.locator('main').evaluate(el => el.inert), false);
      assert.equal(await page.evaluate(() => document.activeElement.id), 'mobile-nav-button');
      await page.getByRole('button', { name: 'Open navigation', exact: true }).click();
      await navigate('buddies.php');
      assert.equal(await page.locator('#mobile-nav-button').getAttribute('aria-expanded'), 'false');
      assert.equal(await page.locator('#studybuddy-sidebar').evaluate(el => el.inert), true);
    }
    console.log('PASS: mobile drawer, focus trap, Escape, section toggles and navigation at 320/390/768/900px');

    await page.setViewportSize({ width: 1366, height: 768 });
    await goto('messages.php?user=' + process.env.STUDYBUDDY_TEST_BUDDY_ID);
    assert.equal(await page.locator('#reply-preview').isVisible(), false);
    assert.equal(await page.locator('#file-preview').isVisible(), false);
    await page.locator('#conversation-filter').fill('no-such-person-or-group');
    assert.equal(await page.locator('[data-conversation]:visible').count(), 0);
    assert.ok(await page.locator('#conversation-filter-empty').isVisible());
    await page.locator('#conversation-filter').fill('');
    await page.getByRole('link', { name: 'Start a new conversation', exact: true }).click();
    assert.ok(await page.locator('#new-chat').evaluate(el => el.open));

    const quote = 'Review "Arrays" & <img src=x onerror="window.__messageXss=true">';
    let sentMessages = 0;
    await page.route('**/messages_api.php', async route => {
      if (/name="action"\r\n\r\nsend/.test(route.request().postData() || '')) {
        sentMessages++;
        await route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, message_id: 987654 }) });
        return;
      }
      await route.fulfill({ contentType: 'application/json', body: JSON.stringify({ messages: [{ id: 987654, sender_id: 1, first_name: 'Jamie', last_name: 'Diaz', body: quote, time_label: 'Now', reactions: [] }], typing: [] }) });
    });
    await page.reload();
    const reply = page.locator('[data-message-id="987654"] [data-action="reply"]');
    await reply.waitFor();
    assert.equal(await reply.getAttribute('data-body'), quote);
    assert.equal(await page.locator('#message-list img').count(), 0);
    assert.equal(await page.evaluate(() => window.__messageXss), undefined);
    await reply.click();
    assert.equal(await page.locator('#reply-text').textContent(), quote);
    await page.locator('#reply-cancel').click();
    await page.evaluate(() => { window.__chatSubmitSentinel = 'preserved'; });
    await page.locator('#message-input').fill(quote);
    await page.locator('#message-send').click();
    await page.waitForFunction(() => document.querySelector('#message-input').value === '' && !document.querySelector('#message-send').disabled);
    assert.equal(sentMessages, 1);
    assert.equal(await page.evaluate(() => window.__chatSubmitSentinel), 'preserved');
    await page.unroute('**/messages_api.php');
    console.log('PASS: chat previews, filtering, picker, quoted-message rendering and async submit (mocked API)');

    await page.route('**/notification_api.php', route => route.fulfill({ contentType: 'application/json', body: JSON.stringify({ unread_count: 0, notifications: [{ id: 999999, title: 'New Study Buddy test', body: 'Updated live without refreshing', time_label: 'Just now', url: 'buddies.php', is_read: true }] }) }));
    await page.locator('#notification-button').click();
    await page.getByText('Updated live without refreshing', { exact: true }).waitFor();
    assert.ok(await page.locator('#notification-panel').isVisible());
    await page.keyboard.press('Escape');
    await page.unroute('**/notification_api.php');
    console.log('PASS: notification menu refreshes its entries from the API');

    const invalidCsrf = await context.request.post(base + 'messages_api.php', { headers: { 'X-Requested-With': 'XMLHttpRequest' }, form: { action: 'send', mode: 'direct', target: '2', body: 'should never be sent' } });
    assert.equal(invalidCsrf.status(), 403);
    assert.match((await invalidCsrf.json()).error, /session expired/i);
    console.log('PASS: missing CSRF rejected');

    await goto('home.php');
    await page.screenshot({ path: path.join(output, 'desktop-after.png') });
    await page.setViewportSize({ width: 390, height: 844 });
    await goto('buddies.php');
    await page.getByRole('button', { name: 'Open navigation', exact: true }).click();
    await page.screenshot({ path: path.join(output, 'mobile-menu-after.png') });
    assert.deepEqual(errors, [], 'Uncaught browser errors');
    fs.writeFileSync(path.join(output, 'regression.json'), JSON.stringify({ results, errors }, null, 2));
    console.log('PASS: no uncaught JavaScript errors');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
