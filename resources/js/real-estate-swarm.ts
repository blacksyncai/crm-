// Swarm analysis: pull many listings in an area, read each as a wholesale deal, and open any one for
// comps, an AI repair estimate from its photos and a max offer at a chosen % of ARV.
import maplibregl, { type Map as MLMap, type Marker } from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';
import '../css/real-estate-swarm.css';

interface Deal {
  key: string; market: string; address: string; city: string | null; state: string | null; zip: string | null; full: string;
  lat: number | null; lng: number | null; beds: number | null; baths: number | null; sqft: number | null; year_built: number | null;
  status: string | null; price: number | null; days_on_market: number | null; url: string | null; photos: string[]; description: string | null;
  arv: number | null; arv_from: string | null; rehab_level: 'light' | 'medium' | 'heavy'; rehab: number | null; max_offer: number | null; spread: number | null;
  per_sqft: number | null; signals: string[]; last_sale_price: number | null; last_sale_date: string | null; score: number;
}
interface Comp { address: string; city: string | null; zip: string | null; lat: number | null; lng: number | null; beds: number | null; baths: number | null; sqft: number | null; sold_price: number; sold_date: string | null; photo: string | null; miles: number | null; per_sqft: number | null; off?: boolean }
interface Repairs { items: { area: string; condition: string; note: string; cost: number; photo: string | null }[]; total: number; confidence: number; summary: string; photos: number }
interface Config { routes: Record<string, string>; rehab: Record<string, number>; rehabCap?: Record<string, number>; pct: number; canSave: boolean; ai: boolean; place: string | null; pipelines?: { id: number; name: string }[] }
interface Saved { id: number; analyze: string; message: string; deal_id?: number; deal_url?: string; board_url?: string; pipeline?: string }

const cfg: Config = JSON.parse(document.getElementById('sw-config')?.textContent || '{}');
// Deals already put on a pipeline in this visit, by listing key.
const onPipeline = new Map<string, Saved>();
const pipelines = cfg.canSave ? cfg.pipelines || [] : [];
let lastPipeline = pipelines[0]?.id ?? 0;
const csrf = document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content || '';
const $ = <T extends HTMLElement = HTMLElement>(s: string, root: ParentNode = document) => root.querySelector(s) as T;
const esc = (v: unknown) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c] as string));
const money = (n: number | null | undefined) => (n === null || n === undefined ? '—' : '$' + Math.round(n).toLocaleString('en-US'));
const short = (n: number | null | undefined) => (n === null || n === undefined ? '—' : n >= 1e6 ? '$' + (n / 1e6).toFixed(1) + 'M' : '$' + Math.round(n / 1000) + 'K');
const wait = (ms: number) => new Promise((r) => setTimeout(r, ms));

async function post<T>(url: string, body: unknown): Promise<T> {
  const r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) });
  const data = await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(data.message || 'Something went wrong (' + r.status + ').');
  return data as T;
}

const root = $('[data-sw]');
const form = $<HTMLFormElement>('[data-sw-form]');
const list = $('[data-sw-list]');
const sheet = $('[data-sw-sheet]');
const shade = $('[data-sw-shade]');
let market: 'on' | 'off' = 'off';
let limit = 100;
let deals: Deal[] = [];
let running = false;

// ── Controls ──
root.querySelectorAll<HTMLButtonElement>('[data-sw-market]').forEach((b) => b.addEventListener('click', () => {
  market = b.dataset.swMarket as 'on' | 'off';
  root.querySelectorAll('[data-sw-market]').forEach((x) => x.setAttribute('aria-checked', String(x === b)));
  $('[data-sw-market-note]').textContent = market === 'on' ? 'On market: homes for sale now, newest first, plus listed foreclosures.' : 'Off market: expired and withdrawn listings from the past year, plus foreclosures.';
}));
root.querySelectorAll<HTMLButtonElement>('[data-sw-limit]').forEach((b) => b.addEventListener('click', () => {
  limit = Number(b.dataset.swLimit);
  root.querySelectorAll('[data-sw-limit]').forEach((x) => x.setAttribute('aria-checked', String(x === b)));
  $('[data-sw-run-n]').textContent = String(limit);
  $('[data-sw-count-note]').textContent = '· ' + limit + ' listings';
}));
$<HTMLSelectElement>('[data-sw-sort]').addEventListener('change', () => renderList());

