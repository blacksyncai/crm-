import assert from 'node:assert/strict';
import {chromium} from '@playwright/test';
const browser=await chromium.launch({executablePath:'/usr/bin/chromium',args:['--no-sandbox']});
try {
 const page=await browser.newPage();
 await page.goto('http://localhost:3000/admin/login');
 await page.locator('[name=email]').fill('admin@example.com');await page.locator('[name=password]').fill('admin123');await page.getByRole('button',{name:'Sign In',exact:true}).click();await page.waitForURL(/admin\/(dashboard|workspace)/);
 await page.goto('http://localhost:3000/admin/workspace/pipelines');
 const editor=page.locator('#new-pipeline');
 await editor.locator('[name=name]').fill('Browser pipeline '+Date.now());
 await editor.getByRole('button',{name:'+ Add stage',exact:true}).click();
 const rows=editor.locator('[data-stage-row]');assert.equal(await rows.count(),4);
 await rows.last().locator('[data-field=name]').fill('Discovery');
 await rows.last().getByRole('button',{name:'Move stage up'}).click();await rows.nth(2).getByRole('button',{name:'Move stage up'}).click();
 assert.equal(await rows.nth(1).locator('[data-field=name]').inputValue(),'Discovery');
 await page.setViewportSize({width:390,height:844});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
 await editor.getByRole('button',{name:'Create pipeline',exact:true}).click();await page.waitForURL(/opportunities\?pipeline=/);
 await page.getByRole('link',{name:'Manage pipelines',exact:true}).waitFor();
 assert.equal(await page.locator('.ws-col').count(),4);
 // Browser-offline state must never create a Plivo endpoint or place a call.
 let tokens=0,calls=0;
 await page.route('**/phone/state',r=>r.fulfill({contentType:'application/json',body:JSON.stringify({configured:true,numbers:[{number:'+14155551234'}],preferences:{caller_id:'+14155551234',mode:'browser',record:false}})}));
 await page.route('**/phone/token',r=>{tokens++;return r.fulfill({json:{}})});
 await page.route('**/phone/dial',r=>{calls++;return r.fulfill({json:{}})});
 await page.evaluate(()=>Object.defineProperty(navigator,'onLine',{configurable:true,get:()=>false}));
 await page.evaluate(()=>window.wsPhone.dial('+14155551235'));
 await page.locator('[data-ws-phone-error]').waitFor({state:'visible'});
 assert.match(await page.locator('[data-ws-phone-error]').textContent(),/reporting that it is offline/);
 assert.equal(tokens,0);assert.equal(calls,0);
 console.log('PASS pipeline create/add/reorder/mobile and browser-offline guard without calls');
}finally{await browser.close()}
