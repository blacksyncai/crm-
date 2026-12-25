import * as React from 'react';
import { Check, Hand, HelpCircle, ListChecks, MessageSquare, Mic, Square, Undo2, X } from 'lucide-react';
import { stageTo } from '@/components/ui/agent-dock';
import { createFence, installFence } from '@/components/ui/jarvis-fence';
import { silence } from '@/components/ui/jarvis-voice';

/**
 * Jarvis on screen: a small bar at the top of the CRM that can be dragged anywhere, with its own cursor that moves,
 * clicks and types through the CRM while you watch. Jarvis sees each page as a numbered list of its controls (like
 * an accessibility tree), the server proposes one action at a time, and its policy decides whether that action runs,
 * waits for your Allow (anything that sends, deletes, spends, calls or invites), or is refused. Stop ends it at once.
 */
export interface PilotConfig { pilotUrl: string; pilotStreamUrl?: string; pilotApplyUrl?: string; pilotUndoUrl?: string; speakUrl?: string; transcribeUrl?: string | null; voice?: boolean; aiReady: boolean; userName: string }

type Action = { type: 'click' | 'type' | 'select' | 'navigate' | 'scroll' | 'done' | 'ask' | 'change'; target: number | null; text: string; url: string };
interface Rec { kind: string; name: string; label: string; detail: string | null; url: string }
interface ChangeLine { label: string; from?: string; to: string }
interface Change { kind: string; title: string; lines: ChangeLine[]; token: string; url?: string | null }
interface Applied { message: string; audit_id: number | null; url?: string | null; undone?: boolean }
interface Step { say: string; action: Action; gate: 'run' | 'confirm' | 'blocked'; why: string | null; target: { id: number; label: string } | null; step: number; limit?: number; notes?: string[]; records?: Rec[]; looked?: string[]; cap?: boolean; change?: Change; speak?: string; ms?: number; open?: string[] }
interface Run { goal: string; done: { action: Action; result: string }[]; status: 'running' | 'confirm' | 'finished' | 'stopped' | 'error'; caption: string; pending?: Step | null; answer?: string; headline?: string; notes?: string[]; records?: Rec[]; count?: number; limit?: number; stretches?: number; cap?: boolean; started?: number; seconds?: number; trail?: string[]; applied?: Applied[]; voice?: boolean }

export const BRIEF_GOAL = 'Brief me: today\'s plan from the CRM, ranked, with links.';

/** The records worth linking under an answer: the ones it names, else the first few found. */
function linksFor(answer: string, records: Rec[] = []): Rec[] {
  const text = answer.toLowerCase();
  const named = records.filter((r) => r.name && text.includes(r.name.toLowerCase().slice(0, 18)));
  // One link per record: a lead page beats the deal behind it when both carry the same name.
  const pool = (named.length ? named : records).filter((r, i, all) => all.findIndex((x) => x.url === r.url) === i);
  return pool.filter((r) => !(r.kind === 'deal' && pool.some((x) => x.kind === 'lead' && x.name === r.name))).slice(0, 8);
}
/** Answers may carry **bold** from the model: show it bold, never the stars. */
function rich(text: string): React.ReactNode[] {
  return text.split(/(\*\*[^*]+\*\*)/g).map((part, i) => (part.startsWith('**') && part.endsWith('**') ? <b key={i}>{part.slice(2, -2)}</b> : part.replace(/\*\*/g, '')));
}
const ERROR_TITLE = /^(404|403|419|500|503)\b|not found|server error|page expired|forbidden/i;

const RUN_KEY = 'ws-pilot-run';
const POS_KEY = 'ws-pilot-pos';
const HANDS_FREE_KEY = 'ws-jarvis-hands-free';
const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
const wait = (ms: number) => new Promise((r) => setTimeout(r, ms));
const SELECTOR = 'a[href], button, input, select, textarea, summary, [role="button"], [role="link"], [role="tab"], [role="menuitem"], [contenteditable="true"]';

/** The page Jarvis is working on: the staged CRM frame when one is showing, else this page. */
function surface(): { doc: Document; win: Window; dx: number; dy: number; frame: HTMLIFrameElement | null } {
  const frame = document.getElementById('ws-stage') as HTMLIFrameElement | null;
  if (frame && document.documentElement.classList.contains('ws-stage-on') && frame.contentDocument?.body) {
    const r = frame.getBoundingClientRect();
    return { doc: frame.contentDocument, win: frame.contentWindow as Window, dx: r.left, dy: r.top, frame };
  }
  return { doc: document, win: window, dx: 0, dy: 0, frame: null };
}

function labelOf(el: Element): string {
  const e = el as HTMLElement & { value?: string; placeholder?: string; name?: string };
  const aria = e.getAttribute('aria-label') || e.getAttribute('title') || '';
  const own = (e.innerText || e.textContent || '').replace(/\s+/g, ' ').trim();
  const field = e.tagName === 'INPUT' || e.tagName === 'TEXTAREA' || e.tagName === 'SELECT';
  let text = field ? (e.placeholder || aria || e.name || '') : (own || aria || (e.tagName === 'INPUT' ? e.value || '' : ''));
  if (field && e.id) { const l = e.ownerDocument.querySelector(`label[for="${CSS.escape(e.id)}"]`); if (l) text = (l.textContent || '').trim() + (text ? ' · ' + text : ''); }
  if (field && !text) { const l = e.closest('label'); if (l) text = (l.textContent || '').replace(/\s+/g, ' ').trim(); }
  return text.slice(0, 90);
}