// ── Map ──
let map: MLMap | null = null;
let markers: Marker[] = [];
try {
  map = new maplibregl.Map({ container: $('[data-sw-map]'), style: 'https://tiles.openfreemap.org/styles/liberty', center: [-98.5, 39.5], zoom: 3.4, attributionControl: { compact: true } });
  new ResizeObserver(() => map?.resize()).observe($('[data-sw-map]'));
  // Keep the map credits folded to the small (i) button so they do not cover the pins.
  map.on('load', () => document.querySelector('[data-sw-map] .maplibregl-compact-show')?.classList.remove('maplibregl-compact-show'));
} catch { $('[data-sw-map]').innerHTML = '<p class="sw-nomap">This browser cannot draw the map. The deal list still works.</p>'; }

function drawMarkers() {
  if (!map) return;
  markers.forEach((m) => m.remove()); markers = [];
  const bounds = new maplibregl.LngLatBounds();
  for (const d of deals) {
    if (d.lat === null || d.lng === null) continue;
    const el = document.createElement('button');
    el.type = 'button'; el.className = 'sw-pin' + (d.spread !== null && d.spread >= 0 ? ' is-win' : '');
    el.textContent = short(d.max_offer ?? d.price); el.title = d.address; el.setAttribute('aria-label', 'Open ' + d.address);
    el.addEventListener('click', (e) => { e.stopPropagation(); open(d.key); });
    markers.push(new maplibregl.Marker({ element: el }).setLngLat([d.lng, d.lat]).addTo(map));
    bounds.extend([d.lng, d.lat]);
  }
  if (!bounds.isEmpty()) map.fitBounds(bounds, { padding: 50, maxZoom: 14, duration: 600 });
}

// ── Run ──
form.addEventListener('submit', async (e) => {
  e.preventDefault();
  if (running) return;
  const location = String(new FormData(form).get('location') || '').trim();
  if (location.length < 2) return;
  running = true; deals = []; list.innerHTML = ''; $('[data-sw-results]').hidden = false;
  const run = $<HTMLButtonElement>('[data-sw-run]'); run.disabled = true; run.classList.add('is-busy');
  const found = $('[data-sw-found]'); const bar = $('[data-sw-bar]'); const label = $('[data-sw-progress-label]');
  $('[data-sw-progress]').hidden = false; found.textContent = '0'; bar.style.width = '4%';
  // Two pulls so the list fills as each lands: the main one, then foreclosures.
  const batches: { batch: string; limit: number; text: string }[] = market === 'on'
    ? [{ batch: 'for_sale', limit, text: 'homes for sale' }, { batch: 'foreclosure', limit: Math.min(50, Math.max(10, Math.round(limit / 2))), text: 'foreclosures' }]
    : [{ batch: 'expired', limit, text: 'expired and withdrawn listings' }, { batch: 'foreclosure', limit: Math.min(50, Math.max(10, Math.round(limit / 2))), text: 'foreclosures' }];
  let errors: string[] = [];
  for (const [i, b] of batches.entries()) {
    label.textContent = 'Pulling ' + b.text + ' in ' + location + '…';
    // A slow pull still shows life: the bar creeps while Realtor.com answers.
    const target = ((i + 1) / batches.length) * 100; let creep = Number.parseFloat(bar.style.width) || 4;
    const t = window.setInterval(() => { creep = Math.min(target - 4, creep + 1.2); bar.style.width = creep + '%'; }, 400);
    try {
      const res = await post<{ deals: Deal[] }>(cfg.routes.run, { location, market, batch: b.batch, limit: b.limit });
      const fresh = res.deals.filter((d) => !deals.some((x) => x.key === d.key));
      // Cards land one after another, with the count running up, like a live scan.
      for (const [n, d] of fresh.entries()) {
        deals.push(d);
        if (n % Math.max(1, Math.round(fresh.length / 40)) === 0 || n === fresh.length - 1) { found.textContent = String(deals.length); renderList(); await wait(18); }
      }
    } catch (err) { errors.push(err instanceof Error ? err.message : 'Pull failed.'); }
    window.clearInterval(t); bar.style.width = target + '%';
  }
  found.textContent = String(deals.length); renderList(); drawMarkers();
  label.textContent = deals.length ? deals.length + ' deals read in ' + location + (errors.length ? '. ' + errors[0] : '.') : errors[0] || 'No listings found there. Try a city and state, or a ZIP.';
  window.setTimeout(() => { if (deals.length) $('[data-sw-progress]').hidden = true; }, 2500);
  running = false; run.disabled = false; run.classList.remove('is-busy');
});

