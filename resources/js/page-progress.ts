/**
 * Feedback while the next page loads: a thin bar along the top once a link or form takes longer than a blink, and a
 * form's submit button locks with a spinner so it can't be sent twice. Downloads and new tabs are left alone, and
 * everything resets when the browser brings a page back from its history cache.
 */
const DELAY = 120;
const GIVE_UP = 15000;
let bar: HTMLDivElement | null = null;
let showTimer = 0;
let giveUpTimer = 0;

function ensureBar(): HTMLDivElement {
  if (!bar) {
    bar = document.createElement('div');
    bar.className = 'ws-nav-progress';
    bar.setAttribute('role', 'progressbar');
    bar.setAttribute('aria-label', 'Loading');
    document.body.appendChild(bar);
  }
  return bar;
}

function start(): void {
  window.clearTimeout(showTimer);
  window.clearTimeout(giveUpTimer);
  showTimer = window.setTimeout(() => {
    const el = ensureBar();
    el.classList.remove('is-active', 'is-done');
    void el.offsetWidth; // start from zero so the bar eases in
    el.classList.add('is-active');
    document.documentElement.classList.add('ws-navigating');
  }, DELAY);
  // A download or a response that never leaves the page: put things back.
  giveUpTimer = window.setTimeout(reset, GIVE_UP);
}

function reset(): void {
  window.clearTimeout(showTimer);
  window.clearTimeout(giveUpTimer);
  document.documentElement.classList.remove('ws-navigating');
  if (bar?.classList.contains('is-active')) {
    bar.classList.add('is-done');
    window.setTimeout(() => bar?.classList.remove('is-active', 'is-done'), 300);
  }
  document.querySelectorAll<HTMLButtonElement>('[data-ws-busy-locked]').forEach((button) => {
    button.disabled = false;
    button.removeAttribute('data-ws-busy-locked');
    button.removeAttribute('aria-busy');
    button.classList.remove('is-busy');
  });
}

const looksLikeDownload = (url: URL) => /(export|download|letters|\.csv|\.pdf|\.xlsx?)(\/|\?|$)/i.test(url.pathname + url.search);

document.addEventListener('click', (event) => {
  if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
  const link = (event.target as Element | null)?.closest?.('a[href]') as HTMLAnchorElement | null;
  if (!link || link.hasAttribute('download') || link.hasAttribute('data-no-progress') || (link.target && link.target !== '_self')) return;
  let url: URL;
  try {
    url = new URL(link.href, location.href);
  } catch {
    return;
  }
  if (url.origin !== location.origin || !/^https?:$/.test(url.protocol) || looksLikeDownload(url)) return;
  // Only the hash changes: no page load.
  if (url.pathname === location.pathname && url.search === location.search && url.hash) return;
  // Let other click handlers (menus, drawers, Jarvis) cancel first.
  window.setTimeout(() => { if (!event.defaultPrevented) start(); }, 0);
});

document.addEventListener('submit', (event) => {
  const form = event.target as HTMLFormElement;
  if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-no-progress') || (form.target && form.target !== '_self') || form.method === 'dialog') return;
  const submitter = (event as SubmitEvent).submitter as HTMLButtonElement | null;
  window.setTimeout(() => {
    // An AJAX form stops the browser's own submit; leave it to its own handler.
    if (event.defaultPrevented) return;
    let action: URL | null = null;
    try { action = new URL(form.action, location.href); } catch { /* keep null */ }
    if (action && looksLikeDownload(action)) return;
    start();
    // Disabled after the browser has read the form, so the clicked button's name and value still go with it.
    const buttons = submitter ? [submitter] : [...form.querySelectorAll<HTMLButtonElement>('button[type=submit], button:not([type])')];
    buttons.forEach((button) => {
      if (button.disabled) return;
      button.disabled = true;
      button.dataset.wsBusyLocked = '1';
      button.setAttribute('aria-busy', 'true');
      button.classList.add('is-busy');
    });
  }, 0);
});

window.addEventListener('pageshow', (event) => { if ((event as PageTransitionEvent).persisted) reset(); });
window.addEventListener('ws-progress-reset', reset);

export {};
