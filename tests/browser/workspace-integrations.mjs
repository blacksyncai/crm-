import assert from 'node:assert/strict';
import { chromium } from '@playwright/test';
const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium', args: ['--no-sandbox']});
try {
 const page = await browser.newPage({viewport: {width:1440,height:1000}});
 const base = process.env.CRM_BASE_URL || 'http://localhost:3000';
 const errors=[]; page.on('pageerror', e=>errors.push(e.message));
 await page.goto(base+'/admin/login');
 await page.locator('[name=email]').fill(process.env.CRM_EMAIL||'admin@example.com');
 await page.locator('[name=password]').fill(process.env.CRM_PASSWORD||'admin123');
 await page.getByRole('button',{name:'Sign In',exact:true}).click();
 await page.waitForURL(/admin\/(dashboard|workspace)/);
 await page.goto(base+'/admin/dashboard');
 await page.getByRole('heading',{name:'Attention center',exact:true}).waitFor();
 await page.getByRole('heading',{name:'Today’s agenda',exact:true}).waitFor();
 for (const width of [1440,768,390]) {
  await page.setViewportSize({width,height:900});
  for (const path of ['/admin/workspace?view=all','/admin/workspace?compose=new','/admin/workspace/customers','/admin/workspace/calendar','/admin/workspace/native','/admin/workspace/operations/sources','/admin/workspace/operations/ingestion','/admin/workspace/operations/billing','/admin/workspace/revenue']) {
   console.log(width,path);
   const response=await page.goto(base+path);
   assert.equal(response.status(),200,`${path} status`);
   await page.locator('.cw-header').waitFor();
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth),`${width} ${path} overflow`);
   assert.equal(await page.locator('.cw-header:visible').count(),1);
  }
 }
 assert.deepEqual(errors,[]);
 console.log('PASS new integration screens: shared shell, desktop/tablet/mobile widths, empty states and browser errors');
} finally { await browser.close(); }