function sorted(): Deal[] {
  const by = $<HTMLSelectElement>('[data-sw-sort]').value;
  const v = (d: Deal) => by === 'spread' ? -(d.spread ?? -1e9) : by === 'price' ? (d.price ?? 1e12) : by === 'dom' ? -(d.days_on_market ?? 0) : -d.score;
  return [...deals].sort((a, b) => v(a) - v(b));
}

function card(d: Deal): string {
  const status = d.status === 'active' ? 'For sale' : d.status === 'expired' ? 'Expired listing' : d.status === 'withdrawn' ? 'Withdrawn' : d.status === 'off_market' ? 'Off market' : d.status || 'Listing';
  const good = d.spread !== null && d.spread >= 0;
  const added = onPipeline.get(d.key);
  const quick = pipelines.length ? (added?.deal_url ? `<a class="sw-quick is-done" href="${esc(added.deal_url)}" title="On ${esc(added.pipeline || 'a pipeline')}">✓ In pipeline</a>`
    : `<button type="button" class="sw-quick" data-sw-quick="${esc(d.key)}" title="Add to ${esc(pipelines.find((x) => x.id === lastPipeline)?.name || 'pipeline')}">+ Pipeline</button>`) : '';
  return `<li class="sw-li">${quick}<button type="button" class="sw-deal" data-key="${esc(d.key)}">
    <span class="sw-deal-photo">${d.photos[0] ? `<img src="${esc(d.photos[0])}" alt="" loading="lazy">` : '<i>No photo</i>'}</span>
    <span class="sw-deal-body">
      <b class="sw-deal-addr">${esc(d.address)}</b>
      <span class="sw-deal-meta"><i class="sw-dot is-${esc(d.status || 'none')}"></i>${esc(status)}${d.price ? ' · ' + money(d.price) : ''}</span>
      <span class="sw-deal-meta">${d.beds ?? '?'} bd · ${d.baths ?? '?'} ba${d.sqft ? ' · ' + d.sqft.toLocaleString() + ' sqft' : ''}</span>
      <span class="sw-deal-max">Max offer <strong class="${good ? 'is-good' : ''}">${d.max_offer === 0 ? 'No room' : money(d.max_offer)}</strong></span>
    </span>
    <span class="sw-deal-row"><span><small>ARV</small>${money(d.arv)}</span><span><small>Rehab</small>${money(d.rehab)}</span><span><small>Per sqft</small>${d.per_sqft ? '$' + d.per_sqft : '—'}</span><span><small>Spread</small><em class="${good ? 'is-good' : 'is-bad'}">${d.spread === null ? '—' : (d.spread >= 0 ? '+' : '−') + money(Math.abs(d.spread))}</em></span></span>
    ${d.signals.length ? `<span class="sw-deal-signal">${esc(d.signals[0])}</span>` : ''}
  </button></li>`;
}

function renderList() {
  list.innerHTML = sorted().map(card).join('');
}
list.addEventListener('click', (e) => {
  const q = (e.target as HTMLElement).closest<HTMLButtonElement>('[data-sw-quick]');
  if (q) { quickAdd(q); return; }
  const b = (e.target as HTMLElement).closest<HTMLElement>('[data-key]'); if (b) open(b.dataset.key as string);
});

