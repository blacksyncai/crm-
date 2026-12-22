import * as React from 'react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import { ArrowRight, ArrowUp, Check, CheckSquare, Copy, Mail, Mic, Sparkles, Square, Volume2, VolumeX, X } from 'lucide-react';
import { ParticleAgent, type ParticleAgentState } from '@/components/ui/particle-agent';

/**
 * The CRM agent, docked in a corner of every page. It briefs, drafts and proposes;
 * the person sends, deletes and spends from the CRM's own screens.
 */
export interface AgentDockConfig { briefUrl: string; askUrl: string; speakUrl?: string; voice?: boolean; tasksUrl: string; userName: string; aiReady: boolean }

interface Item { title: string; detail: string; url: string | null; lead_id?: number }
interface Section { key: string; title: string; items: Item[] }
interface Draft { to: string | null; to_name: string | null; subject: string; body: string; lead: string; lead_url: string }
interface TaskProposal { title: string; due: string | null; organization_id: number | null; lead: string | null }
type Message =
  | { id: string; from: 'me'; text: string }
  | { id: string; from: 'agent'; type: 'answer' | 'error'; text: string }
  | { id: string; from: 'agent'; type: 'brief'; text: string; sections: Section[] }
  | { id: string; from: 'agent'; type: 'draft'; text: string; draft: Draft }
  | { id: string; from: 'agent'; type: 'task'; text: string; task: TaskProposal; done?: 'added' | 'skipped' };

const STORE = 'ws-agent-thread';
const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
const uid = () => Math.random().toString(36).slice(2, 10);
type Recognition = { lang: string; interimResults: boolean; continuous: boolean; start(): void; stop(): void; abort(): void; onresult: ((e: { results: ArrayLike<ArrayLike<{ transcript: string }> & { isFinal: boolean }> }) => void) | null; onend: (() => void) | null; onerror: ((e: { error: string }) => void) | null };
const Recognizer = (typeof window !== 'undefined' ? ((window as unknown as Record<string, unknown>).SpeechRecognition || (window as unknown as Record<string, unknown>).webkitSpeechRecognition) : undefined) as (new () => Recognition) | undefined;
const VOICE_KEY = 'ws-jarvis-voice';
const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);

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
  const scroller = React.useRef<HTMLDivElement>(null);
  const field = React.useRef<HTMLTextAreaElement>(null);
  const settle = React.useRef<ReturnType<typeof setTimeout> | null>(null);
  const reduced = useReducedMotion();
  const [voiceOn, setVoiceOn] = React.useState(() => { try { return localStorage.getItem(VOICE_KEY) === '1'; } catch { return false; } });
  const [hearing, setHearing] = React.useState(false);
  const recognition = React.useRef<Recognition | null>(null);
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
  React.useEffect(() => { if (open) { setMounted(true); requestAnimationFrame(() => field.current?.focus()); } else { hush(); recognition.current?.abort(); } }, [open, hush]);

  const after = (state: ParticleAgentState, ms: number) => {
    if (settle.current) clearTimeout(settle.current);
    setFace(state);
    settle.current = setTimeout(() => setFace('idle'), ms);
  };

  const run = async (text: string, kind: 'ask' | 'brief' = 'ask') => {
    if (busy) return;
    const clean = text.trim();
    if (kind === 'ask' && !clean) return;
    setThread((t) => [...t, { id: uid(), from: 'me', text: kind === 'brief' ? 'What needs my attention?' : clean }]);
    setInput('');
    setBusy(true);
    if (settle.current) clearTimeout(settle.current);
    setFace(kind === 'brief' || /attention|brief|focus|today|priorit/i.test(clean) ? 'analyse' : /email|draft|write/i.test(clean) ? 'review' : 'thinking');
    try {
      const data = kind === 'brief' ? await post(config.briefUrl, {}) : await post(config.askUrl, { message: clean });
      const base = { id: uid(), from: 'agent' as const, text: String(data.reply || '') };
      const message: Message = data.type === 'brief' ? { ...base, type: 'brief', sections: data.sections || [] }
        : data.type === 'draft' ? { ...base, type: 'draft', draft: data.draft }
        : data.type === 'task' ? { ...base, type: 'task', task: data.task }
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

  const listen = () => {
    if (!Recognizer) return;
    if (hearing) { recognition.current?.stop(); return; }
    hush();
    const rec = new Recognizer();
    rec.lang = navigator.language || 'en-US'; rec.interimResults = true; rec.continuous = false;
    let heard = '';
    rec.onresult = (event) => {
      heard = Array.from(event.results).map((r) => r[0]?.transcript ?? '').join(' ').trim();
      setInput(heard);
    };
    rec.onerror = (event) => {
      if (event.error === 'not-allowed' || event.error === 'service-not-allowed') setThread((t) => [...t, { id: uid(), from: 'agent', type: 'error', text: 'Microphone access is blocked. Allow it for this site in the browser, then try again.' }]);
    };
    rec.onend = () => {
      setHearing(false); recognition.current = null;
      if (heard) { spokenBy.current = true; void run(heard); } else setFace('idle');
    };
    recognition.current = rec;
    setHearing(true); setFace('voice');
    try { rec.start(); } catch { setHearing(false); setFace('idle'); }
  };

  const typing = (value: string) => {
    setInput(value);
    if (busy) return;
    if (settle.current) clearTimeout(settle.current);
    setFace(value.trim() ? 'listening' : 'idle');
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
                <span aria-live="polite"><i className={'ws-agent-dot is-' + face} />{STATE_LABEL[face] ?? 'Working'}</span>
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
                <p><b>Hi {config.userName.split(' ')[0]}, I'm Jarvis.</b> I can tell you what needs attention across your leads, tasks, calls and deals, draft emails for you to review, and set up tasks.</p>
                {!config.aiReady && <p className="ws-agent-note">The briefing works now. Email drafts and free questions need the AI model turned on in Settings → BlackSync AI.</p>}
                {Recognizer && <p className="ws-agent-note">Tap the mic to talk to me; turn on the speaker to hear replies.</p>}
                <p className="ws-agent-note">I never send, delete or spend anything. You do that, in the CRM.</p>
              </div>
            )}
            {thread.map((m) => (
              <div key={m.id} className={'ws-agent-msg is-' + m.from + ('type' in m ? ' is-' + m.type : '')}>
                {m.from === 'me' ? <p>{m.text}</p> : <AgentReply message={m} onDraft={(lead) => run(`Draft a follow-up email to ${lead}`)} onOpenDraft={openDraft} onAddTask={addTask} onSkipTask={(id) => setThread((t) => t.map((x) => (x.id === id ? { ...x, done: 'skipped' } as Message : x)))} />}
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
              placeholder="Ask Jarvis, or tell me what to draft…"
              aria-label="Message Jarvis"
              onChange={(e) => typing(e.target.value)}
              onBlur={() => { if (!busy && face === 'listening') setFace('idle'); }}
              onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); void run(input); } }}
            />
            {Recognizer && <button type="button" className={'ws-agent-mic' + (hearing ? ' is-on' : '')} onClick={listen} disabled={busy} aria-pressed={hearing} aria-label={hearing ? 'Stop listening' : 'Talk to Jarvis'}>{hearing ? <Square size={14} /> : <Mic size={16} />}</button>}
            <button type="submit" disabled={busy || !input.trim()} aria-label="Send to Jarvis"><ArrowUp size={16} /></button>
          </form>
        </motion.section>
      )}
    </>
  );
}

