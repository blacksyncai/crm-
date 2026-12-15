import assert from 'node:assert/strict';
import {chromium} from '@playwright/test';
const browser=await chromium.launch({executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});
try {
 const page=await browser.newPage({viewport:{width:1440,height:1000}}); page.setDefaultTimeout(15000);
 const base=process.env.CRM_BASE_URL||'http://localhost:3000';const errors=[];let dialRequests=0;
 page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/admin/workspace/phone/**',async route=>{if(route.request().url().endsWith('/dial'))dialRequests++;await route.fulfill({contentType:'application/json',body:JSON.stringify({configured:false,preferences:{},settings_url:base+'/admin/workspace/settings/phone-numbers'})})});
 await page.goto(base+'/admin/login');await page.locator('[name=email]').fill(process.env.CRM_EMAIL||'admin@example.com');await page.locator('[name=password]').fill(process.env.CRM_PASSWORD||'admin123');await page.getByRole('button',{name:'Sign In',exact:true}).click();await page.waitForURL(/admin\/(dashboard|workspace)/);
 for(const width of [1440,390]) {
  await page.setViewportSize({width,height:1000});await page.goto(base+'/admin/workspace/opportunities?pipeline=2');
  await page.locator('.ws-card').first().waitFor();
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Page overflow');
  for(const card of await page.locator('.ws-card').all()) {
   const box=await card.boundingBox(),title=await card.locator('.ws-card-title').boundingBox(),footer=await card.locator('.ws-card-actions').boundingBox();
   assert.ok(footer.y>=title.y+title.height+8,'Actions overlap company name');
   assert.ok(footer.x>=box.x&&footer.x+footer.width<=box.x+box.width,'Footer escapes card');
   assert.equal(await card.locator('.ws-card-actions').evaluate(el=>getComputedStyle(el).position),'static');
   assert.equal(await card.locator('.ws-card-actions').evaluate(el=>getComputedStyle(el).display),'flex');
  }
  const call=page.locator('.ws-card [data-ws-phone-dial]').first();await call.dblclick();
  await page.locator('[data-ws-phone-panel]:not([hidden])').waitFor();
  assert.equal(await page.locator('#ws-lead-overlay').isHidden(),true,'Double-clicking Call opened the lead drawer');
  const phone=await page.locator('[data-ws-phone-panel]').boundingBox();assert.ok(phone.x>=0&&phone.x+phone.width<=width,'Phone panel escapes screen');
  await page.getByRole('button',{name:'Close phone',exact:true}).click();assert.equal(await page.locator('[data-ws-phone-panel]').isHidden(),true);
  if(width===1440)await page.screenshot({path:'/workspace/scratch/pipeline-cards-desktop.png'});
  else await page.screenshot({path:'/workspace/scratch/pipeline-cards-mobile.png'});
 }
 await page.goto(base+'/admin/workspace/contacts');await page.locator('[data-photo-action]').first().click();await page.locator('#ws-contact-photo:not([hidden])').waitFor();
 assert.ok(await page.locator('#ws-contact-photo form').getAttribute('action'));
 await page.locator('#ws-contact-photo [data-ws-close]').click();assert.equal(await page.locator('#ws-contact-photo').isHidden(),true);
 assert.equal(dialRequests,0,'A real call request was made');assert.deepEqual(errors,[]);
 console.log('PASS permanent card actions, no title overlap, phone panel, no unintended calls, mobile layout and contact-photo dialog');
} finally {await browser.close()}