// One tap from the list: the deal goes on the last pipeline used, with the list's own numbers.
async function quickAdd(b: HTMLButtonElement) {
  const d = deals.find((x) => x.key === b.dataset.swQuick); if (!d || !lastPipeline) return;
  b.disabled = true; b.textContent = 'Adding…';
  try {
    const res = await post<Saved>(cfg.routes.save, { key: d.key, arv: d.arv, rehab: d.rehab, pct: cfg.pct, pipeline_id: lastPipeline, offer: d.max_offer });
    onPipeline.set(d.key, res);
    b.outerHTML = `<a class="sw-quick is-done" href="${esc(res.deal_url || '#')}" title="${esc(res.message)}">✓ In pipeline</a>`;
  } catch (err) { b.disabled = false; b.textContent = '+ Pipeline'; b.title = err instanceof Error ? err.message : 'Could not add it.'; }
}

// ── Property sheet ──
interface Pick { deal: Deal; pct: number; level: 'light' | 'medium' | 'heavy' | 'ai'; rehab: number | null; repairs: Repairs | null; comps: Comp[]; compsArv: number | null; useComps: boolean; saved: { id: number; analyze: string } | null }
let pick: Pick | null = null;
let compMap: MLMap | null = null;

function arvOf(p: Pick): number | null { return p.useComps && p.compsArv ? p.compsArv : p.deal.arv; }
function rehabOf(p: Pick): number | null {
  if (p.level === 'ai' && p.repairs) return p.repairs.total;
  const level = p.level === 'ai' ? p.deal.rehab_level : p.level;
  if (!p.deal.sqft) return p.deal.rehab;
  // Same rule as the server: the $/sqft rate, held under the level's share of the ARV.
  const a = arvOf(p); const byArea = cfg.rehab[level] * p.deal.sqft; const cap = a && cfg.rehabCap ? (a * cfg.rehabCap[level]) / 100 : byArea;
  return Math.round(Math.min(byArea, cap) / 100) * 100;
}
function maxOf(p: Pick): number | null { const a = arvOf(p); return a ? Math.max(0, Math.round((a * p.pct) / 100 - (rehabOf(p) ?? 0))) : null; }
function compsArv(sqft: number | null, comps: Comp[]): number | null {
  const per = comps.filter((c) => !c.off && c.sold_price > 0 && (c.sqft ?? 0) > 300).map((c) => c.sold_price / (c.sqft as number)).sort((a, b) => a - b);
  if (!sqft || !per.length) return null;
  const m = Math.floor(per.length / 2); const med = per.length % 2 ? per[m] : (per[m - 1] + per[m]) / 2;
  return Math.round((med * sqft) / 1000) * 1000;
}

function open(key: string) {
  const deal = deals.find((d) => d.key === key); if (!deal) return;
  pick = { deal, pct: cfg.pct, level: deal.rehab_level, rehab: deal.rehab, repairs: null, comps: [], compsArv: null, useComps: false, saved: null };
  sheet.hidden = false; shade.hidden = false; document.body.classList.add('sw-sheet-open');
  renderSheet(); sheet.scrollTop = 0;
  loadComps();
}
function close() { sheet.hidden = true; shade.hidden = true; document.body.classList.remove('sw-sheet-open'); compMap?.remove(); compMap = null; pick = null; }
shade.addEventListener('click', close);
document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && pick) close(); });

/** $0 reads like a bug: when repairs eat the whole margin, say so. */
function maxLabel(m: number | null): string { return m === 0 ? 'No room at this %' : money(m); }

function mathLine(p: Pick): string {
  const a = arvOf(p); const r = rehabOf(p) ?? 0; const m = maxOf(p);
  return `${money(a)} ARV × ${p.pct}% = ${money(a ? (a * p.pct) / 100 : null)}, minus ${money(r)} repairs = <b>${money(m)}</b> max offer${p.deal.price ? `. Asking ${money(p.deal.price)}: ${m !== null && m >= p.deal.price ? '<em class="is-good">at or under your max</em>' : '<em class="is-bad">' + money(p.deal.price - (m ?? 0)) + ' over your max</em>'}` : ''}.`;
}

