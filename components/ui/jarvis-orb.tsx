import * as React from 'react';

export type OrbState = 'idle' | 'listening' | 'thinking' | 'speaking' | 'error';

const PALETTE: Record<OrbState, [string, string, string]> = {
  idle: ['#7dd3fc', '#3b82f6', '#1e1b4b'],
  speaking: ['#a5f3fc', '#38bdf8', '#312e81'],
  listening: ['#bbf7d0', '#22c55e', '#064e3b'],
  thinking: ['#e9d5ff', '#a855f7', '#2e1065'],
  error: ['#fecaca', '#ef4444', '#450a0a'],
};

/**
 * Jarvis's face: a glowing orb that breathes when idle and swells with his voice
 * (or yours, while listening). level is read every frame from a ref, 0 to 1.
 */
export function JarvisOrb({ state, level, className, label, onPress }: {
  state: OrbState;
  level: React.MutableRefObject<number>;
  className?: string;
  label?: string;
  onPress?: () => void;
}) {
  const canvas = React.useRef<HTMLCanvasElement>(null);
  const stateRef = React.useRef(state);
  stateRef.current = state;

  React.useEffect(() => {
    const el = canvas.current;
    if (!el) return undefined;
    const ctx = el.getContext('2d');
    if (!ctx) return undefined;
    const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    let frame = 0;
    let smooth = 0;
    let size = 0;
    const fit = () => {
      const box = el.getBoundingClientRect();
      const dpr = Math.min(window.devicePixelRatio || 1, 2);
      size = Math.min(box.width, box.height);
      el.width = Math.round(box.width * dpr);
      el.height = Math.round(box.height * dpr);
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    };
    fit();
    const observer = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(fit) : null;
    observer?.observe(el);

    const draw = (now: number) => {
      const t = now / 1000;
      const s = stateRef.current;
      const [light, mid, deep] = PALETTE[s];
      const target = Math.max(0, Math.min(1, level.current || 0));
      smooth += (target - smooth) * (target > smooth ? 0.35 : 0.12);
      const w = el.clientWidth;
      const h = el.clientHeight;
      const cx = w / 2;
      const cy = h / 2;
      const base = size * 0.24;
      const breathe = reduced ? 0 : Math.sin(t * (s === 'thinking' ? 3.2 : 1.6)) * 0.035;
      const r = base * (1 + breathe + smooth * 0.22);
      ctx.clearRect(0, 0, w, h);

      // Outer glow.
      const reach = Math.min(Math.min(w, h) * 0.5, r * (2.1 + smooth * 0.6));
      const glow = ctx.createRadialGradient(cx, cy, r * 0.6, cx, cy, reach);
      glow.addColorStop(0, mid + 'aa');
      glow.addColorStop(0.45, mid + '33');
      glow.addColorStop(1, mid + '00');
      ctx.fillStyle = glow;
      ctx.beginPath();
      ctx.arc(cx, cy, reach, 0, Math.PI * 2);
      ctx.fill();

      // A soft, slightly wobbling body: it ripples more as the voice gets louder.
      ctx.beginPath();
      const points = 72;
      const wobble = reduced ? 0 : 0.025 + smooth * 0.09;
      for (let i = 0; i <= points; i++) {
        const a = (i / points) * Math.PI * 2;
        const n = Math.sin(a * 3 + t * 1.7) * 0.5 + Math.sin(a * 5 - t * 2.3) * 0.3 + Math.sin(a * 2 + t * 0.9) * 0.2;
        const rr = r * (1 + n * wobble);
        const x = cx + Math.cos(a) * rr;
        const y = cy + Math.sin(a) * rr;
        if (i === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
      }
      ctx.closePath();
      const body = ctx.createRadialGradient(cx - r * 0.35, cy - r * 0.4, r * 0.1, cx, cy, r * 1.05);
      body.addColorStop(0, '#ffffff');
      body.addColorStop(0.18, light);
      body.addColorStop(0.6, mid);
      body.addColorStop(1, deep);
      ctx.fillStyle = body;
      ctx.shadowColor = mid;
      ctx.shadowBlur = 30 + smooth * 40;
      ctx.fill();
      ctx.shadowBlur = 0;

      // A thin orbiting ring while thinking.
      if (s === 'thinking' && !reduced) {
        ctx.strokeStyle = light + 'cc';
        ctx.lineWidth = 2;
        ctx.beginPath();
        ctx.arc(cx, cy, r * 1.28, t * 2.4, t * 2.4 + Math.PI * 0.7);
        ctx.stroke();
      }
      frame = requestAnimationFrame(draw);
    };
    frame = requestAnimationFrame(draw);

    return () => { cancelAnimationFrame(frame); observer?.disconnect(); };
  }, [level]);

  return (
    <button type="button" className={'ws-jarvis-orb ' + (className ?? '')} onClick={onPress} aria-label={label ?? 'Jarvis'} title={label}>
      <canvas ref={canvas} aria-hidden="true" />
    </button>
  );
}

export default JarvisOrb;
