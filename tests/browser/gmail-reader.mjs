import assert from 'node:assert/strict';
import {chromium} from '@playwright/test';
const id=process.env.REVIEW_MAIL_ID;if(!id)throw new Error('Set REVIEW_MAIL_ID to a local seeded test message link');
const browser=await chromium.launch({executablePath:'/usr/bin/chromium',args:['--no-sandbox']});
try{
 const page=await browser.newPage({viewport:{width:1440,height:1000}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/mail/*/modify',r=>r.fulfill({json:{message:'Read marker mocked'}}));
 await page.goto('http://localhost:3002/admin/login');await page.locator('[name=email]').fill('admin@example.com');await page.locator('[name=password]').fill('admin123');await page.getByRole('button',{name:'Sign In',exact:true}).click();await page.waitForURL(/admin\/(dashboard|workspace)/);
 await page.goto('http://localhost:3002/admin/workspace?message='+id);await page.getByText('Readable Gmail connection test',{exact:true}).first().waitFor();
 const frame=page.frameLocator('iframe[title=Email]').first();
 const link=frame.locator('a[href="https://example.test/account/42"]:visible').first();await link.waitFor();assert.equal(await link.getAttribute('target'),'_blank');assert.match(await link.getAttribute('rel'),/noopener/);
 assert.match(await frame.locator('body').innerText(),/Name\s+Christopher/);assert.match(await frame.locator('body').innerText(),/Industry\s+Insurance/);
 await page.screenshot({path:'/workspace/scratch/gmail-reader-desktop.png'});
 await page.setViewportSize({width:390,height:844});await page.waitForTimeout(500);assert.equal(await page.locator('iframe[title=Email]').first().evaluate(el=>el.clientHeight >= el.contentDocument.body.scrollHeight),true);assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);await page.screenshot({path:'/workspace/scratch/gmail-reader-mobile.png'});
 assert.deepEqual(errors,[]);console.log('PASS readable HTML email rows, clickable safe links, mobile layout; no emails sent');
}finally{await browser.close()}