function renderSheet() {
  if (!pick) return;
  const p = pick; const d = p.deal; const a = arvOf(p); const m = maxOf(p);
  const levels = (['light', 'medium', 'heavy'] as const).map((l) => `<button type="button" data-sw-level="${l}" aria-pressed="${p.level === l}">${l[0].toUpperCase() + l.slice(1)} <small>$${cfg.rehab[l]}/sqft</small></button>`).join('');
  sheet.innerHTML = `
    <div class="sw-sheet-top"><button type="button" class="sw-x" data-sw-close aria-label="Close">×</button></div>
    <div class="sw-gallery">${d.photos.length ? d.photos.map((u, i) => `<img src="${esc(u)}" alt="Photo ${i + 1} of ${esc(d.address)}" loading="${i < 2 ? 'eager' : 'lazy'}">`).join('') : '<p class="sw-nophoto">No listing photos.</p>'}</div>
    <div class="sw-maxbar"><span>Max offer <b data-sw-max>${maxLabel(m)}</b></span><button type="button" data-sw-math-toggle>See the math</button></div>
    <p class="sw-math" data-sw-math hidden>${mathLine(p)}</p>
    <section class="sw-sec">
      <p class="sw-arv" data-sw-arv>${money(a)}</p>
      <p class="sw-sub">After repair value · <span data-sw-arv-from>${p.useComps && p.compsArv ? 'median of the comps you kept' : esc(d.arv_from || 'not known')}</span></p>
      <p class="sw-facts">${d.beds ?? '?'} beds · ${d.baths ?? '?'} baths${d.sqft ? ' · ' + d.sqft.toLocaleString() + ' sqft' : ''}${d.year_built ? ' · built ' + d.year_built : ''}</p>
      <p class="sw-addr">${esc(d.full)}</p>
      <dl class="sw-kv">
        <div><dt>Asking</dt><dd>${money(d.price)}</dd></div><div><dt>Status</dt><dd>${esc(d.status || '—')}</dd></div>
        <div><dt>On market</dt><dd>${d.days_on_market !== null ? d.days_on_market + ' days' : '—'}</dd></div><div><dt>Last sold</dt><dd>${d.last_sale_price ? money(d.last_sale_price) + (d.last_sale_date ? ' · ' + esc(d.last_sale_date.slice(0, 4)) : '') : '—'}</dd></div>
      </dl>
      ${d.signals.length ? `<ul class="sw-signals">${d.signals.map((s) => `<li>${esc(s)}</li>`).join('')}</ul>` : ''}
    </section>
    <section class="sw-sec">
      <h3>Your offer</h3>
      <p class="sw-label">Repairs</p>
      <div class="sw-levels">${levels}${cfg.ai && d.photos.length ? `<button type="button" data-sw-ai aria-pressed="${p.level === 'ai'}">✦ From photos <small>AI</small></button>` : ''}</div>
      <div data-sw-repairs>${repairsHtml(p)}</div>
      <label class="sw-slider"><span>Your % of ARV <b data-sw-pct>${p.pct}%</b> <em data-sw-pct-val>${money(a ? (a * p.pct) / 100 : null)}</em></span>
        <input type="range" min="50" max="90" step="1" value="${p.pct}" data-sw-pct-input aria-label="Percent of ARV"></label>
      <p class="sw-small">Most cash buyers pay about 65 to 75% of ARV minus repairs.</p>
    </section>
    <section class="sw-sec">
      <div class="sw-sec-head"><h3>Comparable sales</h3><select data-sw-radius aria-label="Comp radius"><option value="0.5">½ mile</option><option value="1" selected>1 mile</option><option value="2">2 miles</option><option value="3">3 miles</option></select></div>
      <div data-sw-comps><p class="sw-small">Pulling homes sold nearby in the last 6 months…</p></div>
      <div class="sw-compmap" data-sw-compmap></div>
    </section>
    ${d.description ? `<section class="sw-sec"><h3>From the listing</h3><p class="sw-desc">${esc(d.description)}</p></section>` : ''}
    <div class="sw-actions">
      ${pipelineBox(p)}
      ${p.saved ? `<a class="sw-btn" href="${esc(p.saved.analyze)}">Open deal analyzer</a>` : cfg.canSave ? '<button type="button" class="sw-btn" data-sw-save>♡ Save property</button>' : ''}
      ${d.url ? `<a class="sw-btn" href="${esc(d.url)}" target="_blank" rel="noopener">Listing on Realtor.com</a>` : ''}
    </div>`;
  wire();
}

