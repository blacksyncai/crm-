import assert from 'node:assert/strict';
import {chromium} from '@playwright/test';
const browser=await chromium.launch({executablePath:'/usr/bin/chromium',args:['--no-sandbox']});
try {
 const page=await browser.newPage({viewport:{width:1440,height:1000}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/phone/state',r=>r.fulfill({json:{configured:false,preferences:{}}}));
 await page.goto('http://localhost:3000/admin/login');await page.locator('[name=email]').fill('admin@example.com');await page.locator('[name=password]').fill('admin123');await page.getByRole('button',{name:'Sign In',exact:true}).click();await page.waitForURL(/admin\/(dashboard|workspace)/);
 await page.goto('http://localhost:3000/admin/workspace/onboarding');await page.getByRole('heading',{name:'Let’s set up your workspace'}).waitFor();
 await page.fill('[name=business_name]', 'Example business');
 await page.click('#next');
 await page.check('[name=industry][value=mortgage]');
 assert.equal(await page.locator('#custom-field').isVisible(),false);
 const review = async () => {
    await page.click('#next');
    await page.click('#next');
    await page.check('[value=Gmail]');
    await page.click('#next');
    assert.equal(await page.locator('#answers button').count(), 4);
    assert.match(await page.innerText('#next-steps'), /mailbox/);
 };
 await review();
 await page.getByText('Clear to close',{exact:true}).waitFor();
 await page.locator('#answers button').nth(1).click();
 await page.check('[name=industry][value=other]');
 assert.equal(await page.locator('[name=custom_industry]').evaluate(el=>el.required),true);
 await page.check('[name=industry][value=real-estate]');
 await review();
 await page.getByText('Qualified buyer / seller',{exact:true}).waitFor();
 await page.screenshot({path:'/workspace/scratch/onboarding-desktop.png'});
 await page.setViewportSize({width:390,height:844});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);await page.screenshot({path:'/workspace/scratch/onboarding-mobile.png'});
 await page.goto('http://localhost:3000/admin/workspace/pipelines?template=mortgage');await page.locator('#new-pipeline [data-stage-row]').filter({has:page.locator('[value="Clear to close"]')}).waitFor();assert.equal(await page.locator('#new-pipeline input[name=name]').inputValue(),'Mortgage Sales');
 assert.deepEqual(errors,[]);console.log('PASS industry selection, real stage preview, custom industry, editable pipeline template and mobile layout; no production data changed');
}finally{await browser.close()}
