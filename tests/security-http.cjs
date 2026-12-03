const { execFileSync } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const assert = require('node:assert/strict');
const { request } = require('playwright');
const nonce = randomBytes(20).toString('hex');
function fixture(action, user) {
  return execFileSync('docker', ['compose','exec','-T',...(action === 'session' ? ['--user','www-data'] : []),'app','php','/tmp/security-http-fixture.php',action,nonce,...(user ? [String(user)] : [])], { cwd:require('node:path').resolve(__dirname,'..'), encoding:'utf8' });
}
(async () => {
  const contexts = [];
  try {
    const data = JSON.parse(fixture('setup'));
    for (const role of ['sender','recipient','third']) {
      const session = JSON.parse(fixture('session', data[role]));
      const client = await request.newContext({ baseURL:'http://localhost:8080', extraHTTPHeaders:{Cookie:`PHPSESSID=${session.id}`} });
      contexts.push(client);
      const result = await client.get('/'+data.path);
      assert.equal(result.status(), role === 'third' ? 403 : 200, role+' attachment permission');
      if (role !== 'third') assert.equal(await result.text(), 'Private security test attachment');
      const home = await client.get('/home.php');
      assert.equal(home.status(), 200);
      assert.ok((await home.text()).includes('Study Sessions'));
    }
    const guest = await request.newContext({ baseURL:'http://localhost:8080' });
    contexts.push(guest);
    assert.equal((await guest.get('/'+data.path, { maxRedirects:0 })).status(), 302);
    const api = await guest.post('/messages_api.php', { headers:{'X-Requested-With':'XMLHttpRequest'} });
    assert.equal(api.status(), 401);
    assert.match((await api.json()).error, /log in again/i);
    console.log('PASS: private file HTTP access for sender, recipient, unrelated user and guest; authenticated pages; expired-login JSON');
  } finally {
    fixture('cleanup');
    for (const client of contexts) await client.dispose();
  }
})().catch(error => { console.error(error); process.exitCode=1; });