function pipelineBox(p: Pick): string {
  if (!pipelines.length) return '';
  const done = onPipeline.get(p.deal.key);
  if (done?.deal_url) return `<div class="sw-pipe is-done"><span>✓ ${esc(done.message)}</span><a class="sw-btn is-primary" href="${esc(done.deal_url)}">Open deal</a>${done.board_url ? `<a class="sw-btn" href="${esc(done.board_url)}">See the board</a>` : ''}</div>`;
  return `<div class="sw-pipe"><label class="sw-pipe-pick"><span>Add to</span><select data-sw-pipe aria-label="Pipeline">${pipelines.map((x) => `<option value="${x.id}" ${x.id === lastPipeline ? 'selected' : ''}>${esc(x.name)}</option>`).join('')}</select></label>
    <button type="button" class="sw-btn is-primary" data-sw-addpipe>+ Add to pipeline</button></div>`;
}

async function addToPipeline(e: Event) {
  const p = pick; if (!p) return;
  const b = e.currentTarget as HTMLButtonElement; const sel = $<HTMLSelectElement>('[data-sw-pipe]', sheet);
  lastPipeline = Number(sel.value); b.disabled = true; b.textContent = 'Adding…';
  try {
    const res = await post<Saved>(cfg.routes.save, { key: p.deal.key, arv: arvOf(p), rehab: rehabOf(p), pct: p.pct, pipeline_id: lastPipeline, offer: maxOf(p) });
    onPipeline.set(p.deal.key, res); p.saved = { id: res.id, analyze: res.analyze };
    if (pick === p) renderSheet();
    renderList();
  } catch (err) { b.disabled = false; b.textContent = '+ Add to pipeline'; b.insertAdjacentHTML('afterend', `<span class="sw-small is-bad">${esc(err instanceof Error ? err.message : 'Could not add it.')}</span>`); }
}

function repairsHtml(p: Pick): string {
  if (p.level !== 'ai' || !p.repairs) return `<p class="sw-rehab-total">Repairs <b>${money(rehabOf(p))}</b> <small>${p.deal.sqft ? '$' + cfg.rehab[p.level === 'ai' ? p.deal.rehab_level : p.level] + ' × ' + p.deal.sqft.toLocaleString() + ' sqft' : 'no size on file'}</small></p>`;
  const r = p.repairs;
  return `<ul class="sw-repairs">${r.items.map((i) => `<li>${i.photo ? `<img src="${esc(i.photo)}" alt="" loading="lazy">` : '<span class="sw-noimg"></span>'}<span><b>${esc(i.area)}</b><small class="${/replace|poor/i.test(i.condition) ? 'is-bad' : ''}">${esc(i.condition)}</small>${i.note ? `<em>${esc(i.note)}</em>` : ''}</span><strong>${money(i.cost)}</strong></li>`).join('') || '<li class="sw-empty">No repairs visible in the photos.</li>'}</ul>
    <p class="sw-rehab-total">AI estimate <b>${money(r.total)}</b></p>
    <p class="sw-small">${esc(r.summary)} AI confidence ${r.confidence}%, from ${r.photos} photos and the listing text. A starting point only: always check with a walkthrough.</p>`;
}