/** Numbered controls on screen plus a little visible text: what Jarvis "sees". */
function snapshot() {
  const { doc, win } = surface();
  doc.querySelectorAll('[data-jarvis-id]').forEach((n) => n.removeAttribute('data-jarvis-id'));
  const vh = win.innerHeight;
  const all = Array.from(doc.querySelectorAll(SELECTOR)).filter((el) => {
    const h = el as HTMLElement;
    if (h.closest('#ws-agent, #ws-pilot, [aria-hidden="true"], [hidden]') || (h as HTMLButtonElement).disabled) return false;
    if ((h as HTMLInputElement).type === 'hidden') return false;
    const r = h.getBoundingClientRect();
    if (r.width < 2 || r.height < 2) return false;
    const s = win.getComputedStyle(h);
    return s.visibility !== 'hidden' && s.display !== 'none' && Number(s.opacity) > 0.05;
  });
  // On-screen controls first, then the rest of the page.
  all.sort((a, b) => Number(b.getBoundingClientRect().top < vh && b.getBoundingClientRect().bottom > 0) - Number(a.getBoundingClientRect().top < vh && a.getBoundingClientRect().bottom > 0));
  const elements = all.slice(0, 160).map((el, i) => {
    const id = i + 1;
    el.setAttribute('data-jarvis-id', String(id));
    const h = el as HTMLElement & { type?: string; value?: string };
    const form = h.closest('form');
    const href = h.tagName === 'A' ? (h.getAttribute('href') || '') : '';
    let path = '';
    try { if (href && !href.startsWith('#') && !href.startsWith('javascript')) { const u = new URL(href, doc.baseURI); path = u.origin === location.origin ? u.pathname + u.search : u.href; } } catch { /* ignore */ }
    return {
      id, tag: h.tagName.toLowerCase(), role: h.getAttribute('role') || '', label: labelOf(h), type: (h.type || '').toLowerCase(), href: path,
      value: h.tagName === 'SELECT' ? ((h as unknown as HTMLSelectElement).selectedOptions[0]?.text || '') : (h.type === 'password' ? '' : (h.tagName === 'INPUT' || h.tagName === 'TEXTAREA' ? (h.value || '').slice(0, 60) : '')),
      form: form ? (form.getAttribute('action') || '').replace(location.origin, '').slice(0, 60) : '', method: form ? (form.getAttribute('method') || 'GET').toUpperCase() : '',
      submit: !!form && (h.type === 'submit' || (h.tagName === 'BUTTON' && !h.getAttribute('type'))),
      action: h.tagName === 'A' && (h.hasAttribute('data-method') || /^#|^javascript/i.test(href)),
      options: h.tagName === 'SELECT' ? Array.from((h as unknown as HTMLSelectElement).options).map((o) => o.text.trim()).slice(0, 25) : [],
    };
  });
  const main = doc.querySelector('main, .ws-main, .ws-content, #app') as HTMLElement | null;
  const text = ((main || doc.body).innerText || '').replace(/\n{3,}/g, '\n\n').slice(0, 6000);
  return { path: (surface().win.location.pathname + surface().win.location.search).replace(/[?&]stage=1/, ''), title: doc.title, text, elements };
}

/** One pilot step as server-sent events: progress lines while the server works, then the step. */
async function streamStep(url: string, body: unknown, onEvent: (event: string, data: Record<string, unknown>) => void): Promise<Step> {
  const r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'text/event-stream', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) });
  if (!r.ok || !r.body) {
    const data = await r.json().catch(() => ({}));
    throw new Error(data.message || (r.status === 429 ? 'Too many steps in a row. Give me a few seconds.' : 'Something went wrong.'));
  }
  const reader = r.body.getReader();
  const decoder = new TextDecoder();
  let buffer = '';
  for (;;) {
    const { value, done } = await reader.read();
    buffer += decoder.decode(value || new Uint8Array(), { stream: !done });
    let at: number;
    while ((at = buffer.indexOf('\n\n')) >= 0) {
      const chunk = buffer.slice(0, at); buffer = buffer.slice(at + 2);
      const line = chunk.split('\n').find((l) => l.startsWith('data:'));
      if (!line) continue;
      let data: Record<string, unknown>;
      try { data = JSON.parse(line.slice(5)); } catch { continue; }
      if (data.t === 'step') return data as unknown as Step;
      if (data.t === 'error') throw new Error(String(data.message || 'Something went wrong.'));
      onEvent(String(data.t), data);
    }
    if (done) break;
  }
  throw new Error('The step ended without an answer.');
}

async function post(url: string, body: unknown) {
  const r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) });
  const data = await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(data.message || (r.status === 429 ? 'Too many steps in a row. Give me a few seconds.' : 'Something went wrong.'));
  return data;
}

function setValue(el: HTMLInputElement | HTMLTextAreaElement, value: string) {
  const proto = el.tagName === 'TEXTAREA' ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
  const setter = Object.getOwnPropertyDescriptor(proto, 'value')?.set;
  setter ? setter.call(el, value) : (el.value = value);
  el.dispatchEvent(new Event('input', { bubbles: true }));
  el.dispatchEvent(new Event('change', { bubbles: true }));
}

