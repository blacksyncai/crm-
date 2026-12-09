import assert from 'node:assert/strict';
import {chromium} from '@playwright/test';
const browser=await chromium.launch({executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});
const page=await browser.newPage({viewport:{width:1440,height:1000}});page.setDefaultTimeout(15000);
const base=process.env.CRM_BASE_URL||'http://localhost:3000';const errors=[];page.on('pageerror',error=>errors.push(error.message));
await page.goto(base+'/admin/login');await page.locator('[name=email]').fill(process.env.CRM_EMAIL||'admin@example.com');await page.locator('[name=password]').fill(process.env.CRM_PASSWORD||'admin123');await page.getByRole('button',{name:'Sign In',exact:true}).click();await page.waitForURL(/admin\/(dashboard|workspace)/);
await page.goto(base+'/admin/dashboard');await page.locator('.cb-live').waitFor();await page.getByRole('button',{name:'Change appearance'}).click();await page.getByRole('button',{name:'Ocean',exact:true}).click();await page.getByRole('button',{name:'Close appearance'}).click();await page.getByRole('button',{name:'Use dark theme'}).click();await page.waitForFunction(()=>document.body.dataset.theme==='dark');
for(const path of ['/admin/workspace/opportunities?pipeline=2','/admin/workspace/leads','/admin/workspace','/admin/workspace/records/workflow','/admin/workspace/records/voice_agent','/admin/workspace/records/ticket','/admin/workspace/settings/team','/admin/workspace/settings/connections','/admin/quotes','/admin/contacts/organizations']){
 await page.goto(base+path);await page.locator('.cw-header').waitFor();await page.waitForTimeout(150);
 assert.equal(await page.locator('.cw-header:visible').count(),1,path);assert.equal(await page.locator('.cw-dock:visible').count(),1,path);
 assert.equal(await page.locator('body').getAttribute('data-theme'),'dark',path);assert.equal(await page.locator('body').getAttribute('data-palette'),'ocean',path);
 assert.ok(await page.locator('body').evaluate(el=>getComputedStyle(el).fontFamily.includes('Urbanist')),path+' font');
 assert.equal(await page.locator('.ws-sidebar:visible').count(),0,path);
}
for(const width of [390,768]){await page.setViewportSize({width,height:844});for(const path of ['/admin/dashboard','/admin/workspace','/admin/workspace/leads','/admin/workspace/opportunities?pipeline=2','/admin/workspace/settings/team','/admin/workspace/settings/connections','/admin/quotes']){await page.goto(base+path);await page.locator('.cw-header').waitFor();assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),`${width} ${path} overflow`)}await page.getByRole('button',{name:'Change appearance'}).click();await page.locator('#cw-more-panel:not([hidden])').waitFor();await page.keyboard.press('/');assert.equal(await page.locator('#ws-search').isHidden(),true);await page.keyboard.press('Escape');assert.equal(await page.locator('#cw-more-panel').isHidden(),true)}
assert.deepEqual(errors,[]);console.log('PASS shared Corbel shell, persistent theme and palette, core Vue pages, mobile/tablet navigation and overflow');await browser.close();