function refreshNumbers() {
  if (!pick) return;
  const p = pick; const a = arvOf(p);
  $('[data-sw-max]', sheet).textContent = maxLabel(maxOf(p));
  $('[data-sw-arv]', sheet).textContent = money(a);
  $('[data-sw-arv-from]', sheet).textContent = p.useComps && p.compsArv ? 'median of the comps you kept' : p.deal.arv_from || 'not known';
  $('[data-sw-pct]', sheet).textContent = p.pct + '%';
  $('[data-sw-pct-val]', sheet).textContent = money(a ? (a * p.pct) / 100 : null);
  $('[data-sw-math]', sheet).innerHTML = mathLine(p);
  $('[data-sw-repairs]', sheet).innerHTML = repairsHtml(p);
  sheet.querySelectorAll('[data-sw-level],[data-sw-ai]').forEach((b) => b.setAttribute('aria-pressed', String((b as HTMLElement).dataset.swLevel ? p.level === (b as HTMLElement).dataset.swLevel : p.level === 'ai')));
}

function wire() {
  const p = pick as Pick;
  $('[data-sw-close]', sheet).addEventListener('click', close);
  $('[data-sw-math-toggle]', sheet).addEventListener('click', () => { const el = $('[data-sw-math]', sheet); el.hidden = !el.hidden; });
  $<HTMLInputElement>('[data-sw-pct-input]', sheet).addEventListener('input', (e) => { p.pct = Number((e.target as HTMLInputElement).value); refreshNumbers(); });
  sheet.querySelectorAll<HTMLButtonElement>('[data-sw-level]').forEach((b) => b.addEventListener('click', () => { p.level = b.dataset.swLevel as Pick['level']; refreshNumbers(); }));
  sheet.querySelector<HTMLButtonElement>('[data-sw-ai]')?.addEventListener('click', aiRepairs);
  $<HTMLSelectElement>('[data-sw-radius]', sheet).addEventListener('change', () => loadComps());
  sheet.querySelector<HTMLButtonElement>('[data-sw-save]')?.addEventListener('click', save);
  sheet.querySelector<HTMLButtonElement>('[data-sw-addpipe]')?.addEventListener('click', addToPipeline);
}

async function aiRepairs(e: Event) {
  const p = pick; if (!p) return;
  if (p.repairs) { p.level = 'ai'; refreshNumbers(); return; }
  const b = e.currentTarget as HTMLButtonElement; b.disabled = true; b.innerHTML = '✦ Looking at the photos…';
  try { p.repairs = await post<Repairs>(cfg.routes.repairs, { key: p.deal.key }); if (pick === p) { p.level = 'ai'; refreshNumbers(); } }
  catch (err) { $('[data-sw-repairs]', sheet).innerHTML = `<p class="sw-small is-bad">${esc(err instanceof Error ? err.message : 'The estimate failed.')}</p>`; }
  finally { b.disabled = false; b.innerHTML = '✦ From photos <small>AI</small>'; }
}

async function loadComps() {
  const p = pick; if (!p) return;
  const radius = Number($<HTMLSelectElement>('[data-sw-radius]', sheet)?.value || 1);
  const box = $('[data-sw-comps]', sheet); box.innerHTML = '<p class="sw-small">Pulling homes sold nearby in the last 6 months…</p>';
  try {
    const res = await post<{ comps: Comp[]; arv: number | null }>(cfg.routes.comps, { key: p.deal.key, radius });
    if (pick !== p) return;
    p.comps = res.comps.map((c, i) => ({ ...c, off: i >= 6 }));
    p.compsArv = compsArv(p.deal.sqft, p.comps); p.useComps = !!p.compsArv;
    renderComps(); refreshNumbers();
  } catch (err) { if (pick === p) box.innerHTML = `<p class="sw-small is-bad">${esc(err instanceof Error ? err.message : 'Comps failed.')}</p>`; }
}

