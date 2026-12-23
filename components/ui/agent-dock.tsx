import * as React from 'react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import { ArrowRight, ArrowUp, Check, CheckSquare, Copy, Mail, Mic, MicOff, Sparkles, Square, Volume2, VolumeX, X } from 'lucide-react';
import { ParticleAgent } from '@/components/ui/particle-agent';
import { JarvisVoice, plain, type Caption } from '@/components/ui/jarvis-voice';

type ParticleAgentState = 'idle' | 'listening' | 'voice' | 'thinking' | 'analyse' | 'review' | 'speaking' | 'error';
const OPEN_KEY = 'ws-agent-open';
const CONVO_KEY = 'ws-agent-convo';
const NAV_KEY = 'ws-agent-nav';
/** Said to end a hands-free conversation. */
const GOODBYE = /^(ok(ay)?[, ]*)?(stop( listening)?|that'?s (all|it)|thanks?( you)?,? that'?s (all|it)|bye|goodbye|never ?mind|we'?re done)[.! ]*$/i;
interface Mention { kind: string; name: string; label: string; detail: string | null; url: string }

/**
 * The CRM agent, docked in a corner of every page. It briefs, drafts and proposes;
 * the person sends, deletes and spends from the CRM's own screens.
 */
export interface AgentDockConfig { briefUrl: string; askUrl: string; streamUrl?: string; actUrl?: string; speakUrl?: string; transcribeUrl?: string | null; serverListen?: boolean; voice?: boolean; tasksUrl: string; newAccount?: boolean; userName: string; aiReady: boolean }

interface Item { title: string; detail: string; url: string | null; lead_id?: number; prompt?: string; prompt_label?: string; external?: boolean }
interface Section { key: string; title: string; items: Item[]; actions?: { label: string; prompt: string }[] }
interface Draft { id?: number; review_url?: string; to: string | null; to_name: string | null; subject: string; body: string; lead: string; lead_url: string }
interface Field { name: string; label: string; type: string; value: string; required?: boolean; options?: { value: string | number; label: string }[] }
interface Proposal { action: string; title: string; lead: string | null; lead_url: string | null; organization_id: number | null; fields: Field[] }
interface TaskProposal { title: string; due: string | null; organization_id: number | null; lead: string | null }
type Message =
  | { id: string; from: 'me'; text: string }
  | { id: string; from: 'agent'; type: 'answer' | 'error'; text: string; steps?: string[] }
  | { id: string; from: 'agent'; type: 'brief'; text: string; sections: Section[] }
  | { id: string; from: 'agent'; type: 'draft'; text: string; draft: Draft }
  | { id: string; from: 'agent'; type: 'task'; text: string; task: TaskProposal; done?: 'added' | 'skipped' }
  | { id: string; from: 'agent'; type: 'action'; text: string; proposal: Proposal; group?: string; done?: { ok: boolean; message: string; url?: string | null } };

const STORE = 'ws-agent-thread';
const SEEN_KEY = 'ws-agent-last';
const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
const uid = () => Math.random().toString(36).slice(2, 10);
type Recognition = { lang: string; interimResults: boolean; continuous: boolean; start(): void; stop(): void; abort(): void; onresult: ((e: { results: ArrayLike<ArrayLike<{ transcript: string }> & { isFinal: boolean }> }) => void) | null; onend: (() => void) | null; onerror: ((e: { error: string }) => void) | null };
const Recognizer = (typeof window !== 'undefined' ? ((window as unknown as Record<string, unknown>).SpeechRecognition || (window as unknown as Record<string, unknown>).webkitSpeechRecognition) : undefined) as (new () => Recognition) | undefined;
const VOICE_KEY = 'ws-jarvis-voice';
const HANDS_FREE_KEY = 'ws-jarvis-hands-free';

/**
 * Open a CRM page without reloading this one: it loads in a full-screen frame (#ws-stage) while Jarvis stays on the
 * top page, so his mic and voice keep going and the browser never asks for another tap. The address bar follows.
 */
export function stageTo(href: string): boolean {
  try {
    const target = new URL(href, location.origin);
    if (target.origin !== location.origin || window.top !== window.self) return false;
    let frame = document.getElementById('ws-stage') as HTMLIFrameElement | null;
    const framed = new URL(target.href); framed.searchParams.set('stage', '1');
    if (!frame) {
      frame = document.createElement('iframe');
      frame.id = 'ws-stage'; frame.title = 'CRM page';
      frame.addEventListener('load', () => {
        try {
          const w = frame!.contentWindow!;
          if (w.location.href === 'about:blank') return;
          const now = new URL(w.location.href);
          // Signed out or sent outside the CRM: leave the shell and go there for real.
          if (!now.pathname.startsWith('/admin') || now.pathname.startsWith('/admin/login')) { now.searchParams.delete('stage'); location.href = now.href; return; }
          now.searchParams.delete('stage');
          history.replaceState({ wsStage: now.href }, '', now.href);
          document.title = w.document.title;
          // Links that leave for another tab or site still open as usual; the rest stay in the frame.
          w.document.querySelectorAll('a[href]').forEach((a) => {
            const link = a as HTMLAnchorElement;
            if (link.target === '_top' || link.target === '_parent') link.target = '';
          });
        } catch { /* cross-origin: nothing to follow */ }
      });
      frame.src = framed.href;
      history.pushState({ wsStage: target.href }, '', target.href);
      document.body.appendChild(frame);
      window.addEventListener('popstate', (event) => {
        const state = event.state as { wsStage?: string } | null;
        if (state?.wsStage) document.documentElement.classList.add('ws-stage-on');
        else document.documentElement.classList.remove('ws-stage-on');
      });
    } else {
      frame.contentWindow?.location.assign(framed.href);
    }
    document.documentElement.classList.add('ws-stage-on');
    return true;
  } catch {
    return false;
  }
}
const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);
// iPhone, iPad (which reports itself as a Mac with touch), and every iOS browser, which all run on Safari's engine.
const isIOS = typeof navigator !== 'undefined' && (/iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1));
const canRecord = typeof window !== 'undefined' && typeof window.MediaRecorder !== 'undefined' && !!navigator.mediaDevices?.getUserMedia;
const BLOCKED_IOS = 'Microphone access is off for this site. To turn it on: tap aA in the address bar → Website Settings → Microphone → Allow. Or open Settings → Apps → Safari → Microphone and choose Allow. Then tap the mic again; no reload needed.';
const BLOCKED = 'Microphone access is blocked for this site. Click the lock or site icon in the address bar, allow the microphone, then tap the mic again.';
const NO_MIC = 'I couldn\'t find a microphone on this device.';
type MicState = 'off' | 'asking' | 'listening' | 'transcribing' | 'blocked';
const MIC_LABEL: Record<MicState, string> = { off: '', asking: 'Waiting for the microphone', listening: 'Listening', transcribing: 'Transcribing', blocked: 'Microphone blocked' };

async function post(url: string, body: unknown) {
  const response = await fetch(url, {
    method: 'POST', credentials: 'same-origin',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    body: JSON.stringify(body),
  });
  const data = await response.json().catch(() => ({}));
  if (response.status === 429) throw new Error('Give me a few seconds: too many requests in a row.');
  if (!response.ok && !data.reply) throw new Error(data.message || 'Something went wrong. Try again.');
  return data;
}

