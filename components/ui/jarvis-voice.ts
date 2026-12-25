/**
 * Jarvis's voice: text arrives in pieces while the model writes; each finished sentence is
 * turned into speech at once (Cartesia on the server, or the browser's own voice) and played
 * in order, so he starts talking before the reply is complete. It reports the words being
 * spoken (for captions) and the loudness (for the orb), and stop() cuts him off at once.
 */
export interface Caption { words: string[]; shown: number }

interface Options {
  speakUrl?: string;
  server: boolean;
  csrf: () => string;
  level: { current: number };
  onCaption: (caption: Caption | null) => void;
  /** Everything said so far in this reply, as plain text. */
  onProgress: (spoken: string) => void;
  onSpeaking: (speaking: boolean) => void;
}

type Sound = { buffer: AudioBuffer } | { url: string } | null;
interface Item { display: string; speech: string; sound: Promise<Sound> }

/** Text for the caption: markdown and list markers removed. */
export function plain(text: string): string {
  return text.replace(/\*\*|__|[`#>]/g, '').replace(/^\s*[-•*]\s+/gm, '').replace(/[ \t]+/g, ' ');
}

/** Text for the voice: also no links, and dashes read as pauses. */
function speakable(text: string): string {
  return plain(text).replace(/https?:\/\/\S+/g, '').replace(/\s[—–]\s/g, ', ').replace(/\s+/g, ' ').trim();
}

let silent: string | null = null;
export function silence(): string {
  if (silent) return silent;
  const samples = 800;
  const buffer = new ArrayBuffer(44 + samples * 2);
  const v = new DataView(buffer);
  const w = (o: number, s: string) => { for (let i = 0; i < s.length; i++) v.setUint8(o + i, s.charCodeAt(i)); };
  w(0, 'RIFF'); v.setUint32(4, 36 + samples * 2, true); w(8, 'WAVE'); w(12, 'fmt '); v.setUint32(16, 16, true); v.setUint16(20, 1, true); v.setUint16(22, 1, true);
  v.setUint32(24, 8000, true); v.setUint32(28, 16000, true); v.setUint16(32, 2, true); v.setUint16(34, 16, true); w(36, 'data'); v.setUint32(40, samples * 2, true);
  silent = URL.createObjectURL(new Blob([buffer], { type: 'audio/wav' }));
  return silent;
}

export class JarvisVoice {
  private ctx: AudioContext | null = null;
  private analyser: AnalyserNode | null = null;
  private element: HTMLAudioElement | null = null;
  private source: AudioBufferSourceNode | null = null;
  private queue: Item[] = [];
  private pending = '';
  private spoken = '';
  private playing = false;
  private ended = true;
  private gen = 0;
  private frame = 0;
  private sentences = 0;
  private held = '';
  private aborts = new Set<AbortController>();

  constructor(private o: Options) {}

  get busy() { return this.playing || this.queue.length > 0; }

  /** Call from a tap or key press: Safari only lets audio start from one. */
  unlock() {
    try {
      const Ctx = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
      if (!this.ctx && Ctx) {
        this.ctx = new Ctx();
        this.analyser = this.ctx.createAnalyser();
        this.analyser.fftSize = 512;
        this.analyser.connect(this.ctx.destination);
      }
      if (this.ctx && this.ctx.state !== 'running') void this.ctx.resume().catch(() => undefined);
      if (this.ctx) {
        const tick = this.ctx.createBufferSource();
        tick.buffer = this.ctx.createBuffer(1, 1, 22050);
        tick.connect(this.ctx.destination);
        tick.start(0);
      }
    } catch { /* no Web Audio: the audio element below still works */ }
    try {
      if (!this.element) this.element = new Audio();
      if (this.element.paused && !this.playing) {
        this.element.src = silence();
        void this.element.play().catch(() => undefined);
      }
    } catch { /* ignore */ }
  }

  /** A new reply begins: anything still playing stops. */
  begin() {
    this.stop(true);
    this.ended = false;
  }

  /** More text from the model. */
  push(text: string) {
    this.pending += text;
    this.cut(false);
  }

  /** The reply is complete: speak what's left, then go quiet. */
  finish() {
    this.cut(true);
    this.ended = true;
    if (!this.busy) this.idle();
  }

  /** Speak a whole text at once. */
  say(text: string) {
    this.begin();
    this.push(text);
    this.finish();
  }

  /** Cut him off: silence at once, and drop everything queued. */
  stop(report = true) {
    this.gen++;
    cancelAnimationFrame(this.frame);
    try { this.source?.stop(); } catch { /* already stopped */ }
    this.source = null;
    if (this.element && !this.element.paused) this.element.pause();
    try { window.speechSynthesis?.cancel(); } catch { /* none */ }
    this.queue = [];
    this.pending = '';
    this.held = '';
    this.sentences = 0;
    this.aborts.forEach((a) => a.abort());
    this.aborts.clear();
    this.spoken = '';
    this.playing = false;
    this.ended = true;
    this.o.level.current = 0;
    this.o.onCaption(null);
    if (report) this.o.onSpeaking(false);
  }

  private idle() {
    this.o.level.current = 0;
    this.o.onCaption(null);
    this.o.onSpeaking(false);
  }

  /** Splits finished sentences off the text so far (all of it when the reply is complete). */
  private cut(all: boolean) {
    for (;;) {
      const m = /([.!?…]+["'”’)\]]*)(\s+)|\n+/.exec(this.pending);
      if (!m) break;
      const end = m.index + (m[1] ? m[1].length : 0);
      const piece = this.pending.slice(0, end);
      // Keep "e.g." and "Dr." with their sentence.
      if (m[1] === '.' && /\b(e\.g|i\.e|vs|Dr|Mr|Mrs|Ms|St|No|approx|etc)$/i.test(piece)) {
        const next = /([.!?…]+["'”’)\]]*)(\s+)|\n+/.exec(this.pending.slice(m.index + m[0].length));
        if (!next && !all) break;
      }
      this.pending = this.pending.slice(m.index + m[0].length);
      this.gather(piece);
    }
    // A long run without a full stop: break at a comma so he doesn't wait for it.
    if (this.pending.length > 200) {
      const at = Math.max(this.pending.lastIndexOf(', ', 200), this.pending.lastIndexOf('; ', 200));
      if (at > 40) { this.gather(this.pending.slice(0, at + 1)); this.pending = this.pending.slice(at + 2); }
    }
    if (all) {
      if (this.pending.trim()) this.held = (this.held + ' ' + this.pending).trim();
      this.pending = '';
      if (this.held) { this.enqueue(this.held); this.held = ''; }
    }
  }

  /** The first sentence goes out alone, so he starts at once; later ones in chunks of about two lines. */
  private gather(piece: string) {
    piece = piece.replace(/^\s*[-•*]\s+/, '').replace(/^\s*\d+[.)]\s+/, '');
    if (!piece.trim()) return;
    this.sentences++;
    if (this.sentences === 1) { this.enqueue(piece); return; }
    this.held = (this.held + ' ' + piece).trim();
    if (this.held.length >= 140 || !this.playing) { this.enqueue(this.held); this.held = ''; }
  }

  private enqueue(text: string) {
    const display = plain(text).replace(/\s+/g, ' ').trim();
    const speech = speakable(text);
    if (!display) return;
    this.queue.push({ display, speech, sound: speech && /[a-z0-9]/i.test(speech) ? this.fetch(speech) : Promise.resolve(null) });
    void this.pump();
  }

  private async fetch(text: string): Promise<Sound> {
    if (!this.o.server || !this.o.speakUrl) return null;
    const gen = this.gen;
    const controller = new AbortController();
    this.aborts.add(controller);
    try {
      const response = await fetch(this.o.speakUrl, { signal: controller.signal, method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.o.csrf(), 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ text }) });
      if (response.status !== 200 || gen !== this.gen) return null;
      const data = await response.arrayBuffer();
      if (this.ctx) {
        try { return { buffer: await this.ctx.decodeAudioData(data.slice(0)) }; } catch { /* fall back to the element */ }
      }
      return { url: URL.createObjectURL(new Blob([data], { type: 'audio/mpeg' })) };
    } catch {
      return null;
    } finally {
      this.aborts.delete(controller);
    }
  }

  private async pump() {
    if (this.playing) return;
    const item = this.queue.shift();
    if (!item) { if (this.ended) this.idle(); return; }
    this.playing = true;
    this.o.onSpeaking(true);
    const gen = this.gen;
    const sound = await item.sound;
    if (gen !== this.gen) return;
    const words = item.display.split(' ');
    const weights = words.map((w) => w.length + 2);
    const total = weights.reduce((a, b) => a + b, 0);
    const show = (progress: number) => {
      let sum = 0; let shown = 0;
      for (const w of weights) { if (sum > progress * total) break; sum += w; shown++; }
      shown = Math.max(1, Math.min(words.length, shown));
      this.o.onCaption({ words, shown });
      this.o.onProgress((this.spoken + ' ' + words.slice(0, shown).join(' ')).trim());
    };
    const done = () => {
      if (gen !== this.gen) return;
      cancelAnimationFrame(this.frame);
      this.spoken = (this.spoken + ' ' + item.display).trim();
      this.o.onProgress(this.spoken);
      this.source = null;
      this.playing = false;
      this.o.level.current = 0;
      void this.pump();
    };
    const meter = new Uint8Array(256);
    const animate = (progress: () => number, live: boolean) => {
      const step = () => {
        if (gen !== this.gen) return;
        show(Math.min(1, progress()));
        if (live && this.analyser) {
          this.analyser.getByteTimeDomainData(meter);
          let sum = 0; for (const v of meter) { const d = (v - 128) / 128; sum += d * d; }
          this.o.level.current = Math.min(1, Math.sqrt(sum / meter.length) * 4);
        } else {
          const t = performance.now() / 1000;
          this.o.level.current = 0.35 + 0.25 * Math.abs(Math.sin(t * 7.3)) * Math.abs(Math.sin(t * 2.1));
        }
        this.frame = requestAnimationFrame(step);
      };
      step();
    };

    try {
      if (sound && 'buffer' in sound && this.ctx && this.analyser) {
        if (this.ctx.state !== 'running') await this.ctx.resume().catch(() => undefined);
        if (this.ctx.state === 'running') {
          const src = this.ctx.createBufferSource();
          src.buffer = sound.buffer;
          src.connect(this.analyser);
          const start = this.ctx.currentTime;
          src.onended = done;
          this.source = src;
          src.start();
          animate(() => (this.ctx!.currentTime - start) / Math.max(0.2, sound.buffer.duration), true);
          return;
        }
      }
      if (sound && 'url' in sound) {
        const el = this.element ?? (this.element = new Audio());
        el.src = sound.url;
        el.onended = () => { URL.revokeObjectURL(sound.url); done(); };
        el.onerror = done;
        await el.play();
        animate(() => (el.duration ? el.currentTime / el.duration : 0), false);
        return;
      }
      if (item.speech && window.speechSynthesis) {
        const line = new SpeechSynthesisUtterance(item.speech);
        line.rate = 1.04;
        const preferred = window.speechSynthesis.getVoices().find((v) => /en[-_]US/i.test(v.lang) && /Samantha|Google US|Aria|Jenny|Natural/i.test(v.name));
        if (preferred) line.voice = preferred;
        const began = performance.now();
        let spokenChars = 0;
        line.onboundary = (e) => { spokenChars = e.charIndex; };
        line.onend = done;
        line.onerror = done;
        window.speechSynthesis.speak(line);
        const estimate = Math.max(0.6, item.speech.length / 15);
        animate(() => Math.max(spokenChars / item.speech.length, (performance.now() - began) / 1000 / estimate), false);
        return;
      }
      // Nothing to speak with: show the words at reading pace.
      const began = performance.now();
      const span = Math.max(0.6, item.display.length / 18);
      animate(() => (performance.now() - began) / 1000 / span, false);
      setTimeout(done, span * 1000);
    } catch {
      done();
    }
  }
}
