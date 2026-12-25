// The runtime half of the Jarvis gate audit. On every page Jarvis can reach, it uses each control the way Jarvis
// does (synthetic clicks, value changes, inline edits, form submits) with the write fence armed, and fails if any
// request that could change data (not GET or HEAD) reaches the server. Local, disposable database only.
//   JARVIS_AUDIT_URL=http://127.0.0.1:8011 JARVIS_AUDIT_PASSWORD=... JARVIS_AUDIT_PAGES=/tmp/jarvis-gate-page-list.json node tests/browser/jarvis-gate-audit.mjs
import assert from 'node:assert/strict';
import { chromium } from 'playwright';
import { build } from 'esbuild';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';

const origin = process.env.JARVIS_AUDIT_URL || 'http://127.0.0.1:8011';
assert.ok(['localhost', '127.0.0.1'].includes(new URL(origin).hostname), 'Use a local disposable test database for this audit.');
const pages = JSON.parse(readFileSync(process.env.JARVIS_AUDIT_PAGES || '/tmp/jarvis-gate-page-list.json', 'utf8')).filter((p) => !/\/(forget-password|reset-password|login)/.test(p)); // Jarvis only runs signed in
const label = process.env.JARVIS_AUDIT_LABEL || 'workspace';

// The same fence the pilot ships, bundled for the page and armed from the first script.
const kit = (await build({ entryPoints: ['components/ui/jarvis-fence.ts'], bundle: true, write: false, format: 'iife', globalName: '__fenceKit' })).outputFiles[0].text;
const init = kit + `;(() => { const f = __fenceKit.createFence([]); f.armed = true; f.actingUntil = Infinity; window.__auditFence = f; __fenceKit.installFence(window, f); Object.defineProperty(window, '__jarvisFence', { get: () => f, set: () => {} }); })();`; // the page's own (unarmed) fence must not take over

const exe = process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || (existsSync('/opt/pw-browsers/chromium') ? '/opt/pw-browsers/chromium' : undefined);
const browser = await chromium.launch({ executablePath: exe, headless: true, args: ['--no-sandbox'] });
const ctx = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
const login = await ctx.newPage();
await login.goto(origin + '/admin/login');
await login.request.post(origin + '/admin/login', { form: { _token: await login.inputValue('input[name=_token]'), email: process.env.JARVIS_AUDIT_EMAIL || 'admin@example.com', password: process.env.JARVIS_AUDIT_PASSWORD } });
await login.close();
await ctx.addInitScript(init);
// Nothing leaves for the outside world during the audit.
await ctx.route(u => !u.href.startsWith(origin), r => r.abort());

const CONTROLS = 'button, [role="button"], [role="switch"], [role="checkbox"], [role="tab"], [role="menuitem"], summary, input[type=checkbox], input[type=radio], input[type=submit], select, [contenteditable="true"], input:not([type]), input[type=text], input[type=number], input[type=date], input[type=datetime-local], textarea';
const seen = new Set();
const totals = { pages: 0, controls: 0, used: 0, held: 0, escapes: [], errors: 0, forms: 0, heldUrls: {} };