/** The conversation so far, as text, for Jarvis to follow on from (cards become a one-line mention). */
function historyOf(thread: Message[]) {
  return thread.slice(-14).map((m) => {
    if (m.from === 'me') return { role: 'user', content: m.text };
    const extra = m.type === 'action' ? `[card: ${m.proposal.title}${m.proposal.lead ? ' · ' + m.proposal.lead : ''}${m.done ? (m.done.ok ? ' — confirmed and saved' : ' — cancelled') : ' — waiting for confirm'}]`
      : m.type === 'draft' ? `[email draft to ${m.draft.to_name || m.draft.lead}: ${m.draft.subject}]`
        : m.type === 'brief' ? m.sections.map((s) => s.title + ': ' + s.items.map((i) => i.title).join('; ')).join('\n') : '';
    return { role: 'assistant', content: [m.text, extra].filter(Boolean).join('\n').slice(0, 1500) };
  }).filter((m) => m.content.trim());
}

const STATE_LABEL: Partial<Record<ParticleAgentState, string>> = {
  idle: 'Ready', listening: 'Listening', voice: 'Listening…', thinking: 'Thinking', analyse: 'Going through your CRM', review: 'Writing', speaking: 'Answering', error: 'Something went wrong',
};

export function AgentDock({ config }: { config: AgentDockConfig }) {
  // Stays open from page to page in this tab, until it's closed.
  const [open, setOpen] = React.useState(() => { try { return sessionStorage.getItem(OPEN_KEY) === '1'; } catch { return false; } });
  // Hands-free: after each spoken reply he listens again, until stopped, closed, told "that's all" or met with silence.
  const [convo, setConvo] = React.useState(() => { try { return sessionStorage.getItem(CONVO_KEY) === '1'; } catch { return false; } });
  const convoRef = React.useRef(convo);
  const navTo = React.useRef<string | null>(null);
  const [mounted, setMounted] = React.useState(false);
  const [input, setInput] = React.useState('');
  const [busy, setBusy] = React.useState(false);
  const [face, setFace] = React.useState<ParticleAgentState>('idle');
  const [thread, setThread] = React.useState<Message[]>(() => {
    try { return JSON.parse(sessionStorage.getItem(STORE) || '[]'); } catch { return []; }
  });
  const threadRef = React.useRef<Message[]>([]);
  threadRef.current = thread;
  // His voice, the orb's loudness, the caption being spoken, and the records he has named.
  const level = React.useRef(0);
  const [caption, setCaption] = React.useState<Caption | null>(null);
  const [speaking, setSpeaking] = React.useState(false);
  const [live, setLive] = React.useState<{ id: string; text: string } | null>(null);
  const liveRef = React.useRef<string | null>(null);
  const [mentions, setMentions] = React.useState<Mention[]>([]);
  const records = React.useRef<Mention[]>([]);
  const named = React.useRef(new Set<string>());
  const runId = React.useRef(0);
  const muted = React.useRef(0);
  const abort = React.useRef<AbortController | null>(null);
  const captionTimer = React.useRef<ReturnType<typeof setTimeout> | null>(null);
  const notice = React.useCallback((text: string) => {
    const lower = text.toLowerCase();
    const found = records.current.filter((r) => !named.current.has(r.kind + r.name) && r.name.length > 3 && lower.includes(r.name.toLowerCase()));
    if (!found.length) return;
    found.forEach((r) => named.current.add(r.kind + r.name));
    setMentions((m) => [...m, ...found].slice(-4));
  }, []);
  const voice = React.useRef<JarvisVoice | null>(null);
  if (!voice.current && typeof window !== 'undefined') {
    voice.current = new JarvisVoice({
      speakUrl: config.speakUrl, server: !!(config.speakUrl && config.voice), csrf, level,
      onCaption: (c) => { if (c) setCaption(c); },
      onProgress: (spoken) => { if (liveRef.current) setLive({ id: liveRef.current, text: spoken }); notice(spoken); },
      onSpeaking: (on) => {
        setSpeaking(on);
        if (on) { setFace('speaking'); return; }
        liveRef.current = null; setLive(null);
        setFace((f) => (f === 'speaking' ? 'idle' : f));
        if (captionTimer.current) clearTimeout(captionTimer.current);
        captionTimer.current = setTimeout(() => setCaption(null), 2500);
      },
    });
  }
  // Each open action card registers how to submit itself, so "Confirm all" can save them one after another.
  const submitters = React.useRef(new Map<string, () => Promise<void>>());
  const scroller = React.useRef<HTMLDivElement>(null);
  const field = React.useRef<HTMLTextAreaElement>(null);
  const settle = React.useRef<ReturnType<typeof setTimeout> | null>(null);
  const reduced = useReducedMotion();
  const [voiceOn, setVoiceOn] = React.useState(() => { try { return localStorage.getItem(VOICE_KEY) !== '0'; } catch { return true; } });
  const [mic, setMic] = React.useState<MicState>('off');
  const hearing = mic === 'listening' || mic === 'asking';
  const recognition = React.useRef<Recognition | null>(null);
  const recorder = React.useRef<{ rec: MediaRecorder; stream: MediaStream; timers: number[]; ctx?: AudioContext } | null>(null);
  // One audio context for the level meter, made and resumed inside the tap: iPhone Safari keeps a context made later paused, which reads as silence.
  const audioCtx = React.useRef<AudioContext | null>(null);
  const wakeAudio = () => {
    try {
      const Ctx = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
      if (!audioCtx.current || audioCtx.current.state === 'closed') audioCtx.current = new Ctx();
      if (audioCtx.current.state !== 'running') void audioCtx.current.resume().catch(() => undefined);
    } catch { /* no meter: tap to stop */ }
  };
  // On iPhone, Safari's speech recognition is unreliable: record and transcribe on the server instead.
  // With Deepgram on the server, every browser records and sends the clip: far more accurate than built-in recognition.
  const useRecorder = !!config.transcribeUrl && canRecord && (isIOS || !Recognizer || !!config.serverListen);
  const micAvailable = useRecorder || !!Recognizer;
  const audio = React.useRef<HTMLAudioElement | null>(null);
  const spokenBy = React.useRef(false);

  /** Cut him off mid-sentence; the rest of the reply stays readable in the thread. */
  const hush = React.useCallback(() => {
    if (voice.current?.busy) muted.current = runId.current;
    voice.current?.stop();
  }, []);

  const speak = React.useCallback((text: string) => {
    if (!text.trim()) return;
    voice.current?.say(text);
  }, []);

  const [handsFree, setHandsFree] = React.useState(() => { try { return localStorage.getItem(HANDS_FREE_KEY) === '1'; } catch { return false; } });
  const handsFreeRef = React.useRef(handsFree);
  React.useEffect(() => { handsFreeRef.current = handsFree; try { localStorage.setItem(HANDS_FREE_KEY, handsFree ? '1' : '0'); } catch { /* ignore */ } }, [handsFree]);
  const toggleHandsFree = () => {
    voice.current?.unlock();
    if (handsFree) { setHandsFree(false); setConvo(false); hush(); stopMic(true); return; }
    setHandsFree(true);
    if (!voiceOn) { setVoiceOn(true); try { localStorage.setItem(VOICE_KEY, '1'); } catch { /* ignore */ } }
    if (micAvailable && !hearing && !busy) listen();
  };
  // Hands-free: pages you open yourself also load in the shell, so the conversation carries on.
  React.useEffect(() => {
    if (!handsFree || !open) return;
    const click = (event: MouseEvent) => {
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      const link = (event.target as Element | null)?.closest?.('a[href]') as HTMLAnchorElement | null;
      if (!link || link.closest('#ws-agent') || (link.target && link.target !== '_self') || link.hasAttribute('download')) return;
      const url = new URL(link.href, location.href);
      if (url.origin !== location.origin || !url.pathname.startsWith('/admin') || url.pathname.includes('logout') || (url.pathname === location.pathname && url.hash)) return;
      if (stageTo(url.href)) event.preventDefault();
    };
    document.addEventListener('click', click);
    return () => document.removeEventListener('click', click);
  }, [handsFree, open]);
  // After a real reload the browser wants one gesture before it plays sound again: the first tap or key anywhere resumes.
  React.useEffect(() => {
    if (!handsFree || !open) return;
    const resume = () => { voice.current?.unlock(); if (micAvailable && !recognition.current && !recorder.current && !voice.current?.busy) listen(); };
    document.addEventListener('pointerdown', resume, { once: true, capture: true });
    return () => document.removeEventListener('pointerdown', resume, { capture: true });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);
  const toggleVoice = () => { voice.current?.unlock(); setVoiceOn((on) => { const next = !on; try { localStorage.setItem(VOICE_KEY, next ? '1' : '0'); } catch { /* ignore */ } if (!next) { hush(); setFace('idle'); } return next; }); };
  const openDock = () => { voice.current?.unlock(); setOpen(true); };

  React.useEffect(() => { try { sessionStorage.setItem(STORE, JSON.stringify(thread.slice(-30))); } catch { /* full */ } }, [thread]);
  React.useEffect(() => { try { sessionStorage.setItem(OPEN_KEY, open ? '1' : '0'); } catch { /* ignore */ } if (!open) setConvo(false); }, [open]);
  React.useEffect(() => { convoRef.current = convo; try { sessionStorage.setItem(CONVO_KEY, convo ? '1' : '0'); } catch { /* ignore */ } }, [convo]);
  React.useEffect(() => { scroller.current?.scrollTo({ top: scroller.current.scrollHeight, behavior: reduced ? 'auto' : 'smooth' }); }, [thread, busy, reduced]);
  React.useEffect(() => {
    const key = (event: KeyboardEvent) => {
      if ((event.metaKey || event.ctrlKey) && !event.shiftKey && event.key.toLowerCase() === 'j') { event.preventDefault(); voice.current?.unlock(); setOpen((v) => !v); }
      else if (event.key === 'Escape' && open) { setConvo(false); if (voice.current?.busy) hush(); else if (recognition.current || recorder.current) stopMic(true); else setOpen(false); }
    };
    window.addEventListener('keydown', key);
    const openFromPage = () => { voice.current?.unlock(); setOpen(true); };
    window.addEventListener('ws-agent-open', openFromPage);
    return () => { window.removeEventListener('keydown', key); window.removeEventListener('ws-agent-open', openFromPage); };
  }, [open]);
  React.useEffect(() => { if (open) { setMounted(true); try { localStorage.setItem('ws-jarvis-met', '1'); } catch { /* ignore */ } requestAnimationFrame(() => field.current?.focus()); } else { hush(); stopMic(true); } }, [open, hush]);

  const after = (state: ParticleAgentState, ms: number) => {
    if (settle.current) clearTimeout(settle.current);
    setFace(state);
    settle.current = setTimeout(() => setFace('idle'), ms);
  };

  /** Older reply types (simple mode, the brief): one message, spoken whole. */
  const deliver = (data: Record<string, unknown>, talk: boolean) => {
    const base = { id: uid(), from: 'agent' as const, text: String(data.reply || '') };
    const message: Message = data.type === 'brief' ? { ...base, type: 'brief', sections: (data.sections as Section[]) || [] }
      : data.type === 'draft' ? { ...base, type: 'draft', draft: data.draft as Draft }
        : data.type === 'task' ? { ...base, type: 'task', task: data.task as TaskProposal }
          : data.type === 'action' && data.proposal ? { ...base, type: 'action', proposal: data.proposal as Proposal }
            : { ...base, type: data.type === 'error' ? 'error' : 'answer' };
    setThread((t) => [...t, message]);
    if (talk && data.type !== 'error' && message.text) speak(message.text);
    else after(data.type === 'error' ? 'error' : 'speaking', data.type === 'error' ? 2600 : 2000);
  };

  /** open_page: go there once he has finished talking; the thread and the open dock come along. */
  const follow = (list: unknown) => {
    const nav = (Array.isArray(list) ? list : []).find((c: { type?: string }) => c?.type === 'navigate') as { url?: string; label?: string } | undefined;
    if (!nav?.url) return;
    try { const url = new URL(nav.url, location.origin); if (url.origin !== location.origin) return; navTo.current = url.href; } catch { return; }
    setThread((t) => [...t, { id: uid(), from: 'agent', type: 'answer', text: 'Opening ' + (nav.label || 'that page') + '…' }]);
  };
  const cardsOf = (list: unknown, group: string): Message[] => (Array.isArray(list) ? list : []).filter((c: { type?: string }) => c?.type !== 'navigate').map((c: { type: string; proposal?: Proposal; draft?: Draft; sections?: Section[] }) => (
    c.type === 'action' && c.proposal ? { id: uid(), from: 'agent', type: 'action', text: '', proposal: c.proposal, group }
      : c.type === 'draft' && c.draft ? { id: uid(), from: 'agent', type: 'draft', text: '', draft: c.draft }
        : { id: uid(), from: 'agent', type: 'brief', text: '', sections: c.sections || [] }) as Message);

  /** Words as they arrive, when he isn't speaking them. */
  const showText = (id: string, text: string) => {
    const clean = plain(text).replace(/\s+/g, ' ').trim();
    liveRef.current = id;
    setLive({ id, text: clean });
    const words = clean.split(' ').slice(-14);
    if (clean) setCaption({ words, shown: words.length });
    notice(clean);
  };

  const run = async (text: string, kind: 'ask' | 'brief' = 'ask') => {
    const clean = text.trim();
    if (kind === 'ask' && !clean) return;
    // A new question interrupts whatever he is saying or still writing.
    abort.current?.abort(); abort.current = null;
    const id = ++runId.current;
    voice.current?.stop();
    voice.current?.unlock();
    const talk = voiceOn || spokenBy.current;
    spokenBy.current = false;
    const talking = () => talk && muted.current !== id;
    records.current = []; named.current = new Set(); setMentions([]); setCaption(null);
    try { sessionStorage.setItem(SEEN_KEY, String(Date.now())); } catch { /* ignore */ }
    setThread((t) => [...t, { id: uid(), from: 'me', text: kind === 'brief' ? 'Give me a few ideas' : clean }]);
    setInput('');
    setBusy(true);
    if (settle.current) clearTimeout(settle.current);
    setFace(kind === 'brief' || /attention|brief|focus|today|priorit|ideas/i.test(clean) ? 'analyse' : /email|draft|write/i.test(clean) ? 'review' : 'thinking');
    try {
      const streams = kind === 'ask' && !!config.streamUrl && typeof ReadableStream !== 'undefined' && typeof TextDecoder !== 'undefined';
      if (!streams) {
        const data = kind === 'brief' ? await post(config.briefUrl, {}) : await post(config.askUrl, { message: clean, history: historyOf(threadRef.current), page: { path: location.pathname, title: document.title } });
        if (id !== runId.current) return;
        if (data.type === 'agent') {
          records.current = Array.isArray(data.records) ? data.records : [];
          const answerId = uid();
          setThread((t) => [...t, { id: answerId, from: 'agent', type: 'answer', text: String(data.reply || ''), steps: data.steps || [] }, ...cardsOf(data.cards, answerId)]); follow(data.cards);
          if (talk && data.reply) { liveRef.current = answerId; speak(String(data.reply)); } else { notice(String(data.reply || '')); after('speaking', 2000); }
        } else deliver(data, talk);
        return;
      }
      const controller = new AbortController();
      abort.current = controller;
      const response = await fetch(config.streamUrl as string, {
        method: 'POST', credentials: 'same-origin', signal: controller.signal,
        headers: { Accept: 'text/event-stream', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ message: clean, history: historyOf(threadRef.current), page: { path: location.pathname, title: document.title } }),
      });
      if (response.status === 429) throw new Error('Give me a few seconds: too many requests in a row.');
      if (!response.ok || !response.body) {
        const data = await response.json().catch(() => ({}));
        throw new Error(data.message || 'Something went wrong. Try again.');
      }
      const answerId = uid();
      let streamed = '';
      let started = false;
      let filled = false;
      let steps: string[] = [];
      let final: Record<string, unknown> | null = null;
      if (talk) voice.current?.begin();
      const reader = response.body.getReader();
      const decoder = new TextDecoder();
      let buffer = '';
      const handle = (event: Record<string, unknown>) => {
        if (event.t === 'step') {
          steps = [...steps, String(event.text)];
          setFace('analyse');
          // While he works, a short spoken "on it", so a long job doesn't start with silence.
          if (talking() && !started && !filled) {
            filled = true;
            const step = String(event.text);
            voice.current?.push((/deal/i.test(step) ? 'Let me pull up your deals.' : /task/i.test(step) ? 'Checking your tasks.' : /web/i.test(step) ? 'Let me look that up online.' : /report/i.test(step) ? 'Let me run the numbers.' : 'Let me look that up.') + ' ');
          }
          return;
        }
        if (event.t === 'records') { records.current = (event.records as Mention[]) || []; return; }
        if (event.t === 'reset') { streamed = ''; if (talking()) voice.current?.begin(); if (started) setLive({ id: answerId, text: '' }); return; }
        if (event.t === 'done') { final = event; return; }
        if (event.t !== 'text') return;
        if (!started) {
          started = true;
          liveRef.current = answerId;
          setLive({ id: answerId, text: '' });
          setThread((t) => [...t, { id: answerId, from: 'agent', type: 'answer', text: '', steps }]);
          setFace('speaking');
        }
        streamed += String(event.text);
        if (talking()) voice.current?.push(String(event.text)); else showText(answerId, streamed);
      };
      for (;;) {
        const { value, done } = await reader.read();
        if (id !== runId.current) { void reader.cancel().catch(() => undefined); return; }
        if (done) break;
        buffer += decoder.decode(value, { stream: true });
        let at: number;
        while ((at = buffer.indexOf('\n\n')) >= 0) {
          const block = buffer.slice(0, at);
          buffer = buffer.slice(at + 2);
          const line = block.split('\n').find((l) => l.startsWith('data:'));
          if (!line) continue;
          try { handle(JSON.parse(line.slice(5))); } catch { /* skip a broken event */ }
        }
      }
      const result = final as Record<string, unknown> | null;
      if (!result) throw new Error('The answer was cut off. Try again.');
      if (result.type !== 'agent') {
        if (started) setThread((t) => t.filter((m) => m.id !== answerId));
        liveRef.current = null; setLive(null);
        deliver(result, talking());
        return;
      }
      records.current = (result.records as Mention[]) || records.current;
      const reply = String(result.reply || '');
      setThread((t) => [...t.filter((m) => m.id !== answerId), { id: answerId, from: 'agent', type: 'answer', text: reply, steps: (result.steps as string[]) || steps }, ...cardsOf(result.cards, answerId)]); follow(result.cards);
      if (talking()) {
        if (!started) { liveRef.current = answerId; voice.current?.say(reply); } else voice.current?.finish();
      } else {
        notice(reply);
        liveRef.current = null; setLive(null);
        if (captionTimer.current) clearTimeout(captionTimer.current);
        captionTimer.current = setTimeout(() => setCaption(null), 4000);
        after('speaking', 1500);
      }
    } catch (error) {
      if (id !== runId.current || (error as Error)?.name === 'AbortError') return;
      liveRef.current = null; setLive(null);
      setThread((t) => [...t, { id: uid(), from: 'agent', type: 'error', text: error instanceof Error ? error.message : 'Something went wrong.' }]);
      after('error', 2600);
    } finally {
      if (id === runId.current) { setBusy(false); abort.current = null; }
    }
  };

  /** On open: a warm hello, not a briefing. Ideas come when asked. */
  React.useEffect(() => {
    if (!open) return;
    let last = 0;
    try { last = Number(sessionStorage.getItem(SEEN_KEY) || 0); } catch { /* ignore */ }
    if (threadRef.current.length && Date.now() - last < 2 * 3600 * 1000) return;
    try { sessionStorage.setItem(SEEN_KEY, String(Date.now())); } catch { /* ignore */ }
    const first = config.userName.split(' ')[0] || 'there';
    const hour = new Date().getHours();
    const hello = hour < 5 ? `Hey ${first}, burning the midnight oil?` : hour < 12 ? `Good morning, ${first}! How's it going?` : hour < 18 ? `Hey ${first}, how's it going?` : `Good evening, ${first}! How's your day been?`;
    const text = config.newAccount
      ? `Hey ${first}, welcome to Jarvis! Your account is brand new, so there's not much here yet. I can get you set up: bring in your leads from a CSV, or tell me how your deals move and I'll build your pipeline. Where do you want to start?`
      : `${hello} What can I help you with today, or want a few ideas?`;
    const greetingId = uid();
    setThread((t) => [...t, { id: greetingId, from: 'agent', type: 'answer', text }]);
    if (voiceOn) { liveRef.current = greetingId; speak(text); } else after('speaking', 1600);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);

  const say = (text: string, type: 'answer' | 'error' = 'error') => setThread((t) => [...t, { id: uid(), from: 'agent', type, text }]);

  /** Stops whatever is listening and puts the mic back to its resting state. discard: drop what was heard. */
  const stopMic = (discard = false) => {
    const r = recorder.current;
    if (r) {
      r.timers.forEach((t) => clearTimeout(t));
      if (discard) r.rec.ondataavailable = null;
      if (r.rec.state !== 'inactive') { try { r.rec.stop(); } catch { /* already stopped */ } }
      r.stream.getTracks().forEach((track) => track.stop());
      recorder.current = null;
      if (discard) { setMic('off'); setFace('idle'); }
    }
    if (recognition.current) { const rec = recognition.current; recognition.current = null; try { discard ? rec.abort() : rec.stop(); } catch { /* ignore */ } if (discard) { setMic('off'); setFace('idle'); } }
  };

  const blocked = () => { setConvo(false); stopMic(true); setMic('blocked'); say(isIOS ? BLOCKED_IOS : BLOCKED); after('error', 2600); setTimeout(() => setMic((m) => (m === 'blocked' ? 'off' : m)), 6000); };

  const transcribe = async (blob: Blob) => {
    if (!blob.size) { setMic('off'); setFace('idle'); return; }
    setMic('transcribing'); setFace('thinking');
    try {
      const form = new FormData();
      const ext = blob.type.includes('webm') ? 'webm' : blob.type.includes('ogg') ? 'ogg' : 'm4a';
      form.append('audio', blob, 'jarvis.' + ext);
      form.append('language', (navigator.language || 'en').slice(0, 2));
      const response = await fetch(config.transcribeUrl as string, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' }, body: form });
      const data = await response.json().catch(() => ({}));
      setMic('off');
      if (!response.ok) { say(data.message || 'I couldn\'t make out the recording. Try again, or type it.'); after('error', 2600); return; }
      const text = String(data.text || '').trim();
      if (!text) { const heard = blob.size > 24000; if (convoRef.current && !heard) { setConvo(false); setFace('idle'); return; } say(heard ? 'I heard you but couldn\'t make out the words. Say it again, a little closer to the mic.' : 'I didn\'t catch anything. Tap the mic and try again, a little closer.', 'answer'); setFace('idle'); return; }
      if (GOODBYE.test(text)) { setConvo(false); setFace('idle'); return; }
      spokenBy.current = true; void run(text);
    } catch {
      setMic('off'); say('I couldn\'t reach the server to transcribe that. Check the connection and try again.'); after('error', 2600);
    }
  };

  const record = async () => {
    setMic('asking'); setFace('voice');
    let stream: MediaStream;
    try {
      // Asked only here, on the tap: Safari shows its prompt and remembers the answer for this site.
      stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } });
    } catch (error) {
      const name = (error as DOMException)?.name;
      if (name === 'NotAllowedError' || name === 'SecurityError') blocked();
      else { setMic('off'); say(name === 'NotFoundError' ? NO_MIC : 'The microphone didn\'t start. Close other apps using it and try again.'); after('error', 2600); }
      return;
    }
    const type = ['audio/mp4', 'audio/webm;codecs=opus', 'audio/webm', 'audio/ogg'].find((t) => MediaRecorder.isTypeSupported?.(t));
    let rec: MediaRecorder;
    try { rec = type ? new MediaRecorder(stream, { mimeType: type }) : new MediaRecorder(stream); }
    catch { stream.getTracks().forEach((t) => t.stop()); setMic('off'); say('This browser can\'t record audio. Type your message instead.'); after('error', 2600); return; }
    const chunks: Blob[] = [];
    rec.ondataavailable = (event) => { if (event.data?.size) chunks.push(event.data); };
    rec.onstop = () => { if (rec.ondataavailable) void transcribe(new Blob(chunks, { type: rec.mimeType || type || 'audio/mp4' })); };
    const timers: number[] = [window.setTimeout(() => stopMic(), config.serverListen ? 60000 : 30000)];
    const entry: { rec: MediaRecorder; stream: MediaStream; timers: number[]; ctx?: AudioContext } = { rec, stream, timers };
    recorder.current = entry;
    // Stop by itself after 1.6 s of quiet once you've spoken.
    try {
      wakeAudio();
      const ctx = audioCtx.current as AudioContext; entry.ctx = ctx;
      const analyser = ctx.createAnalyser(); analyser.fftSize = 1024;
      const source = ctx.createMediaStreamSource(stream); source.connect(analyser);
      timers.push(window.setTimeout(() => { try { source.disconnect(); } catch { /* gone */ } }, 61000));
      const buf = new Uint8Array(analyser.fftSize);
      // End of speech: loudness against the room's own noise floor, so a quiet room or a noisy one both work,
      // and a thinking pause mid-sentence (under ~1.8 s) doesn't cut you off.
      let spoke = false; let quietSince = 0; let floor = 3; let voiced = 0; let anySignal = false; const started = performance.now();
      const tick = () => {
        if (recorder.current !== entry) return;
        analyser.getByteTimeDomainData(buf);
        let sum = 0; let peak = 0; for (const v of buf) { const d = Math.abs(v - 128); sum += d * d; peak = Math.max(peak, d); }
        const rms = Math.sqrt(sum / buf.length);
        if (peak > 0) anySignal = true;
        level.current = Math.min(1, peak / 40);
        const now = performance.now();
        // A meter that reads perfectly flat (a paused context) can't judge silence: then you tap to stop, up to 60 s.
        if (!anySignal && now - started > 1500) { level.current = 0.3; return; }
        const loud = rms > Math.max(2.5, floor * 2) || peak > Math.max(10, floor * 4);
        if (!loud) floor = floor * 0.95 + rms * 0.05;
        if (loud) { voiced += 1; if (voiced >= 2) spoke = true; quietSince = now; }
        else if (spoke && now - quietSince > (config.serverListen ? 1800 : 1600)) { level.current = 0; stopMic(); return; }
        // Nothing heard for 10 s: stop and still send it, so quiet speech the meter missed isn't thrown away.
        else if (!spoke && convoRef.current && now - quietSince > 10000) { level.current = 0; stopMic(); return; }
        timers.push(window.setTimeout(tick, 80));
      };
      quietSince = performance.now(); tick();
    } catch { /* no level meter: tap to stop, or the 30 s limit */ }
    rec.start();
    setMic('listening');
  };

  const listen = () => {
    if (mic === 'transcribing' || mic === 'asking') return;
    if (hearing) { stopMic(); return; }
    voice.current?.unlock();
    if (useRecorder) wakeAudio();
    hush();
    setConvo(true);
    if (useRecorder) { void record(); return; }
    if (!Recognizer) return;
    const rec = new Recognizer();
    rec.lang = navigator.language || 'en-US'; rec.interimResults = true; rec.continuous = false;
    let heard = '';
    let failed = false;
    rec.onresult = (event) => {
      heard = Array.from(event.results).map((r) => r[0]?.transcript ?? '').join(' ').trim();
      setInput(heard);
    };
    rec.onerror = (event) => {
      failed = true;
      // Reset here as well: some browsers never fire onend after an error.
      recognition.current = null;
      if (event.error === 'not-allowed' || event.error === 'service-not-allowed') { blocked(); return; }
      setMic('off'); setFace('idle');
      if (event.error === 'audio-capture') say(NO_MIC);
      else if (event.error === 'network') say('Speech recognition needs a connection. Try again, or type it.');
    };
    rec.onend = () => {
      recognition.current = null;
      if (failed) return;
      setMic('off');
      if (heard && GOODBYE.test(heard.trim())) { setConvo(false); setInput(''); setFace('idle'); return; }
      if (heard) { spokenBy.current = true; void run(heard); } else { setConvo(false); setFace('idle'); }
    };
    recognition.current = rec;
    setMic('listening'); setFace('voice');
    // Some browsers start and then never answer: give up after 12 s without a word.
    window.setTimeout(() => { if (recognition.current === rec && !heard) { failed = true; const wasConvo = convoRef.current; setConvo(false); stopMic(true); if (wasConvo) return; say(config.transcribeUrl && canRecord ? 'I didn\'t hear anything. Tap the mic and try again.' : 'Voice input isn\'t responding in this browser. Type your message instead.', 'answer'); } }, 12000);
    try { rec.start(); } catch { recognition.current = null; setMic('off'); setFace('idle'); }
  };

  // When a reply is over: go where he was asked to go, or, in a hands-free conversation, listen again.
  React.useEffect(() => {
    if (!open || busy || speaking || mic !== 'off') return;
    if (navTo.current) {
      const url = navTo.current; navTo.current = null;
      const t = window.setTimeout(() => { if (stageTo(url)) return; try { sessionStorage.setItem(OPEN_KEY, '1'); sessionStorage.setItem(NAV_KEY, '1'); } catch { /* ignore */ } location.href = url; }, 500);
      return () => window.clearTimeout(t);
    }
    if (!(convo || handsFree) || !micAvailable) return;
    const t = window.setTimeout(() => { if ((convoRef.current || handsFreeRef.current) && !voice.current?.busy && !field.current?.value.trim()) listen(); }, 650);
    return () => window.clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, busy, speaking, mic, convo, handsFree, thread.length]);

  // Arrived on a page Jarvis opened: say so, and keep listening if this was a hands-free conversation.
  React.useEffect(() => {
    let arrived = false;
    try { arrived = sessionStorage.getItem(NAV_KEY) === '1'; sessionStorage.removeItem(NAV_KEY); } catch { /* ignore */ }
    if (arrived) setFace('listening');
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const typing = (value: string) => {
    setInput(value);
    if (convoRef.current) { setConvo(false); stopMic(true); }
    if (busy) return;
    if (settle.current) clearTimeout(settle.current);
    setFace(value.trim() ? 'listening' : 'idle');
  };

  /** Confirm pressed: only now is anything saved. Returns an error to show on the card, or null. */
  const confirmAction = async (message: Extract<Message, { type: 'action' }>, fields: Record<string, string>): Promise<string | null> => {
    if (!config.actUrl) return 'Changes aren\'t available here.';
    setFace('thinking');
    try {
      const response = await fetch(config.actUrl, {
        method: 'POST', credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: message.proposal.action, organization_id: message.proposal.organization_id, fields }),
      });
      const data = await response.json().catch(() => ({}));
      if (!response.ok) {
        after('error', 2400);
        const first = data.errors ? Object.values(data.errors as Record<string, string[]>)[0]?.[0] : null;
        return first || data.message || 'That didn\'t save. Check the details and try again.';
      }
      setThread((t) => t.map((x) => (x.id === message.id ? { ...x, done: { ok: true, message: data.message, url: data.url } } as Message : x)));
      after('speaking', 1800);
      if (voiceOn) void speak(data.message);
      return null;
    } catch {
      after('error', 2400);
      return 'I couldn\'t reach the CRM. Check the connection and try again.';
    }
  };

  const addTask = async (message: Extract<Message, { type: 'task' }>) => {
    try {
      const response = await fetch(config.tasksUrl, {
        method: 'POST', credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ title: message.task.title, due: message.task.due, organization_id: message.task.organization_id }),
      });
      if (!response.ok) throw new Error();
      setThread((t) => t.map((m) => (m.id === message.id ? { ...m, done: 'added' } as Message : m)));
      after('speaking', 1200);
    } catch {
      setThread((t) => [...t, { id: uid(), from: 'agent', type: 'error', text: 'That task was not added. Try again from the Tasks board.' }]);
      after('error', 2600);
    }
  };

  const openDraft = (draft: Draft) => {
    try { sessionStorage.setItem('ws-agent-draft', JSON.stringify({ path: new URL(draft.lead_url, location.origin).pathname, to: draft.to, subject: draft.subject, body: draft.body })); } catch { /* ignore */ }
    if (!stageTo(draft.lead_url + '#agent-draft')) location.assign(draft.lead_url + '#agent-draft');
  };

  const chips = [
    { label: 'Give me ideas', act: () => run('', 'brief') },
    { label: 'Draft a follow-up email…', act: () => { setInput('Draft a follow-up email to '); field.current?.focus(); } },
    { label: 'Which deals went quiet?', act: () => run('Which deals went quiet this week?') },
    ...(config.aiReady ? [{ label: 'Revive my hottest quiet deals', act: () => run('Find my 3 hottest deals that went quiet, draft a follow-up for each, and set a follow-up task for Friday.') }] : []),
    { label: 'Log a call…', act: () => { setInput('Log a call with '); field.current?.focus(); } },
    { label: 'Remind me to…', act: () => { setInput('Remind me tomorrow to '); field.current?.focus(); } },
  ];

  return (
    <>
      <AnimatePresence>
        {!open && (
          <motion.button
            key="agent-fab"
            type="button"
            className="ws-agent-fab"
            onClick={openDock}
            aria-label={`Open Jarvis (${isMac ? '⌘' : 'Ctrl'}+J)`}
            title={`Jarvis · ${isMac ? '⌘' : 'Ctrl'}+J`}
            initial={{ opacity: 0, scale: 0.6 }} animate={{ opacity: 1, scale: 1 }} exit={{ opacity: 0, scale: 0.6 }}
            transition={{ type: 'spring', stiffness: 380, damping: 26 }}
          >
            <span className="ws-agent-orb" aria-hidden="true" />
            <Sparkles size={18} strokeWidth={1.8} aria-hidden="true" />
          </motion.button>
        )}
      </AnimatePresence>
      {mounted && (
        <motion.section
          className="ws-agent-panel"
          role="dialog"
          aria-label="Jarvis"
          aria-hidden={!open}
          initial={false}
          animate={open ? { opacity: 1, y: 0, scale: 1, pointerEvents: 'auto' } : { opacity: 0, y: 24, scale: 0.96, pointerEvents: 'none' }}
          transition={{ type: 'spring', stiffness: 340, damping: 30 }}
          style={{ visibility: open ? 'visible' : 'hidden' }}
        >
          <div className="ws-agent-stage">
            {open && (
              <>
                <div className="ws-agent-mentions is-left" aria-hidden={!mentions.length}>
                  {mentions.filter((_, i) => i % 2 === 0).map((m) => <MentionCard key={m.kind + m.name} mention={m} />)}
                </div>
                <button
                  type="button"
                  className="ws-agent-figure"
                  aria-label={speaking ? 'Stop talking' : hearing ? 'Stop listening' : micAvailable ? 'Talk to Jarvis' : 'Jarvis'}
                  onClick={() => { if (voice.current?.busy) { hush(); if (micAvailable) listen(); return; } if (micAvailable && !busy) listen(); }}
                >
                  <ParticleAgent state={mic === 'blocked' ? 'error' : face} levelRef={level} density={16000} className="absolute inset-0" />
                </button>
                <div className="ws-agent-mentions is-right" aria-hidden={!mentions.length}>
                  {mentions.filter((_, i) => i % 2 === 1).map((m) => <MentionCard key={m.kind + m.name} mention={m} />)}
                </div>
                <p className="ws-agent-caption" aria-hidden="true">
                  {caption ? caption.words.slice(Math.max(0, caption.shown - 14), caption.shown).map((w, i, list) => <span key={caption.shown - list.length + i}>{w} </span>) : null}
                </p>
              </>
            )}
            <header className="ws-agent-head">
              <div>
                <b>Jarvis</b>
                <span aria-live="polite"><i className={'ws-agent-dot is-' + (mic === 'blocked' ? 'error' : face)} />{MIC_LABEL[mic] || (STATE_LABEL[face] ?? 'Working')}</span>
              </div>
              <div className="ws-agent-headbtns">
                {micAvailable && <button type="button" className="ws-agent-hf" onClick={toggleHandsFree} aria-pressed={handsFree} title={handsFree ? 'Hands-free is on: I keep listening after every reply, even when we change pages. Tap to turn off.' : 'Turn on hands-free: talk without tapping, across pages.'}><i />Hands-free</button>}
                {convo && !handsFree && <button type="button" className="ws-agent-stop" onClick={() => { setConvo(false); hush(); stopMic(true); }} aria-label="End the conversation" title="Hands-free is on: I listen again after each reply. Tap to end.">End</button>}
                {speaking && <button type="button" className="ws-agent-stop" onClick={hush} aria-label="Stop talking" title="Stop (Esc)"><Square size={11} fill="currentColor" />Stop</button>}
                <button type="button" onClick={toggleVoice} aria-pressed={voiceOn} aria-label={voiceOn ? 'Stop reading replies aloud' : 'Read replies aloud'} title={voiceOn ? 'Voice on' : 'Voice off'}>{voiceOn ? <Volume2 size={16} /> : <VolumeX size={16} />}</button>
                <button type="button" onClick={() => setOpen(false)} aria-label="Close Jarvis"><X size={16} /></button>
              </div>
            </header>
          </div>

          <div className="ws-agent-thread" ref={scroller}>
            {!thread.length && (
              <div className="ws-agent-hello">
                <p><b>Hi {config.userName.split(' ')[0]}, I'm Jarvis.</b> {config.aiReady ? 'Give me whole jobs: "find my 3 hottest quiet deals, draft follow-ups and set tasks for Friday." I look things up across your CRM, draft emails for you to review, and prepare changes you confirm. I know which page you\'re on, and I remember your preferences.' : 'I can tell you what needs attention, answer questions like "which deals went quiet this week?", summarize a lead\'s history, draft emails for you to review, and set up changes that you confirm.'}</p>
                {!config.aiReady && <p className="ws-agent-note">Briefings, data questions and changes work now. Email drafts and smarter understanding need the AI model turned on in Settings → BlackSync AI.</p>}
                {micAvailable && <p className="ws-agent-note">Tap me once and just talk: I answer, then listen again until you say "that's all", tap End, or go quiet. I stay open as you move around the CRM, and I can open pages for you.</p>}
                <p className="ws-agent-note">Nothing is saved until you press Confirm. I never send, delete or spend anything.</p>
              </div>
            )}
            {thread.map((m) => (
              <div key={m.id} className={'ws-agent-msg is-' + m.from + ('type' in m ? ' is-' + m.type : '')}>
                {m.from === 'me' ? <p>{m.text}</p> : <AgentReply message={live && live.id === m.id ? { ...m, text: live.text } as typeof m : m} liveText={live?.id === m.id} onDraft={(lead) => run(`Draft a follow-up email to ${lead}`)} onOpenDraft={openDraft} onAddTask={addTask} onSkipTask={(id) => setThread((t) => t.map((x) => (x.id === id ? { ...x, done: 'skipped' } as Message : x)))} onConfirm={confirmAction} onPrompt={(prompt) => run(prompt)} pending={thread.filter((x) => x.from === 'agent' && x.type === 'action' && x.group === m.id && !x.done).length} onConfirmAll={async () => { for (const x of threadRef.current) { if (x.from === 'agent' && x.type === 'action' && x.group === m.id && !x.done) await submitters.current.get(x.id)?.(); } }} register={(id, fn) => { if (fn) submitters.current.set(id, fn); else submitters.current.delete(id); }} onCancel={(id) => setThread((t) => t.map((x) => (x.id === id ? { ...x, done: { ok: false, message: 'Cancelled. Nothing was changed.' } } as Message : x)))} />}
              </div>
            ))}
            {busy && <div className="ws-agent-msg is-agent is-typing" aria-label="Working"><span /><span /><span /></div>}
          </div>

          <div className="ws-agent-chips">
            {chips.map((chip) => <button key={chip.label} type="button" onClick={chip.act}>{chip.label}</button>)}
            {!!thread.length && <button type="button" onClick={() => { abort.current?.abort(); runId.current++; hush(); setBusy(false); setThread([]); setMentions([]); setFace('idle'); }}>Clear</button>}
          </div>
          <form className="ws-agent-input" onSubmit={(e) => { e.preventDefault(); void run(input); }}>
            <textarea
              ref={field}
              rows={1}
              value={input}
              maxLength={2000}
              placeholder={mic === 'listening' ? (handsFree ? 'Listening… just talk, I answer when you pause' : 'Listening… tap ■ when you\'re done') : mic === 'transcribing' ? 'Turning that into text…' : 'Ask Jarvis, or tell me what to draft…'}
              aria-label="Message Jarvis"
              onChange={(e) => typing(e.target.value)}
              onBlur={() => { if (!busy && face === 'listening') setFace('idle'); }}
              onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); void run(input); } }}
            />
            {micAvailable && <button type="button" className={'ws-agent-mic' + (hearing ? ' is-on' : '') + (mic === 'transcribing' ? ' is-busy' : '') + (mic === 'blocked' ? ' is-blocked' : '')} onClick={listen} disabled={mic === 'transcribing'} aria-pressed={hearing} aria-label={hearing ? 'Stop listening' : mic === 'blocked' ? 'Microphone blocked: tap to try again' : 'Talk to Jarvis'}>{hearing ? <Square size={14} /> : mic === 'blocked' ? <MicOff size={16} /> : <Mic size={16} />}</button>}
            <button type="submit" disabled={!input.trim()} aria-label="Send to Jarvis"><ArrowUp size={16} /></button>
          </form>
        </motion.section>
      )}
    </>
  );
}