function AgentReply({ message, onDraft, onOpenDraft, onAddTask, onSkipTask }: {
  message: Exclude<Message, { from: 'me' }>;
  onDraft: (lead: string) => void;
  onOpenDraft: (draft: Draft) => void;
  onAddTask: (message: Extract<Message, { type: 'task' }>) => void;
  onSkipTask: (id: string) => void;
}) {
  const [subject, setSubject] = React.useState(message.type === 'draft' ? message.draft.subject : '');
  const [body, setBody] = React.useState(message.type === 'draft' ? message.draft.body : '');
  const [copied, setCopied] = React.useState(false);

  if (message.type === 'brief') {
    return (
      <div className="ws-agent-brief">
        <p>{message.text}</p>
        {message.sections.map((section) => (
          <section key={section.key}>
            <h4>{section.title} <small>{section.items.length}</small></h4>
            <ul>
              {section.items.map((item, i) => (
                <li key={i}>
                  <a href={item.url ?? '#'}><b>{item.title}</b><small>{item.detail}</small></a>
                  {item.lead_id && <button type="button" onClick={() => onDraft(item.title)} title="Draft a follow-up email"><Mail size={13} /></button>}
                  <ArrowRight size={13} aria-hidden="true" />
                </li>
              ))}
            </ul>
          </section>
        ))}
      </div>
    );
  }
  if (message.type === 'draft') {
    const d = message.draft;
    return (
      <div className="ws-agent-draft">
        <p>{message.text}</p>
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
        <p>{message.text}</p>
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
  return <p>{message.text}</p>;
}

export default AgentDock;
