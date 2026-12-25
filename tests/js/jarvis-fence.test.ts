import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createFence, installFence, letThrough } from '../../components/ui/jarvis-fence.ts';

/** A small stand-in for a browser window: fetch, XHR, forms, beacons and events. */
function fakeWindow() {
  const sent: string[] = [];
  const listeners: Record<string, ((e: any) => void)[]> = {};
  class XHR { __m = ''; __u = ''; handlers: Record<string, () => void> = {}; open(m: string, u: string) { this.__m = m; this.__u = u; } send() { sent.push('xhr ' + this.__m + ' ' + this.__u); } dispatchEvent(e: any) { this.handlers[e.type]?.(); } }
  class Form { attrs: Record<string, string> = {}; getAttribute(k: string) { return this.attrs[k] ?? null; } submit() { sent.push('form ' + this.attrs.method + ' ' + this.attrs.action); } }
  const win: any = {
    fetch: async (u: string, init?: RequestInit) => { sent.push('fetch ' + (init?.method || 'GET') + ' ' + u); return 'ok'; },
    XMLHttpRequest: XHR, HTMLFormElement: Form, ProgressEvent: class { type: string; constructor(t: string) { this.type = t; } },
    navigator: { sendBeacon: (u: string) => { sent.push('beacon ' + u); return true; } },
    location: { href: 'https://crm.test/admin/workspace/tasks' },
    addEventListener: (t: string, f: (e: any) => void) => { (listeners[t] ||= []).push(f); },
  };
  const fire = (t: string, e: any) => (listeners[t] || []).forEach((f) => f(e));
  return { win, sent, fire, XHR, Form };
}

const methods = ['POST', 'PUT', 'PATCH', 'DELETE', 'post'];

test('while Jarvis runs, every kind of save is held: fetch, XHR (axios), form submit, form.submit(), beacons', async () => {
  const { win, sent, fire, XHR, Form } = fakeWindow();
  const fence = createFence(['/admin/workspace/agent/pilot']);
  installFence(win, fence);
  fence.armed = true;

  for (const m of methods) {
    await assert.rejects(win.fetch('/admin/workspace/tasks', { method: m }));
    const x = new XHR(); let failed = false; x.handlers.error = () => { failed = true; }; x.open(m, '/admin/leads/1'); x.send(); await new Promise((r) => setTimeout(r, 5)); assert.ok(failed);
  }
  const f = new Form(); f.attrs = { method: 'post', action: '/admin/workspace/tasks' }; f.submit();
  assert.equal(win.navigator.sendBeacon('/admin/track'), false);
  let prevented = false;
  fire('submit', { target: f, submitter: null, preventDefault: () => { prevented = true; } });
  assert.ok(prevented);
  assert.deepEqual(sent, []);
  assert.equal(fence.held.length, methods.length * 2 + 3);
});

test('reads, Jarvis\'s own endpoints and an unarmed fence pass', async () => {
  const { win, sent } = fakeWindow();
  const fence = createFence(['https://crm.test/admin/workspace/agent/pilot/stream', undefined]);
  installFence(win, fence);
  fence.armed = true;
  await win.fetch('/admin/workspace/tasks');
  await win.fetch('/admin/workspace/agent/pilot/stream', { method: 'POST' });
  await win.fetch('/admin/workspace/agent/speak', { method: 'POST' });
  fence.armed = false;
  await win.fetch('/admin/workspace/tasks', { method: 'POST' });
  assert.equal(sent.length, 4);
  assert.equal(fence.held.length, 0);
});

test('an allowed step and the person\'s own clicks let saves through; Jarvis\'s synthetic clicks and the bar do not', async () => {
  const { win, sent, fire } = fakeWindow();
  const fence = createFence([]);
  installFence(win, fence);
  fence.armed = true;
  fence.passUntil = Date.now() + 1000;
  await win.fetch('/admin/workspace/tasks', { method: 'POST' });
  fence.passUntil = 0;
  fire('pointerdown', { isTrusted: false, target: { closest: () => null } });
  await assert.rejects(win.fetch('/x', { method: 'POST' }));
  fire('pointerdown', { isTrusted: true, target: { closest: (s: string) => (s === '#ws-pilot' ? {} : null) } });
  await assert.rejects(win.fetch('/x', { method: 'POST' }));
  fire('keydown', { isTrusted: true, target: { closest: () => null } });
  await win.fetch('/x', { method: 'POST' });
  assert.equal(sent.length, 2);
});

test('letThrough treats any method other than GET, HEAD and OPTIONS as a save', () => {
  const fence = createFence([]); fence.armed = true;
  for (const m of ['GET', 'head', 'OPTIONS']) assert.ok(letThrough(fence, m, '/a'));
  for (const m of ['POST', 'PUT', 'PATCH', 'DELETE', 'PROPFIND', '']) assert.equal(letThrough(fence, m || 'POST', '/a'), false);
});

test('a new fence on a window that already has one takes over without patching twice', async () => {
  const { win, sent } = fakeWindow();
  const a = createFence([]); const b = createFence([]);
  installFence(win, a); installFence(win, b);
  a.armed = true; b.armed = false;
  await win.fetch('/x', { method: 'POST' });
  assert.equal(sent.length, 1);
});

test('while Jarvis is acting, the person touching the page does not open the fence for him', async () => {
  const { win, sent, fire } = fakeWindow();
  const fence = createFence([]);
  installFence(win, fence);
  fence.armed = true;
  fence.actingUntil = Date.now() + 1000;
  fire('pointerdown', { isTrusted: true, target: { closest: () => null } });
  await assert.rejects(win.fetch('/admin/workspace/tasks', { method: 'POST' }));
  fence.actingUntil = 0;
  await win.fetch('/admin/workspace/tasks', { method: 'POST' });
  assert.equal(sent.length, 1);
});

test('the page\'s own housekeeping (timezone, dialer token) is never held', async () => {
  const { win, sent } = fakeWindow();
  const fence = createFence([]); installFence(win, fence); fence.armed = true;
  await win.fetch('/admin/workspace/preferences/timezone', { method: 'POST' });
  await win.fetch('/admin/workspace/phone/token', { method: 'POST' });
  assert.equal(sent.length, 2);
});