export function JarvisPilot({ config }: { config: PilotConfig }) {
  const [run, setRunState] = React.useState<Run | null>(() => { try { return JSON.parse(sessionStorage.getItem(RUN_KEY) || 'null'); } catch { return null; } });
  const [goal, setGoal] = React.useState('');
  const [pos, setPos] = React.useState<{ x: number; y: number } | null>(() => { try { return JSON.parse(localStorage.getItem(POS_KEY) || 'null'); } catch { return null; } });
  const [cursor, setCursor] = React.useState<{ x: number; y: number; click: number; ring: DOMRect | null; on: boolean }>({ x: window.innerWidth / 2, y: 80, click: 0, ring: null, on: false });
  const [mic, setMic] = React.useState<'off' | 'on' | 'busy'>('off');
  const [talking, setTalking] = React.useState(false);
  const [help, setHelp] = React.useState(false);
  // Hands-free is the default: after a spoken answer he listens again. Tap-to-talk stays one switch away.
  const [handsFree, setHandsFree] = React.useState(() => { try { return localStorage.getItem(HANDS_FREE_KEY) !== '0'; } catch { return true; } });
  const handsFreeRef = React.useRef(handsFree);
  const convo = React.useRef(false);
  const player = React.useRef<HTMLAudioElement | null>(null);
  const sayGen = React.useRef(0);
  const runRef = React.useRef(run);
  const looping = React.useRef(false);
  const recorder = React.useRef<MediaRecorder | null>(null);
  const bar = React.useRef<HTMLDivElement>(null);
  const audio = React.useRef<HTMLAudioElement | null>(null);
  const bargeIn = React.useRef<(() => void) | null>(null);
  const pressed = React.useRef(0);
  // Holds back any save the page tries to make during a Jarvis step that was not allowed (see jarvis-fence.ts).
  const fence = React.useRef(createFence([config.pilotUrl, config.pilotStreamUrl, config.pilotApplyUrl, config.pilotUndoUrl, config.speakUrl, config.transcribeUrl || undefined]));
  const heldSeen = React.useRef(0);
  const lastStep = React.useRef<Step | null>(null);

  const setRun = React.useCallback((next: Run | null) => {
    runRef.current = next; setRunState(next);
    fence.current.armed = !!next && ['running', 'confirm'].includes(next.status);
    try { next ? sessionStorage.setItem(RUN_KEY, JSON.stringify(next)) : sessionStorage.removeItem(RUN_KEY); } catch { /* ignore */ }
  }, []);
  const patch = (p: Partial<Run>) => runRef.current && setRun({ ...runRef.current, ...p });

  /** Stop talking at once: Zee pressed the mic, started speaking, or stopped the run. */
  const hush = React.useCallback(() => {
    sayGen.current += 1;
    if (audio.current) { audio.current.pause(); audio.current = null; }
    if ('speechSynthesis' in window) window.speechSynthesis.cancel();
    bargeIn.current?.(); bargeIn.current = null;
    setTalking(false);
  }, []);

  const speak = React.useCallback(async (text: string, listen = false) => {
    if (!text) { if (listen) listenAgain(); return; }
    hush();
    const gen = sayGen.current;
    try {
      if (config.voice && config.speakUrl) {
        const r = await fetch(config.speakUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify({ text }) });
        if (r.status === 200) {
          const blob = await r.blob();
          if (gen !== sayGen.current) return;
          // One player, unlocked by the first tap: phones refuse sound that starts after a network wait otherwise.
          const a = player.current || (player.current = new Audio());
          a.src = URL.createObjectURL(blob);
          audio.current = a; setTalking(true);
          const mine = () => gen === sayGen.current && audio.current === a;
          a.onended = () => { if (mine()) { hush(); if (listen) listenAgain(); } };
          a.onerror = () => { if (mine()) { hush(); if (listen) listenAgain(); } };
          try { await a.play(); } catch { if (mine()) { hush(); speakAloud(text, listen); } return; }
          // He was asked by voice: listen while he talks, and go quiet the moment Zee speaks over him.
          if (listen) {
            const off = await watchVoice(() => { if (mine()) { hush(); startListening(); } });
            if (mine()) bargeIn.current = off; else off();
          }
          return;
        }
      }
      if (gen === sayGen.current) speakAloud(text, listen);
    } catch { setTalking(false); if (listen) listenAgain(); /* sound is optional */ }
  }, [config.voice, config.speakUrl, hush]);

  /** The browser's own voice, when the CRM's voice is off or fails. */
  const speakAloud = (text: string, listen: boolean) => {
    if (!('speechSynthesis' in window)) { if (listen) listenAgain(); return; }
    const gen = sayGen.current;
    const u = new SpeechSynthesisUtterance(text);
    let over = false;
    const end = () => { if (over) return; over = true; setTalking(false); if (listen && gen === sayGen.current) listenAgain(); };
    u.onend = end; u.onerror = end; setTalking(true);
    window.speechSynthesis.speak(u);
    // Some browsers never report the end: don't leave the stop button up.
    window.setTimeout(() => { if (!window.speechSynthesis.speaking) end(); }, 1500 + text.length * 90);
  };

  /** Hands-free: once he has answered, listen for the next thing (unless the conversation ended or a run is waiting). */
  const listenAgain = () => {
    if (!handsFreeRef.current || !convo.current) return;
    window.setTimeout(() => {
      const r = runRef.current;
      if (convo.current && !recorder.current && (!r || !['running', 'confirm'].includes(r.status))) startListening(true);
    }, 350);
  };

  /** Call from a tap: lets the bar's player and the browser voice make sound later, after a network wait. */
  const unlock = React.useCallback(() => {
    try {
      const a = player.current || (player.current = new Audio());
      if (a.paused && !audio.current) { a.src = silence(); void a.play().catch(() => undefined); }
    } catch { /* ignore */ }
    try { if ('speechSynthesis' in window && !window.speechSynthesis.speaking) window.speechSynthesis.speak(new SpeechSynthesisUtterance('')); } catch { /* ignore */ }
  }, []);
  React.useEffect(() => {
    const first = () => unlock();
    window.addEventListener('pointerdown', first, { once: true, capture: true });
    window.addEventListener('keydown', first, { once: true, capture: true });
    return () => { window.removeEventListener('pointerdown', first, { capture: true }); window.removeEventListener('keydown', first, { capture: true }); };
  }, [unlock]);
  React.useEffect(() => { handsFreeRef.current = handsFree; try { localStorage.setItem(HANDS_FREE_KEY, handsFree ? '1' : '0'); } catch { /* ignore */ } if (!handsFree) convo.current = false; }, [handsFree]);

  /** Skydive-style: before opening a page, glide the cursor to the menu link for it and tap it. */
  const pointAt = async (url: string) => {
    let path = '';
    try { path = new URL(url, location.origin).pathname; } catch { return; }
    const links = Array.from(document.querySelectorAll('a[href]')) as HTMLAnchorElement[];
    const seen = (el: HTMLElement) => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0 && r.top >= 0 && r.bottom <= window.innerHeight && !el.closest('#ws-pilot, .ws-pilot-sheet'); };
    const match = links.find((a) => { try { return new URL(a.href).pathname === path && seen(a); } catch { return false; } })
      || links.filter((a) => { try { const p = new URL(a.href).pathname; return p.length > 7 && path.startsWith(p + '/') && seen(a); } catch { return false; } }).sort((x, y) => y.pathname.length - x.pathname.length)[0];
    if (match) {
      const r = match.getBoundingClientRect();
      setCursor((c) => ({ ...c, on: true, x: r.left + Math.min(r.width / 2, 28), y: r.top + r.height / 2, ring: new DOMRect(r.left, r.top, r.width, r.height) }));
      await wait(620);
      setCursor((c) => ({ ...c, click: c.click + 1 }));
      await wait(180);
    } else {
      setCursor((c) => ({ ...c, on: true, x: window.innerWidth / 2, y: Math.min(160, window.innerHeight / 3), ring: null }));
      await wait(400);
    }
  };

  /** Glide the cursor to a control, ring it, then act on it. */
  const perform = React.useCallback(async (step: Step, allowed = false): Promise<string> => {
    const f = fence.current;
    installFence(surface().win as Window & typeof globalThis, f);
    if (allowed) f.passUntil = Number.POSITIVE_INFINITY; else f.actingUntil = Number.POSITIVE_INFINITY;
    lastStep.current = step;
    try {
      const result = await act(step);
      installFence(surface().win as Window & typeof globalThis, f);
      const title = surface().doc.title || '';
      return ERROR_TITLE.test(title) ? 'page failed: ' + title.slice(0, 80) : result;
    } catch (e) {
      return 'failed: ' + (e instanceof Error ? e.message : 'unknown error').slice(0, 120);
    } finally {
      if (allowed) { f.passUntil = Date.now() + 2500; heldSeen.current = f.held.length; } else f.actingUntil = Date.now() + 2500;
    }
  }, []);

  /** A save the page tried during a step nobody allowed: put that step in front of the person as an Allow. */
  const heldGate = (step: Step | null): boolean => {
    const f = fence.current;
    if (!step || f.held.length <= heldSeen.current) return false;
    // Opening a page clicks nothing: what that page sends by itself as it loads stays held, quietly.
    if (step.action.type === 'navigate') { heldSeen.current = f.held.length; return false; }
    const h = f.held[f.held.length - 1];
    heldSeen.current = f.held.length;
    patch({ status: 'confirm', pending: { ...step, gate: 'confirm', why: 'This saves a change (' + h.method + ' ' + h.url + '). Nothing was saved yet.' } });
    return true;
  };

  const act = async (step: Step): Promise<string> => {
    const a = step.action;
    if (a.type === 'navigate') {
      await pointAt(a.url);
      setCursor((c) => ({ ...c, ring: null }));
      const s = surface();
      const loaded = s.frame ? new Promise((r) => { s.frame!.addEventListener('load', r, { once: true }); setTimeout(r, 8000); }) : null;
      if (!stageTo(a.url)) { location.assign(a.url); await wait(10000); }
      await (loaded || new Promise((r) => { const f = document.getElementById('ws-stage'); f ? f.addEventListener('load', r, { once: true }) : r(null); setTimeout(r, 8000); }));
      await wait(700);
      return 'opened ' + a.url;
    }
    const s = surface();
    const el = s.doc.querySelector(`[data-jarvis-id="${a.target}"]`) as HTMLElement | null;
    if (!el) return 'control not found';
    el.scrollIntoView({ block: 'center', behavior: 'smooth' });
    await wait(350);
    const r = el.getBoundingClientRect();
    const ring = new DOMRect(r.left + s.dx, r.top + s.dy, r.width, r.height);
    setCursor((c) => ({ ...c, on: true, x: ring.left + Math.min(ring.width / 2, 40), y: ring.top + ring.height / 2, ring }));
    await wait(650);
    if (a.type === 'scroll') return 'scrolled';
    if (a.type === 'click') {
      setCursor((c) => ({ ...c, click: c.click + 1 }));
      await wait(180);
      const before = s.win.location.href;
      el.focus(); el.click();
      await wait(900);
      return surface().win.location.href !== before ? 'clicked, page changed' : 'clicked';
    }
    if (a.type === 'type') {
      const field = el as HTMLInputElement;
      field.focus(); setValue(field, '');
      for (const ch of a.text) { setValue(field, field.value + ch); await wait(18); }
      const form = field.closest('form');
      if (form && (form.getAttribute('method') || 'GET').toUpperCase() === 'GET' && (field.type === 'search' || field.name === 'q')) { await wait(300); form.requestSubmit(); await wait(1200); }
      await wait(500);
      return 'typed';
    }
    if (a.type === 'select') {
      const sel = el as HTMLSelectElement;
      const opt = Array.from(sel.options).find((o) => o.text.trim().toLowerCase() === a.text.trim().toLowerCase() || o.value === a.text);
      if (!opt) return 'no such option';
      sel.value = opt.value; sel.dispatchEvent(new Event('change', { bubbles: true }));
      await wait(800);
      return 'selected ' + opt.text.trim();
    }
    return 'nothing to do';
  };

  const loop = React.useCallback(async () => {
    if (looping.current) return;
    looping.current = true;
    try {
      while (runRef.current?.status === 'running') {
        const current = runRef.current;
        if (heldGate(lastStep.current)) break; // a save held after the last step (an autosave, a debounce)
        let step: Step;
        try {
          patch({ caption: current.done.length ? 'Thinking about the next step' : 'Looking through your CRM' });
          const body = { goal: current.goal, page: snapshot(), done: current.done.slice(-12), notes: current.notes || [], count: current.count || 0, stretches: current.stretches || 0 };
          step = config.pilotStreamUrl
            ? await streamStep(config.pilotStreamUrl, body, (event, data) => {
              if (event === 'look' && data.text && runRef.current?.status === 'running') patch({ caption: String(data.text), trail: [...(runRef.current?.trail || []), String(data.text)].slice(-4) });
              if (event === 'think' && Number(data.turn) > 1 && runRef.current?.status === 'running') patch({ caption: 'Putting it together' });
            })
            : await post(config.pilotUrl, body);
        } catch (e) {
          // One retry after a pause: a slow model or a dropped request should not end the run.
          const fails = (runRef.current?.done.filter((d) => d.result.startsWith('server:')).length || 0);
          if (fails < 2 && runRef.current?.status === 'running') { patch({ done: [...(runRef.current?.done || []), { action: { type: 'scroll', target: null, text: '', url: '' }, result: 'server: ' + (e instanceof Error ? e.message : 'error') }] }); await wait(2500); continue; }
          patch({ status: 'error', caption: e instanceof Error ? e.message : 'Something went wrong.' }); break;
        }
        if (runRef.current?.status !== 'running') break;
        const merged = [...(runRef.current?.records || []), ...(step.records || [])].filter((r, i, all) => all.findIndex((x) => x.url === r.url) === i).slice(-60);
        patch({ caption: step.say, notes: step.notes || current.notes, records: merged, count: step.step, limit: step.limit || current.limit });
        if (step.action.type === 'done' && step.open?.length) {
          // Open each record in turn without a model turn per record, and stay on the last one.
          for (const [i, url] of step.open.entries()) {
            if (runRef.current?.status !== 'running') break;
            patch({ caption: 'Opening ' + (i + 1) + ' of ' + step.open.length });
            const s = surface();
            const loaded = s.frame ? new Promise((r) => { s.frame!.addEventListener('load', r, { once: true }); setTimeout(r, 6000); }) : null;
            await pointAt(url);
            if (!stageTo(url)) break;
            setCursor((c) => ({ ...c, ring: null }));
            await (loaded || new Promise((r) => { const f = document.getElementById('ws-stage'); f ? f.addEventListener('load', r, { once: true }) : r(null); setTimeout(r, 6000); }));
            await wait(i === step.open.length - 1 ? 150 : 350);
          }
          if (runRef.current?.status !== 'running') break;
        }
        if (step.action.type === 'done' || step.action.type === 'ask') {
          const seconds = runRef.current?.started ? Math.round((Date.now() - runRef.current.started) / 100) / 10 : undefined;
          patch({ status: 'finished', answer: step.action.text || step.say, headline: step.speak, caption: step.action.type === 'ask' ? 'Needs you' : 'Done', cap: !!step.cap, seconds });
          setCursor((c) => ({ ...c, ring: null }));
          window.setTimeout(() => setCursor((c) => (runRef.current && ['running', 'confirm'].includes(runRef.current.status) ? c : { ...c, on: false })), 1600);
          speak(step.speak || step.action.text || step.say, !!runRef.current?.voice);
          break;
        }
        if (step.gate === 'blocked') { patch({ done: [...current.done, { action: step.action, result: 'refused: ' + (step.why || 'not allowed') }] }); continue; }
        if (step.gate === 'confirm') {
          const s = surface();
          const el = step.target ? s.doc.querySelector(`[data-jarvis-id="${step.target.id}"]`) as HTMLElement | null : null;
          if (el) { const r = el.getBoundingClientRect(); const ring = new DOMRect(r.left + s.dx, r.top + s.dy, r.width, r.height); setCursor((c) => ({ ...c, on: true, x: ring.left + 20, y: ring.top + ring.height / 2, ring })); }
          patch({ status: 'confirm', pending: step });
          if (runRef.current?.voice) speak(step.change ? 'I need your OK: ' + step.change.title + '.' : 'I need your OK for that step.');
          break;
        }
        const result = await perform(step);
        if (heldGate(step)) break;
        patch({ done: [...(runRef.current?.done || []), { action: step.action, result }] });
      }
    } finally { looping.current = false; }
  }, [config.pilotUrl, perform, speak]);

  React.useEffect(() => { if (run?.status === 'running') { const t = setTimeout(loop, 600); return () => clearTimeout(t); } return undefined; }, []); // resume after a reload
  React.useEffect(() => {
    // Keep the fence on this page and on whatever CRM page is staged in the frame (it reloads as Jarvis moves).
    fence.current.armed = !!runRef.current && ['running', 'confirm'].includes(runRef.current.status);
    const put = () => { installFence(window as Window & typeof globalThis, fence.current); try { installFence(surface().win as Window & typeof globalThis, fence.current); } catch { /* frame not ready */ } };
    put();
    const t = window.setInterval(put, 400);
    return () => window.clearInterval(t);
  }, []);
  React.useEffect(() => {
    const key = (e: KeyboardEvent) => { if (e.key === 'Escape' && runRef.current && ['running', 'confirm'].includes(runRef.current.status)) stop(); };
    window.addEventListener('keydown', key);
    return () => window.removeEventListener('keydown', key);
  });

  const start = (text: string, voice = false) => {
    const g = text.trim();
    if (/^(help|\?|how (do i|to|can i) use (you|jarvis|this)\??|what can (you|jarvis) do\??)$/i.test(g)) { setGoal(''); setHelp(true); return; }
    if (voice && /^(that'?s (all|it)|thanks?( you)?( jarvis)?|thank you|stop( listening)?|bye|goodbye|never ?mind)[.!]?$/i.test(g)) { convo.current = false; hush(); return; }
    if (!g || !config.aiReady) return;
    if (voice) convo.current = handsFreeRef.current;
    setHelp(false);
    hush();
    setGoal('');
    setRun({ goal: g, done: [], status: 'running', caption: 'Looking at the screen', pending: null, notes: [], records: [], count: 0, stretches: 0, started: Date.now(), trail: [], applied: [], voice });
    setTimeout(loop, 50);
  };
  const stop = () => { convo.current = false; hush(); patch({ status: 'stopped', caption: 'Stopped', pending: null }); setCursor((c) => ({ ...c, ring: null, on: false })); };
  const allow = async () => {
    const step = runRef.current?.pending;
    if (!step) return;
    patch({ status: 'running', pending: null, caption: step.say });
    if (step.action.type === 'change' && step.change && config.pilotApplyUrl) {
      let result: string;
      try {
        const made = await post(config.pilotApplyUrl, { token: step.change.token });
        patch({ applied: [...(runRef.current?.applied || []), { message: made.message, audit_id: made.audit_id ?? null, url: made.url }] });
        result = 'applied: ' + made.message + ' (allowed by the user)';
      } catch (e) { result = 'failed: ' + (e instanceof Error ? e.message : 'the change was refused'); }
      patch({ done: [...(runRef.current?.done || []), { action: step.action, result }] });
      loop();
      return;
    }
    const result = await perform(step, true);
    patch({ done: [...(runRef.current?.done || []), { action: step.action, result: result + ' (allowed by the user)' }] });
    loop();
  };
  const undo = async (index: number) => {
    const made = runRef.current?.applied?.[index];
    if (!made?.audit_id || made.undone || !config.pilotUndoUrl) return;
    try {
      await post(config.pilotUndoUrl, { audit_id: made.audit_id });
      patch({ applied: (runRef.current?.applied || []).map((a, i) => (i === index ? { ...a, undone: true } : a)) });
    } catch (e) { patch({ caption: e instanceof Error ? e.message : 'Undo failed' }); }
  };
  const deny = () => {
    const step = runRef.current?.pending;
    if (!step) return;
    heldSeen.current = fence.current.held.length; lastStep.current = null;
    patch({ status: 'running', pending: null, done: [...(runRef.current?.done || []), { action: step.action, result: 'the user said no; do not try this again' }] });
    loop();
  };
  const keepGoing = () => { if (!runRef.current) return; patch({ status: 'running', cap: false, answer: undefined, stretches: (runRef.current.stretches || 0) + 1, caption: 'Carrying on' }); setTimeout(loop, 50); };
  const clear = () => { setRun(null); setCursor((c) => ({ ...c, ring: null, on: false })); };

  /** Record what Zee says; it ends on the next tap, on letting go after a hold, or after a pause in speech. */
  async function startListening(auto = false) {
    if (!config.transcribeUrl || recorder.current) return;
    hush();
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } });
      const rec = new MediaRecorder(stream);
      const parts: Blob[] = [];
      let quiet: (() => void) | null = null;
      const heard = { said: false };
      rec.ondataavailable = (e) => parts.push(e.data);
      rec.onstop = async () => {
        quiet?.();
        stream.getTracks().forEach((t) => t.stop());
        recorder.current = null;
        setMic('busy');
        try {
          const blob = new Blob(parts, { type: rec.mimeType });
          if (blob.size < 1500 || (auto && !heard.said)) { if (auto) convo.current = false; return; }
          const form = new FormData();
          form.append('audio', blob, 'pilot.' + (blob.type.includes('webm') ? 'webm' : blob.type.includes('ogg') ? 'ogg' : 'm4a'));
          form.append('language', (navigator.language || 'en').slice(0, 2));
          const r = await fetch(config.transcribeUrl as string, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: form });
          const data = await r.json().catch(() => ({}));
          if (data.text && String(data.text).trim().length > 1) start(String(data.text), true);
        } finally { setMic('off'); }
      };
      recorder.current = rec; rec.start(250); setMic('on');
      quiet = endOnSilence(stream, () => { if (rec.state === 'recording') rec.stop(); }, auto ? 8000 : 20000, heard);
    } catch { recorder.current = null; setMic('off'); }
  }
  const stopListening = () => { if (recorder.current?.state === 'recording') recorder.current.stop(); };
  // Tap: talk, then tap again (or pause). Hold: talk while held, let go to send.
  const micDown = (e: React.PointerEvent) => {
    e.preventDefault();
    unlock();
    hush();
    if (recorder.current) { stopListening(); pressed.current = 0; return; }
    convo.current = handsFreeRef.current;
    pressed.current = Date.now();
    startListening();
  };
  const micUp = () => { if (pressed.current && Date.now() - pressed.current > 450) stopListening(); pressed.current = 0; };

  // Drag the bar anywhere; it remembers where you left it.
  const drag = (e: React.PointerEvent) => {
    if ((e.target as HTMLElement).closest('input, button')) return;
    const el = bar.current; if (!el) return;
    const r = el.getBoundingClientRect(); const ox = e.clientX - r.left; const oy = e.clientY - r.top;
    const move = (m: PointerEvent) => setPos({ x: Math.max(8, Math.min(window.innerWidth - r.width - 8, m.clientX - ox)), y: Math.max(8, Math.min(window.innerHeight - r.height - 8, m.clientY - oy)) });
    const up = () => { window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', up); try { localStorage.setItem(POS_KEY, JSON.stringify(bar.current ? { x: bar.current.getBoundingClientRect().left, y: bar.current.getBoundingClientRect().top } : null)); } catch { /* ignore */ } };
    window.addEventListener('pointermove', move); window.addEventListener('pointerup', up);
  };

  const active = run && ['running', 'confirm'].includes(run.status);
  const openChat = () => { (document.querySelector('.ws-agent-fab') as HTMLElement | null)?.click(); };

  return (
    <>
      <div id="ws-pilot" ref={bar} className={'ws-pilot' + (active ? ' is-active' : '') + (run?.status === 'confirm' ? ' is-confirm' : '') + (run && !active ? ' is-answer' : '')}
        style={pos ? { left: pos.x, top: pos.y, transform: 'none' } : undefined} onPointerDown={(e) => { unlock(); drag(e); }} role="region" aria-label="Jarvis on screen">
        <span className={'ws-pilot-orb' + (active ? ' is-busy' : '') + (mic === 'on' ? ' is-listening' : '')} aria-hidden="true" />
        {!run || !['running', 'confirm'].includes(run.status) ? (
          <form className="ws-pilot-form" onSubmit={(e) => { e.preventDefault(); start(goal); }}>
            <input value={goal} onChange={(e) => setGoal(e.target.value)} placeholder={config.aiReady ? (run?.answer ? 'Ask Jarvis to do something else…' : 'Ask Jarvis to do it on screen…') : 'Jarvis needs the AI model set up'} disabled={!config.aiReady} aria-label="Tell Jarvis what to do" />
          </form>
        ) : (
          <span className="ws-pilot-caption" aria-live="polite"><b>{run.status === 'confirm' ? 'Your OK needed' : 'Step ' + Math.max(1, (run.count || 0) + (run.status === 'running' ? 1 : 0))}</b>{run.caption}</span>
        )}
        {config.transcribeUrl && !active ? <button type="button" className={'ws-pilot-btn' + (mic === 'on' ? ' is-on' : '') + (mic === 'busy' ? ' is-busy' : '')} onPointerDown={micDown} onPointerUp={micUp} onPointerLeave={micUp} onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); recorder.current ? stopListening() : startListening(); } }} title={mic === 'on' ? 'Listening: tap to send' : handsFree ? 'Talk to Jarvis (hands-free)' : 'Tap or hold to talk'} aria-label={mic === 'on' ? 'Stop and send' : 'Talk to Jarvis'} aria-pressed={mic === 'on'}><Mic size={15} /></button> : null}
        {!active && config.aiReady ? <button type="button" className="ws-pilot-btn" onClick={() => start(BRIEF_GOAL)} title="Brief me: today's plan" aria-label="Brief me"><ListChecks size={15} /></button> : null}
        {talking ? <button type="button" className="ws-pilot-btn is-stop" onClick={hush} title="Stop talking" aria-label="Stop talking"><Square size={11} /></button> : null}
        {active ? <button type="button" className="ws-pilot-btn is-stop" onClick={stop} title="Stop (Esc)" aria-label="Stop Jarvis"><Square size={13} /></button> : null}
        {!active ? <button type="button" className={'ws-pilot-btn' + (help ? ' is-on' : '')} onClick={() => setHelp((h) => !h)} title="How to use Jarvis" aria-label="How to use Jarvis" aria-expanded={help}><HelpCircle size={15} /></button> : null}
        {!active ? <button type="button" className="ws-pilot-btn" onClick={openChat} title="Open the chat" aria-label="Open the Jarvis chat"><MessageSquare size={15} /></button> : null}
      </div>

      {help && !active ? (
        <div className="ws-pilot-sheet ws-pilot-help" style={pos ? { left: pos.x, top: pos.y + 56, transform: 'none' } : undefined} role="dialog" aria-label="How to use Jarvis">
          <p className="ws-pilot-headline">How to use Jarvis</p>
          <dl>
            <dt>Ask</dt><dd>Type or say what you want, the way you would ask a person: “Which board has the most overdue tasks?”, “Open my biggest deal”, “Show the tax-forfeit-2027 leads”, “Find the 5 best leads and open each one”.</dd>
            <dt><Mic size={13} /> Talk</dt><dd>Tap the mic once and talk. Jarvis says the short answer out loud, opens pages as he goes, and keeps the full answer and links on screen. {handsFree ? 'Hands-free is on: after each answer he listens again. Say “that’s all”, tap the mic, or stay quiet for a few seconds to end.' : 'Tap-to-talk is on: tap or hold the mic each time.'} Start talking to interrupt him.
              <button type="button" className="ws-btn is-ghost is-sm" onClick={() => setHandsFree((h) => !h)} aria-pressed={handsFree}>{handsFree ? 'Switch to tap-to-talk' : 'Switch to hands-free'}</button></dd>
            <dt><ListChecks size={13} /> Brief me</dt><dd>Today’s plan from your CRM, ranked: deadlines, emails waiting on a reply, overdue tasks by board, quiet deals, each with a link.</dd>
            <dt>Changes</dt><dd>He can add a note, create or complete a task, move a deal’s stage and set a follow-up. He shows exactly what will change first. <b>Allow once</b> makes it, <b>Don’t</b> leaves everything as it was, and <b>Undo</b> appears after, to put it back. Anything that saves, sends, deletes or spends waits for your Allow.</dd>
            <dt>Never</dt><dd>He does not send emails or texts, call anyone, import, delete or buy anything.</dd>
            <dt><Square size={11} /> Stop</dt><dd>The stop button or Esc ends a run at once. The small square stops him talking.</dd>
          </dl>
          <div><span className="ws-pilot-goal">Ask “help” any time to see this again.</span><button type="button" className="ws-btn is-ghost is-sm" onClick={() => setHelp(false)} aria-label="Close help"><X size={13} /></button></div>
        </div>
      ) : null}

      {run?.status === 'running' && run.trail?.length ? (
        <ol className="ws-pilot-trail" style={pos ? { left: pos.x, top: pos.y + 56, transform: 'none' } : undefined} aria-live="polite">{run.trail.map((t, i) => <li key={i}>{t}</li>)}</ol>
      ) : null}
      {run?.status === 'confirm' && run.pending ? (
        <div className="ws-pilot-sheet" style={pos ? { left: pos.x, top: pos.y + 56, transform: 'none' } : undefined} role="alertdialog" aria-label="Allow this step?">
          {run.pending.change ? (
            <>
              <p><Hand size={14} /> <b>{run.pending.change.title}</b></p>
              <dl className="ws-pilot-diff">{run.pending.change.lines.map((l, i) => <React.Fragment key={i}><dt>{l.label}</dt><dd>{l.from !== undefined ? <><s>{l.from}</s> → </> : null}<b>{l.to}</b></dd></React.Fragment>)}</dl>
              <p className="ws-pilot-note">Nothing changes until you allow it. You can undo it after.</p>
            </>
          ) : <p><Hand size={14} /> Jarvis wants to {run.pending.action.type === 'click' ? 'click' : run.pending.action.type} <b>“{run.pending.target?.label || run.pending.action.url}”</b>. {run.pending.why}</p>}
          <div><button type="button" className="ws-btn is-primary is-sm" onClick={allow}><Check size={13} /> Allow once</button><button type="button" className="ws-btn is-sm" onClick={deny}>Don't</button><button type="button" className="ws-btn is-ghost is-sm" onClick={stop}>Stop</button></div>
        </div>
      ) : null}
      {run && ['finished', 'stopped', 'error'].includes(run.status) && (run.answer || run.status !== 'finished') ? (
        <div className="ws-pilot-sheet" style={pos ? { left: pos.x, top: pos.y + 56, transform: 'none' } : undefined} role="status">
          {run.status === 'finished' && run.headline && run.answer && !run.answer.startsWith(run.headline) ? <p className="ws-pilot-headline">{run.headline}</p> : null}
          <p className="ws-pilot-answer">{run.status === 'finished' ? rich(run.answer || '') : run.caption}</p>
          {run.applied?.length ? (
            <ul className="ws-pilot-applied">{run.applied.map((a, i) => <li key={i} className={a.undone ? 'is-undone' : ''}><Check size={12} /> <span>{a.undone ? 'Undone: ' + a.message.replace(/^Done: /, '') : a.message}</span>
              {a.audit_id && !a.undone ? <button type="button" className="ws-btn is-ghost is-sm" onClick={() => undo(i)}><Undo2 size={12} /> Undo</button> : null}</li>)}</ul>
          ) : null}
          {run.status === 'finished' && linksFor(run.answer || '', run.records).length ? (
            <ul className="ws-pilot-links">{linksFor(run.answer || '', run.records).map((r) => <li key={r.url}><a href={r.url} onClick={(e) => { if (stageTo(r.url)) e.preventDefault(); }}>{r.label}</a>{r.detail ? <small>{r.detail}</small> : null}</li>)}</ul>
          ) : null}
          <div><span className="ws-pilot-goal">{run.goal}{run.count ? ' · ' + run.count + (run.count === 1 ? ' step' : ' steps') : ''}{run.seconds ? ' · ' + run.seconds + 's' : ''}</span>
            {run.cap || run.status === 'stopped' || run.status === 'error' ? <button type="button" className="ws-btn is-sm" onClick={keepGoing}>Keep going</button> : null}
            <button type="button" className="ws-btn is-ghost is-sm" onClick={clear} aria-label="Dismiss"><X size={13} /></button></div>
        </div>
      ) : null}

      <div className={'ws-pilot-cursor' + (cursor.on ? ' is-on' : '')} style={{ transform: `translate(${cursor.x}px, ${cursor.y}px)` }} aria-hidden="true">
        <svg width="22" height="22" viewBox="0 0 24 24"><path d="M3 2l7.5 19 2.6-7.6L21 10.8z" fill="#0b0d12" stroke="#fff" strokeWidth="1.6" strokeLinejoin="round" /></svg>
        <span key={cursor.click} className={cursor.click ? 'ws-pilot-tap' : ''} />
        <i>Jarvis</i>
      </div>
      {cursor.ring && active ? <div className="ws-pilot-ring" style={{ left: cursor.ring.left - 4, top: cursor.ring.top - 4, width: cursor.ring.width + 8, height: cursor.ring.height + 8 }} aria-hidden="true" /> : null}
    </>
  );
}