function MentionCard({ mention }: { mention: Mention }) {
  const kind = mention.kind === 'deal' ? 'Deal' : mention.kind === 'task' ? 'Task' : mention.kind === 'contact' ? 'Contact' : 'Lead';
  return (
    <a className="ws-agent-mention" href={mention.url}>
      <i>{kind}</i>
      <b>{mention.name}</b>
      {(mention.detail || (mention.label !== mention.name ? mention.label.split(' · ').slice(1).join(' · ') : '')) && <small>{mention.detail || mention.label.split(' · ').slice(1).join(' · ')}</small>}
    </a>
  );
}

function AgentReply({ message, liveText = false, onDraft, onOpenDraft, onAddTask, onSkipTask, onConfirm, onCancel, onPrompt, pending = 0, onConfirmAll, register }: {
  message: Exclude<Message, { from: 'me' }>;
  liveText?: boolean;
  onPrompt: (prompt: string) => void;
  pending?: number;
  onConfirmAll?: () => void;
  register?: (id: string, fn: (() => Promise<void>) | null) => void;
  onConfirm: (message: Extract<Message, { type: 'action' }>, fields: Record<string, string>) => Promise<string | null>;
  onCancel: (id: string) => void;
  onDraft: (lead: string) => void;
  onOpenDraft: (draft: Draft) => void;
  onAddTask: (message: Extract<Message, { type: 'task' }>) => void;
  onSkipTask: (id: string) => void;
}) {
  const [subject, setSubject] = React.useState(message.type === 'draft' ? message.draft.subject : '');
  const [body, setBody] = React.useState(message.type === 'draft' ? message.draft.body : '');
  const [copied, setCopied] = React.useState(false);
  const [values, setValues] = React.useState<Record<string, string>>(() => (message.type === 'action' ? Object.fromEntries(message.proposal.fields.map((f) => [f.name, String(f.value ?? '')])) : {}));
  const [saving, setSaving] = React.useState(false);
  const [problem, setProblem] = React.useState<string | null>(null);
  const valuesRef = React.useRef(values);
  valuesRef.current = values;
  const busyRef = React.useRef(false);
  const submit = React.useCallback(async () => {
    if (message.type !== 'action' || message.done || busyRef.current) return;
    if (message.proposal.fields.some((f) => f.required && !String(valuesRef.current[f.name] ?? '').trim())) return;
    busyRef.current = true; setSaving(true); setProblem(null);
    setProblem(await onConfirm(message, valuesRef.current));
    busyRef.current = false; setSaving(false);
  }, [message, onConfirm]);
  React.useEffect(() => {
    if (message.type !== 'action' || message.done || !register) return undefined;
    register(message.id, submit);
    return () => register(message.id, null);
  }, [message, register, submit]);

  if (message.type === 'action') {
    const p = message.proposal;
    const missing = p.fields.filter((f) => f.required && !String(values[f.name] ?? '').trim()).map((f) => f.label);
    if (message.done) {
      return (
        <div className="ws-agent-task">
          {message.text && <p>{message.text}</p>}
          <div className={'ws-agent-taskcard' + (message.done.ok ? ' is-done' : ' is-cancelled')}>{message.done.ok ? <Check size={15} /> : <X size={15} />}<div><b>{p.title}{p.lead ? ' · ' + p.lead : ''}</b><small>{message.done.message}</small></div></div>
          {message.done.ok && message.done.url && <div className="ws-agent-actions"><a className="is-link" href={message.done.url}>Open<ArrowRight size={14} /></a></div>}
        </div>
      );
    }
    return (
      <form className="ws-agent-act" data-group={message.group} onSubmit={(e) => { e.preventDefault(); void submit(); }}>
        {message.text && <p>{message.text}</p>}
        <div className="ws-agent-mail">
          <div><span>Change</span><b>{p.title}</b>{p.lead && (p.lead_url ? <a href={p.lead_url}>{p.lead}</a> : <em>{p.lead}</em>)}</div>
          {p.fields.map((f) => (
            <label key={f.name} className={f.type === 'textarea' ? 'is-wide' : ''}>
              <span>{f.label}{f.required ? ' *' : ''}</span>
              {f.type === 'select' ? (
                <select value={values[f.name] ?? ''} onChange={(e) => setValues((v) => ({ ...v, [f.name]: e.target.value }))}>
                  {(f.options ?? []).map((o) => <option key={String(o.value)} value={String(o.value)}>{o.label}</option>)}
                </select>
              ) : f.type === 'textarea' ? (
                <textarea rows={3} value={values[f.name] ?? ''} maxLength={5000} onChange={(e) => setValues((v) => ({ ...v, [f.name]: e.target.value }))} />
              ) : (
                <input type={f.type} inputMode={f.type === 'number' ? 'decimal' : undefined} min={f.type === 'number' ? 0 : undefined} step={f.type === 'number' ? 'any' : undefined} value={values[f.name] ?? ''} maxLength={255} onChange={(e) => setValues((v) => ({ ...v, [f.name]: e.target.value }))} />
              )}
            </label>
          ))}
        </div>
        {problem && <p className="ws-agent-problem" role="alert">{problem}</p>}
        <div className="ws-agent-actions">
          <button type="submit" className="is-primary" disabled={saving || !!missing.length} title={missing.length ? 'Fill in: ' + missing.join(', ') : undefined}>{saving ? 'Saving…' : 'Confirm'}</button>
          <button type="button" onClick={() => onCancel(message.id)} disabled={saving}>Cancel</button>
        </div>
      </form>
    );
  }

  if (message.type === 'brief') {
    return (
      <div className="ws-agent-brief">
        {message.text && <p>{message.text}</p>}
        {message.sections.map((section) => (
          <section key={section.key}>
            <h4>{section.title} <small>{section.items.length}</small></h4>
            <ul>
              {section.items.map((item, i) => (
                <li key={i} className={item.url ? '' : 'is-plain'}>
                  {item.url && (!item.external || /^https?:\/\//i.test(item.url)) ? <a href={item.url} {...(item.external ? { target: '_blank', rel: 'noopener noreferrer nofollow' } : {})}><b>{item.title}</b><small>{item.detail}</small></a> : <div><b>{item.title}</b><small>{item.detail}</small></div>}
                  {item.prompt ? <button type="button" className="ws-agent-do" onClick={() => onPrompt(item.prompt as string)}>{item.prompt_label || 'Handle it'}</button>
                    : item.lead_id && <button type="button" onClick={() => onDraft(item.title)} title="Draft a follow-up email"><Mail size={13} /></button>}
                  {item.url && <ArrowRight size={13} aria-hidden="true" />}
                </li>
              ))}
            </ul>
            {section.actions && section.actions.length > 0 && (
              <div className="ws-agent-oneTap">{section.actions.map((a) => <button key={a.label} type="button" onClick={() => onPrompt(a.prompt)}>{a.label}</button>)}</div>
            )}
          </section>
        ))}
      </div>
    );
  }
  if (message.type === 'draft') {
    const d = message.draft;
    return (
      <div className="ws-agent-draft">
        {message.text && <p>{message.text}</p>}
        {d.review_url && <p className="ws-agent-note">Saved to Jarvis drafts in your inbox. Nothing sends until you approve it.</p>}
        <div className="ws-agent-mail">
          <div><span>To</span>{d.to ? <b>{d.to_name ? `${d.to_name} <${d.to}>` : d.to}</b> : <em>No email on file for {d.lead}</em>}</div>
          <label><span>Subject</span><input value={subject} onChange={(e) => setSubject(e.target.value)} maxLength={255} /></label>
          <textarea value={body} onChange={(e) => setBody(e.target.value)} rows={8} aria-label="Email body" />
        </div>
        <div className="ws-agent-actions">
          {d.review_url && subject === d.subject && body === d.body
            ? <a className="is-primary" href={d.review_url}>Review &amp; send<ArrowRight size={14} /></a>
            : <button type="button" className="is-primary" onClick={() => onOpenDraft({ ...d, subject, body })}>Review &amp; send from lead<ArrowRight size={14} /></button>}
          <button type="button" onClick={() => { void navigator.clipboard?.writeText(`Subject: ${subject}\n\n${body}`); setCopied(true); setTimeout(() => setCopied(false), 1600); }}>{copied ? <Check size={14} /> : <Copy size={14} />}{copied ? 'Copied' : 'Copy'}</button>
        </div>
      </div>
    );
  }
  if (message.type === 'task') {
    const t = message.task;
    return (
      <div className="ws-agent-task">
        {message.text && <p>{message.text}</p>}
        <div className="ws-agent-taskcard"><CheckSquare size={15} /><div><b>{t.title}</b><small>{[t.due ? 'Due ' + new Date(t.due + 'T12:00:00').toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric' }) : 'No due date', t.lead].filter(Boolean).join(' · ')}</small></div></div>
        {message.done ? <p className="ws-agent-note">{message.done === 'added' ? 'Added to your tasks.' : 'Skipped.'}</p> : (
          <div className="ws-agent-actions">
            <button type="button" className="is-primary" onClick={() => onAddTask(message)}>Add task</button>
            <button type="button" onClick={() => onSkipTask(message.id)}>Not now</button>
          </div>
        )}
      </div>
    );
  }
  return (
    <div className="ws-agent-answer">
      {message.type === 'answer' && message.steps && message.steps.length > 0 && (
        <details className="ws-agent-steps"><summary>{message.steps.length === 1 ? message.steps[0] : `Did ${message.steps.length} things`}</summary><ul>{message.steps.map((step, i) => <li key={i}>{step}</li>)}</ul></details>
      )}
      {liveText && !message.text ? <p className="ws-agent-dots" aria-label="Jarvis is talking"><span /><span /><span /></p> : <p className={liveText ? 'is-live' : undefined}>{message.text}</p>}
      {pending > 1 && onConfirmAll && (
        <div className="ws-agent-actions"><button type="button" className="is-primary" onClick={onConfirmAll}><Check size={14} />Confirm all {pending}</button><small className="ws-agent-note">Or check and confirm each card below.</small></div>
      )}
    </div>
  );
}

export default AgentDock;
