import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright';

// Exercise the actual checklist controls without a seeded account or network access.
const source = readFileSync('packages/Webkul/Workspace/src/Resources/views/partials/getting-started.blade.php', 'utf8');
const script = source.split('<script>')[1].split('</script>')[0];
const styles = readFileSync('resources/css/workspace-corbel.css', 'utf8');
const browser = await chromium.launch({ executablePath: '/usr/bin/chromium', args: ['--no-sandbox'] });
try {
    const page = await browser.newPage({ viewport: { width: 375, height: 812 } });
    await page.route('https://example.org/**', route => route.fulfill({
        contentType: 'text/html',
        body: `<style>${styles}</style><button data-ws-start-restore hidden>Resume</button>
            <section class="ws-start" data-ws-start="${new URL(route.request().url()).pathname}:1">
                <button data-ws-start-toggle>All steps</button><button data-ws-start-hide>Hide</button>
                <ol><li data-next>Connect calendar</li><li>Call</li></ol><script>${script}</script>
            </section>`,
    }));
    await page.goto('https://example.org/first');
    assert.equal(await page.locator('li:visible').count(), 1);
    await page.click('[data-ws-start-toggle]');
    assert.equal(await page.locator('li:visible').count(), 2);
    await page.click('[data-ws-start-hide]');
    await page.reload();
    assert.ok(await page.isVisible('[data-ws-start-restore]'));
    await page.goto('https://example.org/second');
    assert.ok(await page.isVisible('[data-ws-start]'));
    await page.goto('https://example.org/first');
    await page.click('[data-ws-start-restore]');
    await page.reload();
    assert.ok(await page.isVisible('[data-ws-start]'));
} finally {
    await browser.close();
}
