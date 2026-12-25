/**
 * The write fence: while Jarvis drives the screen, no request that could change data (anything but GET or HEAD)
 * leaves the page unless the person allowed that step or touched the page themselves. It does not rely on reading
 * button labels, so a control that saves with JavaScript, autosaves on change or submits a form is held all the same,
 * and the held step comes back to the person as an Allow.
 */
export type Fence = {
  armed: boolean;
  /** Writes pass until this time (ms): set while an allowed step runs. */
  passUntil: number;
  /** Jarvis is acting (or just acted) until this time (ms): the person's touches do not open the fence then. */
  actingUntil: number;
  /** Writes pass until this time (ms): set by the person's own clicks and keys on the page. */
  userUntil: number;
  /** Writes held back, newest last. */
  held: { method: string; url: string; at: number }[];
  /** Jarvis's own endpoints, which always pass. */
  own: string[];
};

const READS = ['GET', 'HEAD', 'OPTIONS'];
/** Background requests every page makes for the person's own session, never for records. */
const HOUSEKEEPING = ['/admin/workspace/preferences/timezone', '/admin/workspace/phone/token'];
const USER_GRACE_MS = 4000;

export function createFence(own: (string | undefined)[]): Fence {
  return { armed: false, passUntil: 0, actingUntil: 0, userUntil: 0, held: [], own: [...HOUSEKEEPING, ...own.filter((u): u is string => !!u).map(pathOf)] };
}

function pathOf(url: string): string {
  try { return new URL(url, 'http://x').pathname; } catch { return url; }
}

/** Would this request go out right now? Records it as held when not. */
export function letThrough(fence: Fence, method: string, url: string, now = Date.now()): boolean {
  const m = (method || 'GET').toUpperCase();
  if (READS.includes(m) || !fence.armed || now < fence.passUntil) return true;
  if (now >= fence.actingUntil && now < fence.userUntil) return true;
  const path = pathOf(url);
  if (fence.own.includes(path) || path.startsWith('/admin/workspace/agent/')) return true;
  fence.held.push({ method: m, url: path, at: now });
  return false;
}

type Win = Window & typeof globalThis & { __jarvisFence?: Fence };

/** Puts the fence on a window (this page or the staged CRM frame). Safe to call again. */
export function installFence(win: Win, fence: Fence): void {
  if (win.__jarvisFence === fence) return;
  const first = !win.__jarvisFence;
  win.__jarvisFence = fence;
  if (!first) return; // the patches below read win.__jarvisFence, so a new fence simply takes over
  const current = () => win.__jarvisFence as Fence;

  const fetch0 = win.fetch?.bind(win);
  if (fetch0) {
    win.fetch = ((input: RequestInfo | URL, init?: RequestInit) => {
      const method = init?.method || (typeof input === 'object' && 'method' in input ? (input as Request).method : 'GET');
      const url = typeof input === 'string' ? input : input instanceof URL ? input.href : (input as Request).url;
      if (!letThrough(current(), method, url)) return Promise.reject(new TypeError('Held by Jarvis: this needs your OK.'));
      return fetch0(input, init);
    }) as typeof fetch;
  }

  const X = win.XMLHttpRequest?.prototype as (XMLHttpRequest & { __jm?: string; __ju?: string }) | undefined;
  if (X) {
    const open0 = X.open;
    const send0 = X.send;
    X.open = function (this: XMLHttpRequest & { __jm?: string; __ju?: string }, method: string, url: string | URL, ...rest: unknown[]) {
      this.__jm = method; this.__ju = String(url);
      return (open0 as (...a: unknown[]) => void).call(this, method, url, ...rest);
    } as typeof X.open;
    X.send = function (this: XMLHttpRequest & { __jm?: string; __ju?: string }, body?: Document | XMLHttpRequestBodyInit | null) {
      if (!letThrough(current(), this.__jm || 'GET', this.__ju || '')) {
        setTimeout(() => { this.dispatchEvent(new win.ProgressEvent('error')); this.dispatchEvent(new win.ProgressEvent('loadend')); }, 0);
        return;
      }
      return send0.call(this, body);
    };
  }

  if (win.navigator && typeof win.navigator.sendBeacon === 'function') {
    const beacon0 = win.navigator.sendBeacon.bind(win.navigator);
    win.navigator.sendBeacon = (url: string | URL, data?: BodyInit | null) => (letThrough(current(), 'POST', String(url)) ? beacon0(url, data) : false);
  }

  const F = win.HTMLFormElement?.prototype;
  if (F) {
    const submit0 = F.submit;
    F.submit = function (this: HTMLFormElement) {
      if (!letThrough(current(), this.getAttribute('method') || 'GET', this.getAttribute('action') || win.location.href)) return;
      return submit0.call(this);
    };
  }
  win.addEventListener('submit', (e: Event) => {
    const form = e.target as HTMLFormElement;
    const by = (e as SubmitEvent).submitter as HTMLButtonElement | null;
    const method = by?.getAttribute('formmethod') || form.getAttribute('method') || 'GET';
    if (!letThrough(current(), method, by?.getAttribute('formaction') || form.getAttribute('action') || win.location.href)) e.preventDefault();
  }, true);

  // The person's own clicks and keys on the page count as their OK for a moment. Jarvis's clicks are synthetic
  // (isTrusted is false), and touches on Jarvis's own bar (Allow, Don't, Stop) never open the fence.
  const touch = (e: Event) => {
    if (!e.isTrusted) return;
    const t = e.target as Element | null;
    if (t && typeof t.closest === 'function' && t.closest('#ws-pilot')) return;
    current().userUntil = Date.now() + USER_GRACE_MS;
  };
  win.addEventListener('pointerdown', touch, true);
  win.addEventListener('keydown', touch, true);
}
