import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {chromium} from '@playwright/test';
const browser=await chromium.launch({executablePath:'/usr/bin/chromium',args:['--no-sandbox']});
try {
 const page=await browser.newPage({viewport:{width:1440,height:1000}});page.setDefaultTimeout(20000);
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/phone/state',r=>r.fulfill({json:{configured:false,preferences:{}}}));
 let calls=0;await page.route('**/parallel-dialer',r=>{if(r.request().method()==='POST'){calls++;return r.fulfill({status:500,json:{message:'Calls disabled in browser check'}})}return r.continue()});
 await page.goto('http://localhost:3000/admin/login');await page.locator('[name=email]').fill('admin@example.com');await page.locator('[name=password]').fill('admin123');await page.getByRole('button',{name:'Sign In',exact:true}).click();await page.waitForURL(/admin\/(dashboard|workspace)/);
 await page.goto('http://localhost:3000/admin/workspace/parallel-dialer');
 await page.getByText('Choose a CRM list',{exact:true}).waitFor();await page.getByText('Upload a CSV',{exact:true}).waitFor();assert.equal(await page.locator('#parallel-form').count(),0);
 await page.screenshot({path:'/workspace/scratch/dialer-home.png'});
 await page.getByText('Upload a CSV',{exact:true}).click();await page.locator('[name=pipeline]').selectOption('2');
 const name='Browser CSV '+Date.now(),phone='+1415'+String(Date.now()).slice(-7);await page.locator('[name=csv]').setInputFiles({name:'calling-list.csv',mimeType:'text/csv',buffer:Buffer.from('company,contact_name,email,phone\n'+name+',Alex,alex'+Date.now()+'@example.test,'+phone+'\n')});
 await page.getByRole('button',{name:'Preview leads',exact:true}).click();await page.getByRole('heading',{name:'Review your leads',exact:true}).waitFor();await page.getByRole('button',{name:'Import these leads',exact:true}).click();
 execFileSync('/workspace/scratch/bin/php',['artisan','queue:work','--queue=dialer-imports','--stop-when-empty','--tries=1'],{cwd:process.cwd(),env:{...process.env,DB_PORT:'3307',DB_DATABASE:'crm_import_verify'},timeout:60000,stdio:'pipe'});
 await page.reload();await page.getByRole('link',{name:'Choose leads to call',exact:true}).click();await page.getByRole('link',{name,exact:true}).waitFor();assert.equal(calls,0);
 await page.getByRole('link',{name,exact:true}).click();await page.locator('#ws-lead-overlay:not([hidden])').waitFor();await page.frameLocator('#ws-lead-frame').getByRole('heading',{name:'Email, files & documents',exact:true}).waitFor();
 const emailFrame=page.frame({url:/panel=1/});await page.frameLocator('#ws-lead-frame').getByRole('link',{name:'All emails with this lead',exact:true}).click();await emailFrame.waitForURL(url=>url.searchParams.has('organization')&&url.searchParams.get('panel')==='1');await emailFrame.locator('body.ws-embedded').waitFor();await emailFrame.waitForFunction(()=>window.wsPhone===window.parent.wsPhone);
 await page.getByRole('button',{name:'Close lead details',exact:true}).click();
 await page.goto('http://localhost:3000/admin/workspace');
 await page.getByRole('link',{name:'Connect Google / Gmail',exact:true}).waitFor();
 await page.setViewportSize({width:390,height:844});await page.goto('http://localhost:3000/admin/workspace/parallel-dialer');assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);await page.screenshot({path:'/workspace/scratch/dialer-home-mobile.png'});
 assert.deepEqual(errors,[]);console.log('PASS dedicated Dialer, native CSV preview/import, selected pipeline, lead file hub, native Gmail entry, mobile; no calls placed');
}finally{await browser.close()}
