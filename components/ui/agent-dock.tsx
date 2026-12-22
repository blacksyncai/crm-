import * as React from 'react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import { ArrowRight, ArrowUp, Check, CheckSquare, Copy, Mail, Mic, MicOff, Sparkles, Square, Volume2, VolumeX, X } from 'lucide-react';
import { ParticleAgent, type ParticleAgentState } from '@/components/ui/particle-agent';

/**
 * The CRM agent, docked in a corner of every page. It briefs, drafts and proposes;
 * the person sends, deletes and spends from the CRM's own screens.
 */
export interface AgentDockConfig { briefUrl: string; askUrl: string; actUrl?: string; speakUrl?: string; transcribeUrl?: string | null; voice?: boolean; tasksUrl: string; userName: string; aiReady: boolean }

interface Item { title: string; detail: string; url: string | null; lead_id?: number; prompt?: string; prompt_label?: string; external?: boolean }
interface Section { key: string; title: string; items: Item[]; actions?: { label: string; prompt: string }[] }
interface Draft { to: string | null; to_name: string | null; subject: string; body: string; lead: string; lead_url: string }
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
const today = () => new Date().toLocaleDateString('en-CA');
const BRIEF_KEY = 'ws-jarvis-brief-day';
const briefSeen = () => { try { return localStorage.getItem(BRIEF_KEY) === today(); } catch { return true; } };
const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
const uid = () => Math.random().toString(36).slice(2, 10);
type Recognition = { lang: string; interimResults: boolean; continuous: boolean; start(): void; stop(): void; abort(): void; onresult: ((e: { results: ArrayLike<ArrayLike<{ transcript: string }> & { isFinal: boolean }> }) => void) | null; onend: (() => void) | null; onerror: ((e: { error: string }) => void) | null };
const Recognizer = (typeof window !== 'undefined' ? ((window as unknown as Record<string, unknown>).SpeechRecognition || (window as unknown as Record<string, unknown>).webkitSpeechRecognition) : undefined) as (new () => Recognition) | undefined;
const VOICE_KEY = 'ws-jarvis-voice';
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
  const [open, setOpen] = React.useState(false);
  const [mounted, setMounted] = React.useState(false);
  const [input, setInput] = React.useState('');
  const [busy, setBusy] = React.useState(false);
  const [face, setFace] = React.useState<ParticleAgentState>('idle');
  const [thread, setThread] = React.useState<Message[]>(() => {
    try { return JSON.parse(sessionStorage.getItem(STORE) || '[]'); } catch { return []; }
  });
  const threadRef = React.useRef<Message[]>([]);
  threadRef.current = thread;
  // The first time Jarvis opens each day, it starts with the daily brief.
  const [briefDue, setBriefDue] = React.useState(() => !briefSeen());
  // The phone opens Jarvis from the top bar: mark its button too.
  React.useEffect(() => { document.documentElement.toggleAttribute('data-jarvis-brief', briefDue); }, [briefDue]);
  // Each open action card registers how to submit itself, so "Confirm all" can save them one after another.
  const submitters = React.useRef(new Map<string, () => Promise<void>>());
  const scroller = React.useRef<HTMLDivElement>(null);
  const field = React.useRef<HTMLTextAreaElement>(null);
  const settle = React.useRef<ReturnType<typeof setTimeout> | null>(null);
  const reduced = useReducedMotion();
  const [voiceOn, setVoiceOn] = React.useState(() => { try { return localStorage.getItem(VOICE_KEY) === '1'; } catch { return false; } });
  const [mic, setMic] = React.useState<MicState>('off');
  const hearing = mic === 'listening' || mic === 'asking';
  const recognition = React.useRef<Recognition | null>(null);
  const recorder = React.useRef<{ rec: MediaRecorder; stream: MediaStream; timers: number[]; ctx?: AudioContext } | null>(null);
  // On iPhone, Safari's speech recognition is unreliable: record and transcribe on the server instead.
  const useRecorder = !!config.transcribeUrl && canRecord && (isIOS || !Recognizer);
  const micAvailable = useRecorder || !!Recognizer;
  const audio = React.useRef<HTMLAudioElement | null>(null);
  const spokenBy = React.useRef(false);

  const hush = React.useCallback(() => {
    audio.current?.pause(); audio.current = null;
    try { window.speechSynthesis?.cancel(); } catch { /* none */ }
  }, []);

  const speak = React.useCallback(async (text: string) => {
    const clean = text.replace(/\s+/g, ' ').trim().slice(0, 900);
    if (!clean) return;
    hush();
    const done = () => setFace((f) => (f === 'speaking' ? 'idle' : f));
    setFace('speaking');
    try {
      if (config.speakUrl && config.voice) {
        const response = await fetch(config.speakUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ text: clean }) });
        if (response.status === 200) {
          const url = URL.createObjectURL(await response.blob());
          const player = new Audio(url);
          audio.current = player;
          player.onended = () => { URL.revokeObjectURL(url); done(); };
          player.onerror = done;
          await player.play();
          return;
        }
      }
      if (!window.speechSynthesis) { done(); return; }
      const line = new SpeechSynthesisUtterance(clean);
      line.rate = 1.04;
      const preferred = window.speechSynthesis.getVoices().find((v) => /en[-_]US/i.test(v.lang) && /Samantha|Google US|Aria|Jenny|Natural/i.test(v.name));
      if (preferred) line.voice = preferred;
      line.onend = done; line.onerror = done;
      window.speechSynthesis.speak(line);
    } catch { done(); }
  }, [config.speakUrl, config.voice, hush]);

  const toggleVoice = () => setVoiceOn((on) => { const next = !on; try { localStorage.setItem(VOICE_KEY, next ? '1' : '0'); } catch { /* ignore */ } if (!next) { hush(); setFace('idle'); } return next; });

  React.useEffect(() => { try { sessionStorage.setItem(STORE, JSON.stringify(thread.slice(-30))); } catch { /* full */ } }, [thread]);
  React.useEffect(() => { scroller.current?.scrollTo({ top: scroller.current.scrollHeight, behavior: reduced ? 'auto' : 'smooth' }); }, [thread, busy, reduced]);
  React.useEffect(() => {
    const key = (event: KeyboardEvent) => {
      if ((event.metaKey || event.ctrlKey) && !event.shiftKey && event.key.toLowerCase() === 'j') { event.preventDefault(); setOpen((v) => !v); }
      else if (event.key === 'Escape' && open) setOpen(false);
    };
    window.addEventListener('keydown', key);
    const openFromPage = () => setOpen(true);
    window.addEventListener('ws-agent-open', openFromPage);
    return () => { window.removeEventListener('keydown', key); window.removeEventListener('ws-agent-open', openFromPage); };
  }, [open]);
  React.useEffect(() => { if (open) { setMounted(true); try { localStorage.setItem('ws-jarvis-met', '1'); } catch { /* ignore */ } requestAnimationFrame(() => field.current?.focus()); } else { hush(); stopMic(true); } }, [open, hush]);

  const after = (state: ParticleAgentState, ms: number) => {
    if (settle.current) clearTimeout(settle.current);
    setFace(state);
    settle.current = setTimeout(() => setFace('idle'), ms);
  };

  const run = async (text: string, kind: 'ask' | 'brief' = 'ask') => {
    if (busy) return;
    const clean = text.trim();
    if (kind === 'ask' && !clean) return;
    setThread((t) => [...t, { id: uid(), from: 'me', text: kind === 'brief' ? (briefDue ? 'Today\'s brief' : 'What needs my attention?') : clean }]);
    setInput('');
    setBusy(true);
    if (settle.current) clearTimeout(settle.current);
    setFace(kind === 'brief' || /attention|brief|focus|today|priorit/i.test(clean) ? 'analyse' : /email|draft|write/i.test(clean) ? 'review' : 'thinking');
    try {
      const data = kind === 'brief' ? await post(config.briefUrl, {}) : await post(config.askUrl, { message: clean, history: historyOf(threadRef.current), page: { path: location.pathname, title: document.title } });
      const base = { id: uid(), from: 'agent' as const, text: String(data.reply || '') };
      if (data.type === 'agent') {
        const cards: Message[] = (Array.isArray(data.cards) ? data.cards : []).map((c: { type: string; proposal?: Proposal; draft?: Draft; sections?: Section[] }) => (
          c.type === 'action' && c.proposal ? { id: uid(), from: 'agent', type: 'action', text: '', proposal: c.proposal, group: base.id }
            : c.type === 'draft' && c.draft ? { id: uid(), from: 'agent', type: 'draft', text: '', draft: c.draft }
              : { id: uid(), from: 'agent', type: 'brief', text: '', sections: c.sections || [] }) as Message);
        setThread((t) => [...t, { ...base, type: 'answer', steps: Array.isArray(data.steps) ? data.steps : [] }, ...cards]);
        if ((voiceOn || spokenBy.current) && base.text) { void speak(base.text); } else after('speaking', 2400);
        spokenBy.current = false;
        return;
      }
      const message: Message = data.type === 'brief' ? { ...base, type: 'brief', sections: data.sections || [] }
        : data.type === 'draft' ? { ...base, type: 'draft', draft: data.draft }
        : data.type === 'task' ? { ...base, type: 'task', task: data.task }
        : data.type === 'action' && data.proposal ? { ...base, type: 'action', proposal: data.proposal }
        : { ...base, type: data.type === 'error' ? 'error' : 'answer' };
      setThread((t) => [...t, message]);
      if ((voiceOn || spokenBy.current) && data.type !== 'error' && message.text) { void speak(message.text); }
      else after(data.type === 'error' ? 'error' : 'speaking', data.type === 'error' ? 2600 : 2400);
      spokenBy.current = false;
    } catch (error) {
      setThread((t) => [...t, { id: uid(), from: 'agent', type: 'error', text: error instanceof Error ? error.message : 'Something went wrong.' }]);
      after('error', 2600);
    } finally {
      setBusy(false);
    }
  };

  React.useEffect(() => {
    if (!open || !briefDue) return;
    try { localStorage.setItem(BRIEF_KEY, today()); } catch { /* ignore */ }
    setBriefDue(false);
    void run('', 'brief');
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
      void r.ctx?.close().catch(() => undefined);
      recorder.current = null;
      if (discard) { setMic('off'); setFace('idle'); }
    }
    if (recognition.current) { const rec = recognition.current; recognition.current = null; try { discard ? rec.abort() : rec.stop(); } catch { /* ignore */ } if (discard) { setMic('off'); setFace('idle'); } }
  };

  const blocked = () => { stopMic(true); setMic('blocked'); say(isIOS ? BLOCKED_IOS : BLOCKED); after('error', 2600); setTimeout(() => setMic((m) => (m === 'blocked' ? 'off' : m)), 6000); };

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
      if (!text) { say('I didn\'t catch anything. Tap the mic and try again, a little closer.', 'answer'); setFace('idle'); return; }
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
    const timers: number[] = [window.setTimeout(() => stopMic(), 30000)];
    const entry: { rec: MediaRecorder; stream: MediaStream; timers: number[]; ctx?: AudioContext } = { rec, stream, timers };
    recorder.current = entry;
    // Stop by itself after 1.6 s of quiet once you've spoken.
    try {
      const Ctx = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
      const ctx = new Ctx(); entry.ctx = ctx;
      const analyser = ctx.createAnalyser(); analyser.fftSize = 1024;
      ctx.createMediaStreamSource(stream).connect(analyser);
      const buf = new Uint8Array(analyser.fftSize);
      let spoke = false; let quietSince = 0;
      const tick = () => {
        if (recorder.current !== entry) return;
        analyser.getByteTimeDomainData(buf);
        let peak = 0; for (const v of buf) peak = Math.max(peak, Math.abs(v - 128));
        const now = performance.now();
        if (peak > 18) { spoke = true; quietSince = now; } else if (spoke && now - quietSince > 1600) { stopMic(); return; }
        timers.push(window.setTimeout(tick, 120));
      };
      quietSince = performance.now(); tick();
    } catch { /* no level meter: tap to stop, or the 30 s limit */ }
    rec.start();
    setMic('listening');
  };

  const listen = () => {
    if (mic === 'transcribing' || mic === 'asking') return;
    if (hearing) { stopMic(); return; }
    hush();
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
      if (heard) { spokenBy.current = true; void run(heard); } else setFace('idle');
    };
    recognition.current = rec;
    setMic('listening'); setFace('voice');
    // Some browsers start and then never answer: give up after 12 s without a word.
    window.setTimeout(() => { if (recognition.current === rec && !heard) { failed = true; stopMic(true); say(config.transcribeUrl && canRecord ? 'I didn\'t hear anything. Tap the mic and try again.' : 'Voice input isn\'t responding in this browser. Type your message instead.', 'answer'); } }, 12000);
    try { rec.start(); } catch { recognition.current = null; setMic('off'); setFace('idle'); }
  };

  const typing = (value: string) => {
    setInput(value);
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
    location.assign(draft.lead_url + '#agent-draft');
  };

  const chips = [
    { label: 'What needs my attention?', act: () => run('', 'brief') },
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
            onClick={() => setOpen(true)}
            aria-label={`Open Jarvis (${isMac ? '⌘' : 'Ctrl'}+J)`}
            title={`Jarvis · ${isMac ? '⌘' : 'Ctrl'}+J`}
            initial={{ opacity: 0, scale: 0.6 }} animate={{ opacity: 1, scale: 1 }} exit={{ opacity: 0, scale: 0.6 }}
            transition={{ type: 'spring', stiffness: 380, damping: 26 }}
          >
            <span className="ws-agent-orb" aria-hidden="true" />
            <Sparkles size={18} strokeWidth={1.8} aria-hidden="true" />
            {briefDue && <span className="ws-agent-new" aria-label="Today's brief is ready" />}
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
            {open && <ParticleAgent state={face} density={16000} className="absolute inset-0" />}
            <header className="ws-agent-head">
              <div>
                <b>Jarvis</b>
                <span aria-live="polite"><i className={'ws-agent-dot is-' + (mic === 'blocked' ? 'error' : face)} />{MIC_LABEL[mic] || (STATE_LABEL[face] ?? 'Working')}</span>
              </div>
              <div className="ws-agent-headbtns">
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
                {micAvailable && <p className="ws-agent-note">Tap the mic to talk to me; turn on the speaker to hear replies.</p>}
                <p className="ws-agent-note">Nothing is saved until you press Confirm. I never send, delete or spend anything.</p>
              </div>
            )}
            {thread.map((m) => (
              <div key={m.id} className={'ws-agent-msg is-' + m.from + ('type' in m ? ' is-' + m.type : '')}>
                {m.from === 'me' ? <p>{m.text}</p> : <AgentReply message={m} onDraft={(lead) => run(`Draft a follow-up email to ${lead}`)} onOpenDraft={openDraft} onAddTask={addTask} onSkipTask={(id) => setThread((t) => t.map((x) => (x.id === id ? { ...x, done: 'skipped' } as Message : x)))} onConfirm={confirmAction} onPrompt={(prompt) => run(prompt)} pending={thread.filter((x) => x.from === 'agent' && x.type === 'action' && x.group === m.id && !x.done).length} onConfirmAll={async () => { for (const x of threadRef.current) { if (x.from === 'agent' && x.type === 'action' && x.group === m.id && !x.done) await submitters.current.get(x.id)?.(); } }} register={(id, fn) => { if (fn) submitters.current.set(id, fn); else submitters.current.delete(id); }} onCancel={(id) => setThread((t) => t.map((x) => (x.id === id ? { ...x, done: { ok: false, message: 'Cancelled. Nothing was changed.' } } as Message : x)))} />}
              </div>
            ))}
            {busy && <div className="ws-agent-msg is-agent is-typing" aria-label="Working"><span /><span /><span /></div>}
          </div>

          <div className="ws-agent-chips">
            {chips.map((chip) => <button key={chip.label} type="button" onClick={chip.act} disabled={busy}>{chip.label}</button>)}
            {!!thread.length && <button type="button" onClick={() => { setThread([]); setFace('idle'); }} disabled={busy}>Clear</button>}
          </div>
          <form className="ws-agent-input" onSubmit={(e) => { e.preventDefault(); void run(input); }}>
            <textarea
              ref={field}
              rows={1}
              value={input}
              maxLength={2000}
              placeholder={mic === 'listening' ? 'Listening… tap ■ when you\'re done' : mic === 'transcribing' ? 'Turning that into text…' : 'Ask Jarvis, or tell me what to draft…'}
              aria-label="Message Jarvis"
              onChange={(e) => typing(e.target.value)}
              onBlur={() => { if (!busy && face === 'listening') setFace('idle'); }}
              onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); void run(input); } }}
            />
            {micAvailable && <button type="button" className={'ws-agent-mic' + (hearing ? ' is-on' : '') + (mic === 'transcribing' ? ' is-busy' : '') + (mic === 'blocked' ? ' is-blocked' : '')} onClick={listen} disabled={busy || mic === 'transcribing'} aria-pressed={hearing} aria-label={hearing ? 'Stop listening' : mic === 'blocked' ? 'Microphone blocked: tap to try again' : 'Talk to Jarvis'}>{hearing ? <Square size={14} /> : mic === 'blocked' ? <MicOff size={16} /> : <Mic size={16} />}</button>}
            <button type="submit" disabled={busy || !input.trim()} aria-label="Send to Jarvis"><ArrowUp size={16} /></button>
          </form>
        </motion.section>
      )}
    </>
  );
}

function AgentReply({ message, onDraft, onOpenDraft, onAddTask, onSkipTask, onConfirm, onCancel, onPrompt, pending = 0, onConfirmAll, register }: {
  message: Exclude<Message, { from: 'me' }>;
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
        <div className="ws-agent-mail">
          <div><span>To</span>{d.to ? <b>{d.to_name ? `${d.to_name} <${d.to}>` : d.to}</b> : <em>No email on file for {d.lead}</em>}</div>
          <label><span>Subject</span><input value={subject} onChange={(e) => setSubject(e.target.value)} maxLength={255} /></label>
          <textarea value={body} onChange={(e) => setBody(e.target.value)} rows={8} aria-label="Email body" />
        </div>
        <div className="ws-agent-actions">
          <button type="button" className="is-primary" onClick={() => onOpenDraft({ ...d, subject, body })}>Review &amp; send from lead<ArrowRight size={14} /></button>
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
      <p>{message.text}</p>
      {pending > 1 && onConfirmAll && (
        <div className="ws-agent-actions"><button type="button" className="is-primary" onClick={onConfirmAll}><Check size={14} />Confirm all {pending}</button><small className="ws-agent-note">Or check and confirm each card below.</small></div>
      )}
    </div>
  );
}

export default AgentDock;
