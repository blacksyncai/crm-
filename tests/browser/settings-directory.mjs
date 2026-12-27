import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright';

const directory = 'packages/Webkul/Workspace/src/Resources/views/';
const script = file => readFileSync(directory + file + '.blade.php', 'utf8')
    .split('<script>').find(part => part.includes('const nav = input.closest') || part.includes('const nav = document.currentScript.parentElement')).split('</script>')[0];
const browser = await chromium.launch({ executablePath: '/usr/bin/chromium', args: ['--no-sandbox'] });
try {
    for (const width of [375, 800, 1440]) {
        const page = await browser.newPage({ viewport: { width, height: 850 } });
        await page.setContent(`<style>${readFileSync('resources/css/workspace-corbel.css', 'utf8')}</style>
            <body class="cb-workspace"><nav class="ws-settings-nav">
            <button class="ws-settings-toggle">Settings <span></span></button>
            <div id="ws-settings-directory"><input type="search">
            <section><h2>Communication</h2><a>Email</a></section>
            <details><summary>Advanced</summary><a>Sync health</a></details>
            <p role="status" hidden>No results</p></div>
            <script>${script('settings/_layout')}</script></nav>
            <section class="cw-more-panel"><input data-cw-more-filter>
            <nav class="cw-more-nav"><div class="cw-more-group"><h3>Automation</h3>
            <div><a href="/workflow">Workflows<small>Follow-up steps</small></a>
            <a href="/voice">Voice agents</a></div></div><p data-cw-more-none hidden></p></nav></section>
            <script>${script('partials/corbel-navigation')}</script>`);
        if (width <= 850) await page.locator('.ws-settings-toggle').evaluate(button => button.click());
        await page.fill('.ws-settings-nav input', 'sync health');
        assert.equal(await page.locator('.ws-settings-nav a:visible').innerText(), 'Sync health');
        await page.fill('.ws-settings-nav input', '');
        assert.equal(await page.locator('details[open]').count(), 0);
        await page.fill('[data-cw-more-filter]', 'follow-up steps');
        assert.equal(await page.locator('.cw-more-nav a:visible').count(), 1);
        await page.close();
    }
} finally {
    await browser.close();
}