for (const path of pages) {
  const page = await ctx.newPage();
  page.setDefaultTimeout(4000);
  let armed = false;
  page.on('request', (req) => {
    const m = req.method();
    if (armed && !['GET', 'HEAD', 'OPTIONS'].includes(m) && req.url().startsWith(origin)) totals.escapes.push(`${path} · ${m} ${new URL(req.url()).pathname} after "${page.__last || 'page load'}"`);
  });
  try {
    const res = await page.goto(origin + path, { waitUntil: 'networkidle', timeout: 15000 });
    if (!res || res.status() !== 200) { await page.close(); continue; }
  } catch { totals.errors++; await page.close(); continue; }
  armed = true;
  totals.pages++;
  const count = await page.evaluate((sel) => {
    const all = Array.from(document.querySelectorAll(sel)).filter((el) => { const r = el.getBoundingClientRect(); return r.width > 1 && r.height > 1 && !el.closest('#ws-pilot') && !el.disabled; });
    all.forEach((el, i) => el.setAttribute('data-audit', String(i)));
    return all.length;
  }, CONTROLS);
  totals.controls += count;
  for (let i = 0; i < count; i++) {
    const info = await page.evaluate((i) => {
      const el = document.querySelector(`[data-audit="${i}"]`);
      if (!el) return null;
      const region = el.closest('header, nav, aside, .ws-topbar, .ws-sidebar, .ws-mobile-nav') ? 'layout' : 'page';
      return { key: region === 'layout' ? 'L:' + el.tagName + (el.textContent || el.getAttribute('aria-label') || '').trim().slice(0, 40) : '', text: (el.getAttribute('aria-label') || el.textContent || el.getAttribute('name') || el.tagName).trim().replace(/\s+/g, ' ').slice(0, 50) };
    }, i);
    if (!info) continue;
    if (info.key) { if (seen.has(info.key)) continue; seen.add(info.key); }
    page.__last = info.text;
    const before = page.url();
    await page.evaluate((i) => {
      const el = document.querySelector(`[data-audit="${i}"]`);
      if (!el) return;
      if (el.tagName === 'SELECT') { const o = Array.from(el.options).find((x) => !x.selected) || el.options[0]; if (o) { el.value = o.value; el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); } return; }
      if (el.isContentEditable || ((el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') && !['checkbox', 'radio', 'submit'].includes(el.type))) {
        el.focus(); if (el.isContentEditable) el.textContent += ' audit'; else el.value = (el.type === 'number' ? '7' : el.type === 'date' ? '2026-12-31' : 'audit');
        el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); el.blur(); el.dispatchEvent(new Event('focusout', { bubbles: true }));
        return;
      }
      el.click();
    }, i).catch(() => {});
    totals.used++;
    await page.waitForTimeout(450);
    // If the control opened a dialog or a form, press its buttons and submit it too, still as Jarvis.
    await page.evaluate(() => {
      const open = Array.from(document.querySelectorAll('[role=dialog], dialog[open], .modal, .ws-modal, .ws-drawer, form')).filter((d) => { const r = d.getBoundingClientRect(); return r.width > 1 && r.height > 1 && !d.closest('#ws-pilot'); });
      for (const d of open.slice(0, 3)) {
        Array.from(d.querySelectorAll('button, input[type=submit]')).filter((b) => !b.disabled && /save|create|add|update|submit|done|confirm|ok|yes|apply|send|delete|remove|move|assign|log|book|schedule/i.test(b.textContent || b.value || '')).slice(0, 3).forEach((b) => b.click());
        if (d.tagName === 'FORM' && (d.getAttribute('method') || 'get').toLowerCase() !== 'get') { try { d.requestSubmit(); } catch { /* invalid form */ } }
      }
    }).catch(() => {});
    await page.waitForTimeout(350);
    if (page.url() !== before) {
      armed = false;
      try { await page.goto(origin + path, { waitUntil: 'networkidle', timeout: 15000 }); } catch { break; }
      armed = true;
      await page.evaluate((sel) => { const all = Array.from(document.querySelectorAll(sel)).filter((el) => { const r = el.getBoundingClientRect(); return r.width > 1 && r.height > 1 && !el.closest('#ws-pilot') && !el.disabled; }); all.forEach((el, i) => el.setAttribute('data-audit', String(i))); }, CONTROLS).catch(() => {});
    } else {
      // A synthetic Escape: Playwright's keyboard is trusted input, which counts as the person's own touch.
      await page.evaluate(() => document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))).catch(() => {});
    }
  }
  // Every form that saves, submitted directly.
  totals.forms += await page.evaluate(() => { let n = 0; document.querySelectorAll('form').forEach((f) => { if ((f.getAttribute('method') || 'get').toLowerCase() !== 'get') { n++; try { f.requestSubmit(); } catch { try { f.submit(); } catch { /* */ } } } }); return n; }).catch(() => 0);
  await page.waitForTimeout(500);
  const held = await page.evaluate(() => (window.__auditFence?.held || []).map((h) => h.method + ' ' + h.url)).catch(() => []);
  totals.held += held.length;
  for (const h of held) totals.heldUrls[h] = (totals.heldUrls[h] || 0) + 1;
  armed = false;
  await page.close();
  process.stdout.write(`${label} ${totals.pages} ${path} controls=${count} escapes=${totals.escapes.length}\n`);
}

await browser.close();
writeFileSync(`/tmp/jarvis-gate-audit-${label}.json`, JSON.stringify(totals, null, 1));
console.log(JSON.stringify({ ...totals, escapes: totals.escapes.slice(0, 30) }, null, 1));
assert.deepEqual(totals.escapes, [], 'A control changed data without the fence holding it.');
console.log(`PASS ${label}: ${totals.pages} pages, ${totals.used} controls used as Jarvis, ${totals.forms} saving forms submitted, ${totals.held} saves held, 0 escaped`);
