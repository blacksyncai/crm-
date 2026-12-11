import assert from 'node:assert/strict';
import {chromium} from '@playwright/test';
const browser=await chromium.launch({executablePath:'/usr/bin/chromium',args:['--no-sandbox']});
const page=await browser.newPage({viewport:{width:390,height:664},isMobile:true,hasTouch:true});const errors=[];page.on('pageerror',e=>errors.push(e.message));
const base=process.env.CRM_BASE_URL||'http://localhost:3000';
await page.goto(base+'/admin/login');await page.locator('[name=email]').fill(process.env.CRM_EMAIL||'admin@example.com');await page.locator('[name=password]').fill(process.env.CRM_PASSWORD||'admin123');await page.getByRole('button',{name:'Sign In',exact:true}).click();await page.waitForURL(/admin\/(dashboard|workspace)/);
for(const [width,height] of [[390,664],[375,600],[430,740],[844,390],[768,1024]]){
 await page.setViewportSize({width,height});await page.goto(base+'/admin/workspace/opportunities?pipeline=2');await page.locator('.ws-card').first().waitFor();
 const board=page.locator('.ws-board');assert.ok((await board.boundingBox()).height>=420,`${width}: board collapsed`);
 assert.ok(await page.evaluate(()=>document.documentElement.scrollHeight>innerHeight),`${width}: page cannot scroll`);
 await page.locator('.ws-card').first().scrollIntoViewIfNeeded();
 assert.ok(await page.locator('.ws-card').first().evaluate(e=>{const r=e.getBoundingClientRect();const hit=document.elementFromPoint(r.x+r.width/2,r.y+r.height/2);return !!hit&&e.contains(hit)}),`${width}: card hidden or covered`);
 const column=page.locator('.ws-col-body').first();const first=await column.locator('.ws-card').first().boundingBox();assert.ok(first.height>100,`${width}: cards squeezed`);
 await column.evaluate(e=>e.scrollTop=e.scrollHeight);assert.ok(await column.evaluate(e=>e.scrollTop>0),`${width}: stage cannot scroll`);
 await board.evaluate(e=>e.scrollLeft=e.scrollWidth);assert.ok(await board.evaluate(e=>e.scrollLeft>0),`${width}: stages cannot swipe`);
 await page.evaluate(()=>window.scrollTo(0,document.documentElement.scrollHeight));
 const boardBox=await board.boundingBox(),dock=await page.locator('.cw-dock').boundingBox();assert.ok(boardBox.y+boardBox.height<=dock.y,`${width}: navigation covers board bottom`);
 assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),`${width}: page overflow`);
}
await page.setViewportSize({width:390,height:664});await page.goto(base+'/admin/workspace/opportunities?pipeline=2');await page.locator('.ws-card').first().scrollIntoViewIfNeeded();await page.screenshot({path:'/workspace/scratch/pipeline-mobile-fixed.png'});
await page.locator('.ws-card-title').first().click();await page.locator('#ws-lead-overlay:not([hidden])').waitFor();
assert.deepEqual(errors,[]);console.log('PASS mobile pipeline height, accessible cards, page/stage scrolling, horizontal stages, dock clearance and opening leads at five viewport sizes');await browser.close();