/** Average loudness of a microphone stream, checked every 50ms. Returns a function that stops listening. */
function level(stream: MediaStream, onLevel: (rms: number) => void): () => void {
  const Ctx = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
  const ctx = new Ctx();
  const analyser = ctx.createAnalyser(); analyser.fftSize = 1024;
  ctx.createMediaStreamSource(stream).connect(analyser);
  const data = new Uint8Array(analyser.fftSize);
  const timer = window.setInterval(() => {
    analyser.getByteTimeDomainData(data);
    let sum = 0; for (const v of data) { const x = (v - 128) / 128; sum += x * x; }
    onLevel(Math.sqrt(sum / data.length));
  }, 50);
  return () => { window.clearInterval(timer); ctx.close().catch(() => undefined); };
}

/** Ends a recording once Zee has spoken and then gone quiet for a moment (or after 20 seconds). */
function endOnSilence(stream: MediaStream, end: (spoke: boolean) => void, wait = 20000, heard?: { said: boolean }): () => void {
  let spoke = false; let quietFor = 0; const began = Date.now();
  const stop = level(stream, (rms) => {
    if (rms > 0.04) { spoke = true; quietFor = 0; if (heard) heard.said = true; } else if (spoke) quietFor += 50;
    if ((spoke && quietFor > 1300) || (!spoke && Date.now() - began > wait) || Date.now() - began > 30000) { stop(); end(spoke); }
  });
  return stop;
}

/** While Jarvis talks, listen for Zee's voice (echo cancelled) and call back when he speaks over him. */
async function watchVoice(onVoice: () => void): Promise<() => void> {
  try {
    const stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } });
    let loud = 0;
    const stopLevel = level(stream, (rms) => { loud = rms > 0.08 ? loud + 50 : 0; if (loud >= 250) { done(); onVoice(); } });
    const done = () => { stopLevel(); stream.getTracks().forEach((t) => t.stop()); };
    return done;
  } catch { return () => undefined; }
}

export default JarvisPilot;