function renderComps() {
  const p = pick; if (!p) return;
  const box = $('[data-sw-comps]', sheet);
  if (!p.comps.length) { box.innerHTML = '<p class="sw-small">No sales found nearby in the last 6 months. Try a wider radius.</p>'; return; }
  box.innerHTML = `<p class="sw-small">${p.comps.filter((c) => !c.off).length} of ${p.comps.length} kept. Tap a comp to keep or drop it; the ARV uses the median price per sqft of the ones kept.
      <label class="sw-usecomps"><input type="checkbox" data-sw-usecomps ${p.useComps ? 'checked' : ''} ${p.compsArv ? '' : 'disabled'}> Use comps for ARV</label></p>
    <div class="sw-comps">${p.comps.map((c, i) => `<button type="button" class="sw-comp${c.off ? ' is-off' : ''}" data-comp="${i}" aria-pressed="${!c.off}">
      <span class="sw-comp-photo">${c.photo ? `<img src="${esc(c.photo)}" alt="" loading="lazy">` : ''}<i>${c.off ? '+' : '−'}</i></span>
      <b>${money(c.sold_price)}</b><small>${c.beds ?? '?'} bd · ${c.baths ?? '?'} ba${c.sqft ? ' · ' + (c.sqft / 1000).toFixed(1) + 'k sqft' : ''}</small>
      <small>${esc(c.address)}</small><small class="sw-comp-when">Sold ${esc((c.sold_date || '').slice(0, 7))}${c.miles !== null ? ' · ' + c.miles + ' mi' : ''}${c.per_sqft ? ' · $' + c.per_sqft + '/sqft' : ''}</small></button>`).join('')}</div>`;
  box.querySelectorAll<HTMLButtonElement>('[data-comp]').forEach((b) => b.addEventListener('click', () => {
    const c = p.comps[Number(b.dataset.comp)]; c.off = !c.off;
    p.compsArv = compsArv(p.deal.sqft, p.comps); if (!p.compsArv) p.useComps = false;
    renderComps(); refreshNumbers();
  }));
  box.querySelector<HTMLInputElement>('[data-sw-usecomps]')?.addEventListener('change', (e) => { p.useComps = (e.target as HTMLInputElement).checked; refreshNumbers(); });
  drawCompMap(p);
}

function drawCompMap(p: Pick) {
  const el = sheet.querySelector<HTMLElement>('[data-sw-compmap]'); if (!el || p.deal.lat === null || p.deal.lng === null) return;
  try {
    compMap?.remove();
    compMap = new maplibregl.Map({ container: el, style: 'https://tiles.openfreemap.org/styles/liberty', center: [p.deal.lng, p.deal.lat], zoom: 14, attributionControl: { compact: true }, interactive: true });
    const bounds = new maplibregl.LngLatBounds([p.deal.lng, p.deal.lat], [p.deal.lng, p.deal.lat]);
    const home = document.createElement('span'); home.className = 'sw-pin is-home'; home.textContent = 'This house';
    new maplibregl.Marker({ element: home }).setLngLat([p.deal.lng, p.deal.lat]).addTo(compMap);
    for (const c of p.comps) {
      if (c.lat === null || c.lng === null) continue;
      const m = document.createElement('span'); m.className = 'sw-pin' + (c.off ? ' is-off' : ' is-comp'); m.textContent = short(c.sold_price);
      new maplibregl.Marker({ element: m }).setLngLat([c.lng, c.lat]).addTo(compMap); bounds.extend([c.lng, c.lat]);
    }
    compMap.fitBounds(bounds, { padding: 30, maxZoom: 15, duration: 0 });
    compMap.on('load', () => el.querySelector('.maplibregl-compact-show')?.classList.remove('maplibregl-compact-show'));
  } catch { el.hidden = true; }
}

async function save(e: Event) {
  const p = pick; if (!p) return;
  const b = e.currentTarget as HTMLButtonElement; b.disabled = true; b.textContent = 'Saving…';
  try {
    const res = await post<{ id: number; analyze: string; message: string }>(cfg.routes.save, { key: p.deal.key, arv: arvOf(p), rehab: rehabOf(p), pct: p.pct });
    p.saved = { id: res.id, analyze: res.analyze };
    b.outerHTML = `<a class="sw-btn" href="${esc(res.analyze)}">Open deal analyzer</a><span class="sw-small">${esc(res.message)}</span>`;
  } catch (err) { b.disabled = false; b.textContent = '♡ Save property'; b.insertAdjacentHTML('afterend', `<span class="sw-small is-bad">${esc(err instanceof Error ? err.message : 'Save failed.')}</span>`); }
}
