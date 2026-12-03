const { execFileSync } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const nonce = randomBytes(20).toString('hex');
const base = 'http://localhost:8080';
function fixture(action, user) {
  return execFileSync('docker',['compose','exec','-T',...(action==='session'?['--user','www-data']:[]),'app','php','/tmp/messaging-fixture.php',action,nonce,...(user?[String(user)]:[])],{cwd:require('node:path').resolve(__dirname,'..'),encoding:'utf8'});
}
(async () => {
  let browser;
  try {
    const data=JSON.parse(fixture('setup'));
    browser=await chromium.launch({headless:true});
    require('node:fs').mkdirSync(require('node:path').resolve(__dirname,'../test-results'),{recursive:true});
    const contexts=[];
    for(const role of ['sender','recipient','third']) {
      const session=JSON.parse(fixture('session',data[role]));
      const context=await browser.newContext({viewport:{width:1366,height:900},reducedMotion:'reduce'});
      await context.addCookies([{name:'PHPSESSID',value:session.id,domain:'localhost',path:'/'}]);
      contexts.push({context,session});
    }
    async function api(index,action,extra={}) {
      const response=await contexts[index].context.request.post(base+'/messages_api.php',{headers:{'X-Requested-With':'XMLHttpRequest'},form:{csrf_token:contexts[index].session.csrf,mode:'direct',target:String(index===0?data.recipient:data.sender),action,...extra}});
      return {status:response.status(),body:await response.json()};
    }
    const idFor=n=>nonce.slice(0,24)+n.toString(16).padStart(8,'0');
    const sent=await api(0,'send',{body:data.prefix+' Review "Arrays" & <img src=x onerror=alert(1)>',request_id:idFor(1)});
    assert.equal(sent.body.ok,true);
    const retry=await api(0,'send',{body:data.prefix+' Review "Arrays" & <img src=x onerror=alert(1)>',request_id:idFor(1)});
    assert.equal(retry.body.message_id,sent.body.message_id,'Retry must not duplicate the message');
    const poll=await api(1,'poll',{mark_read:'0'});
    assert.equal(poll.body.messages.find(m=>Number(m.id)===sent.body.message_id).read_at,null,'Background poll must not mark read');
    assert.equal(poll.body.has_more,true);
    const earlier=await api(1,'poll',{before_id:String(poll.body.messages[0].id)});
    assert.ok(earlier.body.messages.length>0);
    assert.ok(earlier.body.messages.every(m=>Number(m.id)<Number(poll.body.messages[0].id)));
    await api(1,'poll',{mark_read:'1'});
    assert.ok((await api(0,'poll')).body.messages.find(m=>Number(m.id)===sent.body.message_id).read_at);
    assert.equal((await api(1,'edit',{message_id:String(sent.body.message_id),body:'unauthorized'})).body.ok,false);
    assert.equal((await api(0,'edit',{message_id:String(sent.body.message_id),body:data.prefix+' Edited "Arrays"'})).body.ok,true);
    assert.equal((await api(1,'react',{message_id:String(sent.body.message_id),emoji:'👍'})).body.ok,true);
    assert.equal((await api(0,'pin',{message_id:String(sent.body.message_id)})).body.ok,true);
    const group=await api(0,'send',{mode:'group',target:String(data.group),body:data.prefix+' Group message',request_id:idFor(2)});
    assert.equal(group.body.ok,true);
    const groupRead=await api(1,'poll',{mode:'group',target:String(data.group),mark_read:'1'});
    assert.ok(groupRead.body.messages.some(m=>Number(m.id)===group.body.message_id));
    assert.equal((await api(2,'poll',{mode:'group',target:String(data.group)})).status,403);
    const inboxPage=await contexts[1].context.newPage();
    await inboxPage.goto(base+'/messages.php');
    await inboxPage.locator('#direct-conversation-list a[href="messages.php?user='+data.sender+'"]').waitFor();
    assert.equal((await api(0,'send',{body:data.prefix+' Live inbox update',request_id:idFor(9)})).body.ok,true);
    await inboxPage.evaluate(()=>document.dispatchEvent(new Event('visibilitychange')));
    await inboxPage.locator('#direct-conversation-list a[href="messages.php?user='+data.sender+'"] .conversation-meta b').waitFor();
    await inboxPage.close();
    const upload=await contexts[0].context.request.post(base+'/messages_api.php',{headers:{'X-Requested-With':'XMLHttpRequest'},multipart:{csrf_token:contexts[0].session.csrf,mode:'direct',target:String(data.recipient),action:'send',body:data.prefix+' Attachment',request_id:idFor(3),attachment:{name:'notes.txt',mimeType:'text/plain',buffer:Buffer.from('Private deployment test notes')}}});
    assert.equal(upload.status(),200);
    const uploaded=await upload.json();
    const attachment=(await api(0,'poll')).body.messages.find(m=>Number(m.id)===uploaded.message_id);
    assert.ok(attachment.attachment_path);
    assert.equal((await contexts[1].context.request.get(base+'/'+attachment.attachment_path)).status(),200);
    assert.equal((await contexts[2].context.request.get(base+'/'+attachment.attachment_path)).status(),403);
    const invalid=await contexts[0].context.request.post(base+'/messages_api.php',{headers:{'X-Requested-With':'XMLHttpRequest'},multipart:{csrf_token:contexts[0].session.csrf,mode:'direct',target:String(data.recipient),action:'send',body:data.prefix+' Invalid attachment',request_id:idFor(4),attachment:{name:'bad.php',mimeType:'application/x-httpd-php',buffer:Buffer.from('<?php echo "must not run"; ?>')}}});
    assert.equal(invalid.status(),422);
    const page=await contexts[0].context.newPage();
    const errors=[]; page.on('pageerror',error=>errors.push(error.message));
    await page.goto(base+'/messages.php?user='+data.recipient);
    await page.locator('[data-message-id="'+sent.body.message_id+'"] [data-action="edit"]').waitFor();
    await page.evaluate(()=>{window.__documentPreserved=true;});
    await page.locator('[data-message-id="'+sent.body.message_id+'"] [data-action="edit"]').click();
    await page.locator('#message-input').fill(data.prefix+' Composer edit');
    await page.locator('#message-send').click();
    await page.getByText(data.prefix+' Composer edit',{exact:true}).waitFor();
    await page.locator('#message-input').fill(data.prefix+' Draft survives switching pages');
    await page.locator('#studybuddy-sidebar nav a[href="home.php"]').click();
    await page.waitForURL('**/home.php');
    await page.goto(base+'/messages.php?user='+data.recipient);
    await page.waitForFunction(()=>document.querySelector('#message-input')?.value.includes('Draft survives'));
    for(const size of [{width:1366,height:768},{width:390,height:844},{width:320,height:568}]) {
      await page.setViewportSize(size);
      await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
      const composer=await page.locator('#message-send').boundingBox();
      if (!(composer.y>=0 && composer.y+composer.height<=size.height)) {
        console.log('VIEWPORT',size,composer,await page.evaluate(()=>[...document.querySelectorAll('main,.messaging-shell,.chat-panel,.chat-canvas,.composer-zone')].map(el=>({cls:el.className,rect:el.getBoundingClientRect().toJSON(),height:getComputedStyle(el).height,minHeight:getComputedStyle(el).minHeight}))));
        await page.screenshot({path:require('node:path').resolve(__dirname,'../test-results/messaging-overflow.png')});
      }
      assert.ok(composer.y>=0 && composer.y+composer.height<=size.height,'Composer must stay within viewport');
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
    }
    await page.setViewportSize({width:1366,height:900});
    await page.locator('#message-input').fill(data.prefix+' Retry from UI');
    await page.route('**/messages_api.php',async route=>{
      if(/name="action"\r\n\r\nsend/.test(route.request().postData()||'')) { await route.fetch(); return route.abort(); }
      return route.continue();
    });
    await page.locator('#message-send').click();
    await page.locator('#retry-message').waitFor({state:'visible'});
    assert.equal(await page.locator('#message-input').inputValue(),data.prefix+' Retry from UI');
    await page.unroute('**/messages_api.php');
    await page.locator('#retry-message').click();
    await page.waitForFunction(()=>document.querySelector('#message-input').value==='');
    assert.equal((await api(1,'poll')).body.messages.filter(m=>m.body===data.prefix+' Retry from UI').length,1,'Retry after a lost server response must not duplicate');
    assert.equal(await page.evaluate(()=>window.__documentPreserved),undefined); // Draft test intentionally navigated with goto.
    await page.locator('#load-older-messages').click();
    await page.waitForFunction(()=>document.querySelectorAll('[data-message-id]').length>100);
    assert.equal((await api(0,'delete',{message_id:String(sent.body.message_id)})).body.ok,true);
    await page.locator('#message-input').fill(data.prefix+' Keep draft after session expiry');
    await page.route('**/messages_api.php',route=>route.fulfill({status:401,contentType:'application/json',body:JSON.stringify({error:'Please log in again to continue.'})}));
    await page.evaluate(()=>window.dispatchEvent(new Event('focus')));
    await page.locator('#chat-status a').waitFor();
    assert.ok((await page.locator('#message-input').inputValue()).includes('Keep draft after session expiry'));
    assert.deepEqual(errors,[]);
    await page.screenshot({path:require('node:path').resolve(__dirname,'../test-results/messaging-desktop.png')});
    await page.setViewportSize({width:390,height:844});
    await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
    await page.screenshot({path:require('node:path').resolve(__dirname,'../test-results/messaging-mobile.png')});
    console.log('PASS: direct/group send, duplicate retry, pagination, read receipts, author permissions, reactions, pins, composer editing, drafts, failed-send recovery and desktop/mobile layout');
  } finally {
    if(browser) await browser.close();
    fixture('cleanup');
  }
})().catch(error=>{console.error(error);process.exitCode=1;});
