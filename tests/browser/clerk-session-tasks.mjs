import assert from 'node:assert/strict';
import fs from 'node:fs';
import {stripTypeScriptTypes} from 'node:module';
import {chromium} from '@playwright/test';

// Run the actual browser controller, replacing only the external Clerk SDK.
// No live accounts, organizations, email, or provider tokens are created.
const source = fs.readFileSync('resources/js/clerk-auth.ts','utf8').replace("import { Clerk } from '@clerk/clerk-js';", 'const Clerk = window.MockClerk;');
const controller = stripTypeScriptTypes(source);
const browser = await chromium.launch({executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});
try {
 for (const task of ['choose-organization','reset-password','setup-mfa',null]) {
  const page = await browser.newPage();let exchanges=0;
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('https://clerk-ui.example.test/**',r=>r.fulfill({contentType:'application/javascript',body:'window.__internal_ClerkUICtor = function(){}'}));
  await page.route('https://crm.example.test/**',async r=>{
   if(r.request().url().endsWith('/exchange')){exchanges++;return r.fulfill({contentType:'application/json',body:JSON.stringify({url:'https://crm.example.test/done'})})}
   await r.fulfill({contentType:'text/html',body:`<meta name="csrf-token" content="test"><div id="clerk-root"></div><p id="clerk-status"></p><p id="clerk-error" hidden></p><button id="clerk-switch" hidden></button><script id="clerk-config" type="application/json">${JSON.stringify({publishableKey:'pk_test_mock',issuer:'https://clerk-ui.example.test',exchangeUrl:'https://crm.example.test/exchange',loginUrl:'https://crm.example.test/login',clerkUrl:'https://crm.example.test/clerk',mode:'login'})}</script>`});
  });
  await page.goto('https://crm.example.test/clerk');
  await page.evaluate(task=>{
   window.mounts=[];
   window.MockClerk=class {
    constructor(){window.sdk=this;this.listeners=[];this.session={status:'pending',currentTask:task?{key:task}:null,getToken:async()=>{throw Error('Pending token must not be requested')}}}
    async load(options){window.loadOptions=options}
    addListener(fn){this.listeners.push(fn)}
    emit(){this.listeners.forEach(fn=>fn({session:this.session}))}
    mountTaskChooseOrganization(root){window.mounts.push('choose-organization');root.textContent='Choose your organization'}
    mountTaskResetPassword(root){window.mounts.push('reset-password');root.textContent='Reset your password'}
    mountTaskSetupMFA(root){window.mounts.push('setup-mfa');root.textContent='Set up MFA'}
    unmountTaskChooseOrganization(){}
    unmountTaskResetPassword(){}
    unmountTaskSetupMFA(){}
   };
  },task);
  await page.addScriptTag({content:controller});
  await page.waitForFunction(()=>window.sdk&&document.querySelector('#clerk-status').textContent);
  await page.evaluate(()=>{window.sdk.emit();window.sdk.emit()});
  assert.equal(exchanges,0,'Pending sessions must not be exchanged');
  assert.deepEqual(await page.evaluate(()=>window.mounts),task?[task]:[],'Required task must mount exactly once');
  assert.equal(await page.evaluate(()=>window.loadOptions.taskUrls['choose-organization']),'https://crm.example.test/clerk');
  if(task)assert.match(await page.locator('#clerk-status').textContent(),/Complete your account setup/);
  await page.evaluate(()=>{window.sdk.session={status:'active',currentTask:null,getToken:async()=>'signed-test-token'};window.sdk.emit();window.sdk.emit()});
  await page.waitForURL('https://crm.example.test/done');
  assert.equal(exchanges,1,'A completed active session must be exchanged exactly once');
  assert.deepEqual(errors,[]);
  await page.close();
 }
 console.log('PASS organization selection, password reset, MFA, pending-session gate, completion and single exchange');
} finally {await browser.close()}
