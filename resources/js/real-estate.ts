// Real Estate › Explore: map, synchronized list, property inspector, area selection and lists.
import maplibregl, { type Map as MLMap, type GeoJSONSource, type StyleSpecification } from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';
import '../css/real-estate.css';

type Point = { id: number; lat: number; lng: number; value: number | null; listing: string | null; saved: boolean; score: number; band: string; years_held: number | null; boundary: any };
type Row = { id: number; address: string; type: string | null; beds: number | null; baths: number | null; sqft: number | null; value: number | null; value_kind: string | null; last_sale_date: string | null; last_sale_price: number | null; listing: string | null; saved: boolean; sample: boolean; lat: number | null; lng: number | null; score: number; band: string; motivation?: number; list_count?: number; acres?: number | null; land_use?: string | null };
type Config = any;

const root = document.querySelector<HTMLElement>('[data-re-explore]');
const cfg: Config = JSON.parse(document.getElementById('re-config')?.textContent || '{}');
const csrf = document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content || '';
const toast = (message: string, error = false) => ((window as any).ws?.toast ? (window as any).ws.toast(message, error) : alert(message));
const $ = <T extends Element = HTMLElement>(sel: string, el: ParentNode = document) => el.querySelector(sel) as T;
const esc = (v: unknown) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]!);
const money = (v: number | null | undefined) => (v === null || v === undefined ? '—' : '$' + Math.round(v).toLocaleString('en-US'));
const num = (v: number | null | undefined) => (v === null || v === undefined ? '—' : Number(v).toLocaleString('en-US'));
const url = (name: string, params: Record<string, string | number> = {}) => Object.entries(params).reduce((u, [k, v]) => u.replace(`__${k.toUpperCase()}__`, String(v)), cfg.routes[name] as string);

async function api(method: string, href: string, body?: unknown): Promise<any> {
  const res = await fetch(href, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: body === undefined ? undefined : JSON.stringify(body), credentials: 'same-origin' });
  const data = await res.json().catch(() => ({}));
  if (!res.ok && !data.needs_confirmation) {
    const msg = data.message || (data.errors ? Object.values(data.errors).flat().join(' ') : `Request failed (${res.status})`);
    throw Object.assign(new Error(msg), { status: res.status, data });
  }
  return data;
}

if (root) boot();

function boot() {
  const keys = cfg.keys || {};
  const state = { points: [] as Point[], rows: [] as Row[], cursor: null as string | null, selected: new Set<number>(), focused: null as number | null, metric: 'band', tool: '' as string, draft: [] as [number, number][], abort: null as AbortController | null, mode: 'map' };
  const filtersForm = $<HTMLFormElement>('[data-re-filters]');
  const notice = $('[data-re-notice]');

  // ── Notices: be explicit about what is and is not connected ──
  const providers = Object.fromEntries((cfg.providers || []).map((p: any) => [p.key, p]));
  const notes: string[] = [];
  if (providers.homeharvest?.configured) {
    if (!providers.rentcast?.configured && cfg.can.settings) notes.push(`Search any address, or use Pull listings, for free values, listings and sale history from Realtor.com. Owner names need <a href="${cfg.routes.settings}">RentCast</a>.`);
  } else if (!providers.rentcast?.configured && cfg.can.settings) notes.push(`Search any address to put it on the map. To see values, owners and sale history, <a href="${cfg.routes.settings}">turn on property data</a>.`);
  if (!cfg.hasReal && !cfg.hasSample && cfg.can.edit) notes.push(`<button type="button" class="ws-btn is-sm" data-re-load-sample>Load clearly labelled sample data</button> to try the workspace.`);
  if (notes.length) { notice.innerHTML = notes.map((n) => `<p>${n}</p>`).join(''); notice.hidden = false; }
  notice.addEventListener('click', async (e) => {
    if (!(e.target as HTMLElement).closest('[data-re-load-sample]')) return;
    await api('POST', cfg.routes.sample);
    location.reload();
  });
  if (cfg.hasSample) {
    $('[data-re-sample-toggle]').hidden = false;
    if (!cfg.hasReal) (filtersForm.elements.namedItem('sample') as HTMLInputElement).checked = true;
  }
  refreshListOptions(cfg.lists);

  // ── Map ──
  // Without a MapTiler key the street map comes from OpenFreeMap: free OpenStreetMap tiles, no key, commercial use allowed.
  const freeStyle = 'https://tiles.openfreemap.org/styles/liberty';
  const blankStyle: StyleSpecification = { version: 8, sources: {}, layers: [{ id: 'bg', type: 'background', paint: { 'background-color': '#eef0ec' } }] };
  const styles: Record<string, string | StyleSpecification> = keys.maptiler
    ? { map: `https://api.maptiler.com/maps/streets-v2/style.json?key=${keys.maptiler}`, satellite: `https://api.maptiler.com/maps/hybrid/style.json?key=${keys.maptiler}` }
    : { map: freeStyle, satellite: blankStyle };
  const sampleOn = () => (filtersForm.elements.namedItem('sample') as HTMLInputElement)?.checked;
  const start = cfg.hasSample && !cfg.hasReal ? { lat: 39.7684, lng: -86.1581, zoom: 15.2 } : cfg.center;

  let map: MLMap;
  try {
    map = new maplibregl.Map({ container: $('[data-re-map]'), style: styles.map, center: [start.lng, start.lat], zoom: start.zoom, maxPitch: 75, attributionControl: { compact: true } });
    // The property panel opening or closing changes the map's width: keep the map's own idea of its size in step.
    new ResizeObserver(() => map.resize()).observe($('[data-re-map]'));
  } catch {
    $('[data-re-map]').innerHTML = '<p class="re-nogl">This browser cannot draw the map (WebGL is off). The property list still works.</p>';
    loadRows();
    return;
  }
  map.addControl(new maplibregl.NavigationControl({ visualizePitch: true }), 'top-right');

  function addLayers() {
    if (map.getSource('props')) return;
    map.addSource('parcels', { type: 'geojson', data: empty() });
    map.addSource('props', { type: 'geojson', data: empty() });
    map.addSource('clusters', { type: 'geojson', data: empty() });
    map.addSource('draw', { type: 'geojson', data: empty() });
    map.addLayer({ id: 'parcel-fill', type: 'fill', source: 'parcels', minzoom: 14.5, paint: { 'fill-color': ['get', 'color'], 'fill-opacity': ['case', ['get', 'selected'], 0.45, 0.18] } });
    map.addLayer({ id: 'parcel-line', type: 'line', source: 'parcels', minzoom: 14.5, paint: { 'line-color': ['case', ['get', 'selected'], '#111', '#ffffff'], 'line-width': ['case', ['get', 'selected'], 2.5, 1] } });
    map.addLayer({ id: 'cluster-circles', type: 'circle', source: 'clusters', paint: { 'circle-color': '#1d4ed8', 'circle-opacity': 0.55, 'circle-radius': ['interpolate', ['linear'], ['get', 'count'], 1, 8, 100, 18, 2000, 34], 'circle-stroke-color': '#fff', 'circle-stroke-width': 1.5 } });
    map.addLayer({ id: 'prop-circles', type: 'circle', source: 'props', paint: {
      'circle-color': ['get', 'color'], 'circle-radius': ['interpolate', ['linear'], ['zoom'], 10, 3, 15, 6, 18, 9],
      'circle-stroke-color': ['case', ['get', 'focused'], '#111', ['get', 'selected'], '#111', '#fff'], 'circle-stroke-width': ['case', ['get', 'focused'], 3.5, ['get', 'selected'], 2.5, 1.2] } });
    map.addLayer({ id: 'draw-fill', type: 'fill', source: 'draw', paint: { 'fill-color': '#2563eb', 'fill-opacity': 0.12 } });
    map.addLayer({ id: 'draw-line', type: 'line', source: 'draw', paint: { 'line-color': '#2563eb', 'line-width': 2, 'line-dasharray': [2, 1] } });
    add3dBuildings();
    paint();
  }
  map.on('load', addLayers);
  map.on('style.load', () => { addLayers(); if (state.mode === 'tilt') addTerrain(); });
  map.on('moveend', debounce(search, 250));
  map.on('click', 'prop-circles', (e) => { const id = Number(e.features?.[0]?.properties?.id); if (id && !state.tool) toggleFromMap(id, e.originalEvent); });
  map.on('click', 'parcel-fill', (e) => { const id = Number(e.features?.[0]?.properties?.id); if (id && !state.tool && !map.queryRenderedFeatures(e.point, { layers: ['prop-circles'] }).length) toggleFromMap(id, e.originalEvent); });
  map.on('click', 'cluster-circles', (e) => map.easeTo({ center: e.lngLat, zoom: map.getZoom() + 2 }));
  for (const layer of ['prop-circles', 'parcel-fill', 'cluster-circles']) {
    map.on('mouseenter', layer, () => { if (!state.tool) map.getCanvas().style.cursor = 'pointer'; });
    map.on('mouseleave', layer, () => { if (!state.tool) map.getCanvas().style.cursor = ''; });
  }
  map.on('click', (e) => onToolClick([e.lngLat.lng, e.lngLat.lat]));

  function add3dBuildings() {
    if (map.getLayer('re-buildings')) return;
    const source = Object.entries(map.getStyle().sources || {}).find(([, s]: any) => s.type === 'vector')?.[0];
    if (!source) return;
    try {
      map.addLayer({ id: 're-buildings', type: 'fill-extrusion', source, 'source-layer': 'building', minzoom: 14, layout: { visibility: state.mode === 'tilt' ? 'visible' : 'none' },
        paint: { 'fill-extrusion-color': '#d6d3cd', 'fill-extrusion-height': ['coalesce', ['get', 'render_height'], 6], 'fill-extrusion-base': ['coalesce', ['get', 'render_min_height'], 0], 'fill-extrusion-opacity': 0.85 } }, 'parcel-fill');
    } catch { /* style without a building layer */ }
  }
  function addTerrain() {
    if (!keys.maptiler) return;
    if (!map.getSource('re-terrain')) map.addSource('re-terrain', { type: 'raster-dem', url: `https://api.maptiler.com/tiles/terrain-rgb-v2/tiles.json?key=${keys.maptiler}` });
    map.setTerrain({ source: 're-terrain', exaggeration: 1 });
  }

  // ── View modes ──
  document.querySelectorAll<HTMLButtonElement>('[data-re-mode]').forEach((b) => {
    const mode = b.dataset.reMode!;
    // Views that need a map key the workspace hasn't added are left out rather than shown greyed out.
    if (mode === 'satellite' && !keys.maptiler) b.hidden = true;
    if (mode === 'photo3d' && !keys.google_3d) b.hidden = true;
    b.addEventListener('click', () => setMode(mode));
  });
  function setMode(mode: string) {
    if (mode === 'photo3d') return openPhoto3d();
    closePhoto3d();
    const prev = state.mode;
    state.mode = mode;
    document.querySelectorAll('[data-re-mode]').forEach((x) => x.setAttribute('aria-pressed', String((x as HTMLElement).dataset.reMode === mode)));
    const wantStyle = mode === 'satellite' ? styles.satellite : styles.map;
    const prevStyle = prev === 'satellite' ? styles.satellite : styles.map;
    if (wantStyle !== prevStyle) map.setStyle(wantStyle as any);
    if (mode === 'tilt') {
      map.easeTo({ pitch: 60, bearing: map.getBearing() || -20, duration: 800 });
      if (map.isStyleLoaded()) addTerrain();
      if (map.getLayer('re-buildings')) map.setLayoutProperty('re-buildings', 'visibility', 'visible');
      if (!keys.maptiler) toast('Tilted view shows building shapes. Add a MapTiler key for terrain and aerial imagery.');
    } else {
      map.easeTo({ pitch: 0, bearing: 0, duration: 600 });
      if (map.getTerrain()) map.setTerrain(null);
      if (map.getLayer('re-buildings')) map.setLayoutProperty('re-buildings', 'visibility', 'none');
    }
  }

  // Photorealistic 3D with CesiumJS + Google Photorealistic 3D Tiles. Loaded only when asked for and licensed.
  let cesium: any = null;
  let viewer: any = null;
  async function openPhoto3d() {
    const el = $('[data-re-cesium]');
    try {
      if (!cesium) {
        toast('Loading the 3D globe…');
        (window as any).CESIUM_BASE_URL = 'https://cdn.jsdelivr.net/npm/cesium@1.124.0/Build/Cesium/';
        const link = document.createElement('link');
        link.rel = 'stylesheet'; link.href = (window as any).CESIUM_BASE_URL + 'Widgets/widgets.css';
        document.head.append(link);
        await new Promise((ok, fail) => { const s = document.createElement('script'); s.src = (window as any).CESIUM_BASE_URL + 'Cesium.js'; s.onload = ok; s.onerror = fail; document.head.append(s); });
        cesium = (window as any).Cesium;
      }
      el.hidden = false;
      document.querySelectorAll('[data-re-mode]').forEach((x) => x.setAttribute('aria-pressed', String((x as HTMLElement).dataset.reMode === 'photo3d')));
      if (!viewer) {
        cesium.GoogleMaps.defaultApiKey = keys.google_3d;
        viewer = new cesium.Viewer(el, { baseLayerPicker: false, geocoder: false, timeline: false, animation: false, homeButton: false, sceneModePicker: false, navigationHelpButton: false, fullscreenButton: false, globe: false, infoBox: false, selectionIndicator: false });
        viewer.scene.skyAtmosphere.show = true;
        const tileset = await cesium.createGooglePhotorealistic3DTileset();
        viewer.scene.primitives.add(tileset);
        const back = document.createElement('button');
        back.className = 'ws-btn is-sm re-cesium-back'; back.textContent = 'Back to map'; back.type = 'button';
        back.onclick = () => setMode(state.mode === 'photo3d' ? 'map' : state.mode);
        el.append(back);
        const handler = new cesium.ScreenSpaceEventHandler(viewer.scene.canvas);
        handler.setInputAction((m: any) => { const picked = viewer.scene.pick(m.position); const id = picked?.id?.properties?.reId?.getValue(); if (id) focus(Number(id), true); }, cesium.ScreenSpaceEventType.LEFT_CLICK);
      }
      viewer.entities.removeAll();
      for (const p of state.points.slice(0, 1500)) {
        viewer.entities.add({ position: cesium.Cartesian3.fromDegrees(p.lng, p.lat, 0), properties: { reId: p.id },
          point: { pixelSize: state.selected.has(p.id) || state.focused === p.id ? 14 : 9, color: cesium.Color.fromCssColorString(colorFor(p)), outlineColor: cesium.Color.WHITE, outlineWidth: 2, heightReference: cesium.HeightReference.CLAMP_TO_GROUND, disableDepthTestDistance: Number.POSITIVE_INFINITY } });
      }
      const c = map.getCenter();
      viewer.camera.flyTo({ destination: cesium.Cartesian3.fromDegrees(c.lng, c.lat - 0.004, 420), orientation: { heading: cesium.Math.toRadians(map.getBearing()), pitch: cesium.Math.toRadians(-35), roll: 0 }, duration: 1.2 });
    } catch (err) {
      el.hidden = true;
      toast('Photorealistic 3D could not load (key, coverage or network). The map still works.', true);
      console.error(err);
    }
  }
  function closePhoto3d() { const el = $('[data-re-cesium]'); if (!el.hidden && viewer) { const pos = viewer.camera.positionCartographic; map.jumpTo({ center: [cesium.Math.toDegrees(pos.longitude), cesium.Math.toDegrees(pos.latitude) + 0.004] }); } el.hidden = true; }

  // ── Search: one query feeds both map and list ──
  function params(extra: Record<string, string> = {}) {
    const fd = new FormData(filtersForm);
    const p = new URLSearchParams();
    fd.forEach((v, k) => { if (v !== '') p.append(k, String(v).replace(/[$,]/g, '')); });
    const q = ($('[data-re-search] input') as HTMLInputElement).value.trim();
    if (q) p.set('q', q);
    const b = map.getBounds();
    p.set('bbox', [b.getWest(), b.getSouth(), b.getEast(), b.getNorth()].map((n) => n.toFixed(6)).join(','));
    p.set('sort', ($('[data-re-sort]') as HTMLSelectElement).value);
    for (const [k, v] of Object.entries(extra)) p.set(k, v);
    const active = [...fd.entries()].filter(([k, v]) => v !== '' && k !== 'sample').length;
    $('[data-re-filter-count]').textContent = active ? `(${active})` : '';
    return p;
  }
  async function search() {
    state.abort?.abort();
    const ctrl = (state.abort = new AbortController());
    const rowsEl = $('[data-re-rows]');
    rowsEl.classList.add('is-loading');
    rowsEl.setAttribute('aria-busy', 'true');
    try {
      const res = await fetch(cfg.routes.search + '?' + params(), { headers: { Accept: 'application/json' }, signal: ctrl.signal, credentials: 'same-origin' });
      if (!res.ok) throw new Error(String(res.status));
      const data = await res.json();
      state.points = data.points;
      state.rows = data.rows;
      state.cursor = data.next_cursor;
      $('[data-re-count]').textContent = Number(data.count).toLocaleString();
      (map.getSource('clusters') as GeoJSONSource | undefined)?.setData({ type: 'FeatureCollection', features: data.clusters.map((c: any) => ({ type: 'Feature', geometry: { type: 'Point', coordinates: [c.lng, c.lat] }, properties: { count: c.count } })) });
      paint();
      renderRows(false);
      const emptyEl = $('[data-re-empty]');
      emptyEl.hidden = data.count > 0;
      emptyEl.innerHTML = data.count > 0 ? '' : (sampleOn() || cfg.hasReal ? 'No properties match here. Move the map or loosen the filters.' : 'Nothing saved in this area yet. Search an address to look it up.');
    } catch (e: any) {
      if (e.name !== 'AbortError') {
        toast('Could not load properties. Try again.', true);
        rowsEl.querySelectorAll('.re-row-skel').forEach((el) => el.remove());
      }
    } finally {
      // A newer search may still be running; only the latest one clears the loading state.
      if (state.abort === ctrl) {
        rowsEl.classList.remove('is-loading');
        rowsEl.removeAttribute('aria-busy');
      }
    }
  }
  async function loadRows() {
    const res = await fetch(cfg.routes.rows + '?' + params(state.cursor ? { cursor: state.cursor } : {}), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    const data = await res.json();
    state.rows = state.cursor ? state.rows.concat(data.rows) : data.rows;
    state.cursor = data.next_cursor;
    renderRows(true);
  }
  $('[data-re-more]').addEventListener('click', loadRows);
  // One-tap lists: a chip filters the map and list; "Save as a list" keeps every match (not just this view).
  const quickBox = $('[data-re-quick]');
  const quickNote = $('[data-re-quick-note]');
  const QUICK_HINT: Record<string, string> = {
    high_equity: 'Estimate: owned 10+ years and now worth 1.5x the purchase price. Loan balances aren\'t in the data.',
    pre_foreclosure: 'Only properties you marked or imported. Free sources don\'t publish pre-foreclosure notices.',
    tax_delinquent: 'Only properties you marked or imported (county lists).', probate: 'Only properties you marked or imported.',
    vacant: 'Only properties you marked or imported.', code_violation: 'Only properties you marked or imported.',
    foreclosure: 'Marked automatically when you pull Foreclosures from Realtor.com.',
    land_vacant: 'Vacant classes on the county roll (102, 202, 302, 402, 502). Bring a city in from Land tools.',
    land_out_of_state: 'Land whose owner gets mail outside the state, from the county roll.',
    land_delinquent: 'Land on a tax delinquent or forfeited list you imported.', land_inherited: 'Land on an estate or probate list you imported.',
    out_of_state: 'Marked automatically when a lot\'s owner mails outside the state.', inherited: 'Marked automatically for estate-list lots.',
  };
  const kindBox = document.querySelector<HTMLElement>('.re-kind');
  kindBox?.addEventListener('click', (e) => {
    const btn = (e.target as HTMLElement).closest<HTMLButtonElement>('[data-re-kind]');
    if (!btn) return;
    const land = btn.dataset.reKind === 'land';
    kindBox.querySelectorAll('[data-re-kind]').forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
    (filtersForm.elements.namedItem('land') as HTMLInputElement).value = land ? '1' : '';
    (document.querySelector('[data-re-land-filters]') as HTMLElement).hidden = !land;
    document.querySelectorAll<HTMLElement>('[data-re-land-only]').forEach((b) => { b.hidden = !land; });
    document.querySelectorAll<HTMLElement>('[data-re-quick] [data-quick]:not([data-re-land-only])').forEach((b) => { b.hidden = land; });
    const quick = filtersForm.elements.namedItem('quick') as HTMLInputElement;
    if (quick.value && (quick.value.startsWith('land_') !== land)) { quick.value = ''; quickBox?.querySelectorAll('[aria-pressed]').forEach((b) => b.setAttribute('aria-pressed', 'false')); if (quickNote) quickNote.hidden = true; }
    search();
  });
  {
    const qs = new URLSearchParams(location.search);
    if (qs.get('land')) setTimeout(() => {
      kindBox?.querySelector<HTMLButtonElement>('[data-re-kind="land"]')?.click();
      const quick = qs.get('quick');
      if (quick) quickBox?.querySelector<HTMLButtonElement>(`[data-quick="${CSS.escape(quick)}"]`)?.click();
    }, 0);
  }
  quickBox?.addEventListener('click', (e) => {
    const btn = (e.target as HTMLElement).closest<HTMLButtonElement>('[data-quick],[data-distress]');
    if (!btn) return;
    const on = btn.getAttribute('aria-pressed') !== 'true';
    quickBox.querySelectorAll('[aria-pressed]').forEach((b) => b.setAttribute('aria-pressed', 'false'));
    (filtersForm.elements.namedItem('quick') as HTMLInputElement).value = on && btn.dataset.quick ? btn.dataset.quick : '';
    (filtersForm.elements.namedItem('distress') as HTMLInputElement).value = on && btn.dataset.distress ? btn.dataset.distress : '';
    if (on) btn.setAttribute('aria-pressed', 'true');
    const key = btn.dataset.quick || btn.dataset.distress || '';
    quickNote.hidden = !on;
    quickNote.innerHTML = on ? `${esc(QUICK_HINT[key] || 'From the property records you\'ve pulled.')}${cfg.can.edit ? ' <button type="button" class="ws-btn is-sm" data-re-quick-save>Save all as a list</button>' : ''}` : '';
    search();
  });
  quickNote?.addEventListener('click', async (e) => {
    const btn = (e.target as HTMLElement).closest<HTMLButtonElement>('[data-re-quick-save]');
    if (!btn) return;
    btn.disabled = true;
    try {
      const p = Object.fromEntries(new FormData(filtersForm).entries());
      const d = await api('POST', cfg.routes.quickList, { filters: { ...p, type: new FormData(filtersForm).getAll('type[]'), listing: new FormData(filtersForm).getAll('listing[]') } });
      refreshListOptions(d.lists);
      toast(`Saved "${d.name}": ${Number(d.added).toLocaleString()} properties. Skip trace it or send it to a BlackSync campaign below the filters.`);
    } catch (err: any) { toast(err.message, true); }
    btn.disabled = false;
  });
  filtersForm.addEventListener('reset', () => { quickBox?.querySelectorAll('[aria-pressed]').forEach((b) => b.setAttribute('aria-pressed', 'false')); if (quickNote) quickNote.hidden = true; });
  filtersForm.addEventListener('change', debounce(search, 200));
  filtersForm.addEventListener('input', debounce(search, 500));
  filtersForm.addEventListener('reset', () => setTimeout(search, 0));
  $('[data-re-sort]').addEventListener('change', search);
  $('[data-re-metric]').addEventListener('change', (e) => { state.metric = (e.target as HTMLSelectElement).value; paint(); });

  $<HTMLFormElement>('[data-re-search]').addEventListener('submit', async (e) => {
    e.preventDefault();
    const q = ($('[data-re-search] input') as HTMLInputElement).value.trim();
    if (!q) return search();
    // Search what is already here first (anywhere, not just the current view).
    const p = params();
    p.delete('bbox');
    const data = await (await fetch(cfg.routes.rows + '?' + p, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })).json();
    const hit = data.rows.find((r: Row) => r.lat !== null);
    // Found here: clear the box so the list shows the area around it, not only exact text matches.
    if (hit) { ($('[data-re-search] input') as HTMLInputElement).value = ''; map.once('moveend', () => { search().then(() => focus(hit.id, false)); }); map.flyTo({ center: [hit.lng, hit.lat], zoom: 17 }); return; }
    if (/\d/.test(q) && q.length > 6 && cfg.can.edit) return lookup(q);
    toast('No saved property matches. Type a full street address, with city and state or ZIP, to look it up.');
  });

  // Free listing pulls from Realtor.com (HomeHarvest): for sale, pending, sold, expired / withdrawn.
  $('[data-re-listings]')?.addEventListener('click', async () => {
    const typed = ($('[data-re-search] input') as HTMLInputElement).value.trim();
    const f = await formDialog('Pull listings from Realtor.com', `<p class="re-muted-line">Free. Adds listings with their list price, value estimate, days on market and history to the map. No owner names. Foreclosures are bank-owned and auction homes listed for sale; pre-foreclosure notices aren't on Realtor.com.</p>
      <label>City, ZIP or neighborhood<input name="location" required minlength="2" maxlength="120" value="${esc(typed)}" placeholder="Austin, TX or 78731"></label>
      <label>Listings<select name="type"><option value="expired">Expired &amp; withdrawn</option><option value="for_sale" selected>For sale</option><option value="foreclosure">Foreclosures</option><option value="stale">Stale: 90+ days on market</option><option value="pending">Pending</option><option value="sold">Sold</option><option value="for_rent">For rent</option></select></label>
      <label>From the last<select name="days"><option value="7">7 days</option><option value="30" selected>30 days</option><option value="90">90 days</option><option value="180">6 months</option></select></label>
      <label>At most<select name="limit"><option>50</option><option selected>100</option><option>200</option></select></label>`, 'Pull listings');
    if (!f) return;
    toast('Pulling listings from Realtor.com…');
    try {
      const data = await api('POST', cfg.routes.listings, { location: f.get('location'), type: f.get('type'), days: Number(f.get('days')), limit: Number(f.get('limit')) });
      toast(data.message);
      if (!data.count) return;
      cfg.hasReal = true;
      if (sampleOn()) { (filtersForm.elements.namedItem('sample') as HTMLInputElement).checked = false; }
      ($('[data-re-search] input') as HTMLInputElement).value = '';
      if (data.center) { map.once('moveend', () => { search(); }); map.flyTo({ center: data.center, zoom: 12 }); } else search();
    } catch (e: any) { toast(e.message, true); }
  });

  async function lookup(address: string, confirmed = false, free = false): Promise<void> {
    try {
      const data = await api('POST', cfg.routes.lookup, { address, confirm: confirmed, free });
      if (data.needs_confirmation) {
        const f = await formDialog('Look up this address?', `<label class="re-choice"><input type="radio" name="via" value="rentcast" checked> <span><strong>RentCast</strong><br><small>${esc(data.message)}</small></span></label>
          <label class="re-choice"><input type="radio" name="via" value="free"> <span><strong>Free: US Census</strong><br><small>${esc(data.free_option || 'Address and county only.')}</small></span></label>`, 'Look up');
        if (!f) return;
        return f.get('via') === 'free' ? lookup(address, false, true) : lookup(address, true);
      }
      if (data.notice) toast(data.notice);
      const p = data.property;
      cfg.hasReal = true;
      if (sampleOn()) { (filtersForm.elements.namedItem('sample') as HTMLInputElement).checked = false; }
      // The address was found: clear the box so the map shows everything around it, not only exact text matches.
      ($('[data-re-search] input') as HTMLInputElement).value = '';
      state.focused = p.id;
      renderInspector(p);
      inspector.hidden = false;
      if (p.lat === null) { search(); return; }
      // Let the panel take its width first, so the map centres the house in the space that is left.
      requestAnimationFrame(() => {
        map.resize();
        map.once('moveend', () => { map.resize(); map.jumpTo({ center: [p.lng, p.lat] }); search().then(() => focus(p.id, false)); });
        map.flyTo({ center: [p.lng, p.lat], zoom: 17.5 });
      });
    } catch (e: any) { toast(e.message, true); }
  }

  // ── Painting ──
  function colorFor(p: Point): string {
    switch (state.metric) {
      case 'listing': return ({ active: '#16a34a', pending: '#ca8a04', sold: '#6b7280', withdrawn: '#dc2626', expired: '#dc2626', canceled: '#dc2626', off_market: '#9333ea' } as any)[p.listing ?? ''] || '#94a3b8';
      case 'saved': return p.saved ? '#2563eb' : '#94a3b8';
      case 'held': return p.years_held === null ? '#94a3b8' : p.years_held >= 15 ? '#7c2d12' : p.years_held >= 10 ? '#c2410c' : p.years_held >= 5 ? '#f59e0b' : '#fde68a';
      default: return p.band === 'high' ? '#dc2626' : p.band === 'medium' ? '#f59e0b' : '#64748b';
    }
  }
  const legends: Record<string, [string, string][]> = {
    band: [['#dc2626', 'High score'], ['#f59e0b', 'Medium'], ['#64748b', 'Low']],
    listing: [['#16a34a', 'Active'], ['#ca8a04', 'Pending'], ['#6b7280', 'Sold'], ['#dc2626', 'Expired / withdrawn'], ['#9333ea', 'Off market'], ['#94a3b8', 'Unknown / not listed']],
    saved: [['#2563eb', 'Saved in CRM'], ['#94a3b8', 'Not saved']],
    held: [['#7c2d12', '15+ years'], ['#c2410c', '10–15'], ['#f59e0b', '5–10'], ['#fde68a', 'Under 5'], ['#94a3b8', 'Unknown']],
  };
  function paint() {
    if (!map.getSource('props')) return;
    const feats = state.points.map((p) => ({ type: 'Feature' as const, geometry: { type: 'Point' as const, coordinates: [p.lng, p.lat] }, properties: { id: p.id, color: colorFor(p), selected: state.selected.has(p.id), focused: state.focused === p.id } }));
    (map.getSource('props') as GeoJSONSource).setData({ type: 'FeatureCollection', features: feats });
    (map.getSource('parcels') as GeoJSONSource).setData({ type: 'FeatureCollection', features: state.points.filter((p) => p.boundary).map((p) => ({ type: 'Feature' as const, geometry: p.boundary, properties: { id: p.id, color: colorFor(p), selected: state.selected.has(p.id) || state.focused === p.id } })) });
    $('[data-re-legend-items]').innerHTML = legends[state.metric].map(([c, l]) => `<span><i style="background:${c}"></i>${l}</span>`).join('') + (state.metric === 'band' ? '<small>From property facts and your buy box. Not a prediction that anyone will sell.</small>' : '');
    updateSelectionBar();
  }

  function renderRows(append: boolean) {
    const list = $('[data-re-rows]');
    const html = state.rows.map((r) => `<li data-id="${r.id}" class="${state.focused === r.id ? 'is-focused' : ''}">
      <label class="re-row-check" title="Select"><input type="checkbox" ${state.selected.has(r.id) ? 'checked' : ''} data-select="${r.id}" aria-label="Select ${esc(r.address)}"></label>
      <button type="button" class="re-row-main" data-focus="${r.id}">
        <strong>${esc(r.address)}${r.sample ? ' <em class="re-badge is-sample">Sample</em>' : ''}${r.saved ? ' <em class="re-badge is-crm">CRM</em>' : ''}${cfg.wholesaling && r.motivation ? ` <em class="re-badge is-motivated" title="Seller motivation">Motivation ${r.motivation}</em>` : ''}${cfg.wholesaling && (r.list_count || 0) >= cfg.wholesaling.stacked ? ` <em class="re-badge is-stacked" title="On ${r.list_count} lists">Stacked ×${r.list_count}</em>` : ''}</strong>
        <span>${r.type === 'Land' ? [r.land_use ? r.land_use[0].toUpperCase() + r.land_use.slice(1) + ' land' : 'Land', r.acres ? r.acres + ' ac' : null].filter(Boolean).map(esc).join(' · ') : [r.type, r.beds !== null ? r.beds + ' bd' : null, r.baths !== null ? r.baths + ' ba' : null, r.sqft ? num(r.sqft) + ' sq ft' : null].filter(Boolean).map(esc).join(' · ') || 'Address only'}</span>
        <span>${r.value !== null ? `${money(r.value)} <small>${r.value_kind === 'asking' ? 'asking' : 'estimate'}</small>` : '<small>No value</small>'}${r.last_sale_date ? ` · sold ${esc(r.last_sale_date.slice(0, 4))}` : ''}${r.listing ? ` · ${esc(r.listing.replace('_', ' '))}` : ''}</span>
      </button>
      <span class="re-score is-${r.band}" title="Opportunity score">${r.score}</span></li>`).join('');
    list.innerHTML = html || '<li class="re-rows-empty">No properties in view.</li>';
    $('[data-re-more]').hidden = !state.cursor;
    if (!append) list.scrollTop = 0;
  }
  $('[data-re-rows]').addEventListener('click', (e) => {
    const t = e.target as HTMLElement;
    const sel = t.closest<HTMLInputElement>('[data-select]');
    if (sel) { sel.checked ? state.selected.add(+sel.dataset.select!) : state.selected.delete(+sel.dataset.select!); paint(); return; }
    const f = t.closest<HTMLElement>('[data-focus]');
    if (f) focus(+f.dataset.focus!, true);
  });

  function toggleFromMap(id: number, ev: MouseEvent) {
    if (ev.shiftKey || ev.metaKey || ev.ctrlKey) { state.selected.has(id) ? state.selected.delete(id) : state.selected.add(id); paint(); renderRows(true); return; }
    focus(id, false);
  }

  // ── Inspector ──
  const inspector = $('[data-re-inspector]');
  async function focus(id: number, fly: boolean) {
    state.focused = id;
    paint();
    renderRows(true);
    $(`[data-re-rows] li[data-id="${id}"]`)?.scrollIntoView({ block: 'nearest' });
    inspector.hidden = false;
    inspector.innerHTML = '<p class="re-loading">Loading property…</p>';
    try {
      const p = await api('GET', url('show', { id }));
      if (fly && p.lat !== null) map.flyTo({ center: [p.lng, p.lat], zoom: Math.max(map.getZoom(), 17) });
      renderInspector(p);
      if (!p.sample) loadBenchmark(p.id);
    } catch (e: any) { inspector.innerHTML = `<p class="re-error">${esc(e.message)}</p>`; }
  }

  async function loadBenchmark(id: number) {
    const box = inspector.querySelector<HTMLElement>('[data-re-bench]');
    if (!box || !cfg.routes.rent_benchmark) return;
    try {
      const r = await api('GET', url('rent_benchmark', { id }));
      if (state.focused !== id) return;
      if (!r.configured && !cfg.can.settings) { box.hidden = true; return; }
      if (!r.configured) { box.innerHTML = `<h3>Area rent benchmark</h3><p class="re-missing">${esc(r.message)}${cfg.can.settings ? ` <a href="${cfg.routes.settings}">Add it</a>` : ''}</p>`; box.hidden = false; return; }
      const b = r.benchmark;
      if (!b) { box.innerHTML = `<h3>Area rent benchmark</h3><p class="re-missing">${esc(r.message || 'Not available.')}</p>`; box.hidden = false; return; }
      const sizes = ['Studio', '1 bd', '2 bd', '3 bd', '4 bd'];
      box.innerHTML = `<h3>Area rent benchmark <em class="re-kind is-observed" title="HUD">HUD</em></h3>
        ${b.for_beds ? `<p><strong>${money(b.for_beds)}</strong> / month for ${b.beds === 0 ? 'a studio' : b.beds + ' bedrooms'}</p>` : ''}
        <table class="re-facts"><tr>${Object.keys(b.rents).map((k) => `<th${Number(k) === b.beds ? ' style="font-weight:700"' : ''}>${sizes[Number(k)]}</th>`).join('')}</tr><tr>${Object.entries(b.rents).map(([k, v]) => `<td${Number(k) === b.beds ? ' style="font-weight:700"' : ''}>${money(v as number)}</td>`).join('')}</tr></table>
        <p><small>${esc(b.note)}</small></p>`;
      box.hidden = false;
    } catch { /* benchmark is optional */ }
  }

  function fact(p: any, key: string) { return p.facts.find((f: any) => f.key === key) || { value: null, kind: 'missing' }; }
  function kindBadge(f: any) {
    const label = f.kind === 'missing' ? 'Unknown' : f.kind === 'estimated' ? 'Estimate' : 'Reported';
    const src = f.source ? `${f.source === 'demo' ? 'sample' : f.source}${f.as_of ? ' · ' + f.as_of : ''}` : '';
    return `<em class="re-kind is-${f.kind}" title="${esc(src)}">${label}</em>`;
  }
  function factValue(f: any) {
    const v = f.value;
    if (v === null || v === undefined) return '<span class="re-missing">Unknown</span>';
    if (Array.isArray(v)) return esc(v.join(', '));
    if (typeof v === 'object') return esc(v.formattedAddress || Object.values(v).join(', '));
    if (typeof v === 'boolean' || f.key === 'owner_occupied') return v ? 'Yes' : 'No';
    if (/price|value|rent/.test(f.key)) return money(v);
    if (['sqft', 'lot_sqft'].includes(f.key)) return num(v);
    return esc(v);
  }

  // ── Land: facts, per-acre price and offer, pipeline, neighbors ──
  let landProperty: any = null;
  const USE_LABEL: Record<string, string> = { agricultural: 'Agricultural', commercial: 'Commercial', industrial: 'Industrial', residential: 'Residential', timber: 'Timber' };
  function landPriced(l: any) {
    const pr = l.priced;
    if (!pr || !pr.market_value) return '<p class="re-muted-line" data-land-out>Not priced yet. Price it from sold land nearby in the same acreage band.</p>';
    return `<div class="re-offer-grid" data-land-out><div><small>Market value</small><b>${money(pr.market_value)}</b></div><div><small>${pr.per_acre ? 'Median $/acre' : 'Basis'}</small><b>${pr.per_acre ? money(pr.per_acre) : 'SEV × 2'}</b></div><div><small>Open at ${esc(String(pr.offer_pct ?? l.pct))}%</small><b>${money(pr.offer)}</b></div></div>
      <p class="re-muted-line">From ${esc(pr.priced_from || '')}${pr.priced_on ? ' · ' + esc(pr.priced_on) : ''}.</p>`;
  }
  function landSection(p: any) {
    const l = p.land;
    landProperty = p;
    const yes = (v: any) => v === true ? 'Yes' : v === false ? 'No' : '<span class="re-missing">Unknown</span>';
    const rows: [string, string][] = [
      ['Land use', l.use ? esc(USE_LABEL[l.use] || l.use) : '<span class="re-missing">—</span>'],
      ['Acres', l.acres !== null && l.acres !== undefined ? esc(String(l.acres)) : '<span class="re-missing">—</span>'],
      ['Frontage', l.frontage_ft ? `${num(l.frontage_ft)} ft` : '<span class="re-missing">—</span>'],
      ['Land value (county)', l.land_value ? money(l.land_value) : '<span class="re-missing">—</span>'],
      ['Assessed (SEV)', l.sev ? `${money(l.sev)} <small>× 2 = ${money(l.floor)} floor</small>` : '<span class="re-missing">—</span>'],
      ['Out-of-state owner', yes(l.out_of_state) + (l.owner_state ? ` <small>(${esc(l.owner_state)})</small>` : '')],
      ['Years owned', l.years_owned !== null ? esc(String(l.years_owned)) : '<span class="re-missing">—</span>'],
      ['Tax delinquent', l.delinquent ? `Yes <small>(${esc(l.delinquent.list || '')}${l.delinquent.since ? ', unpaid since ' + esc(l.delinquent.since) : ''}${l.delinquent.amount ? ', ' + money(l.delinquent.amount) : ', amount not on the list'})</small>` : 'Not on a list'],
    ];
    return `<section class="re-sec re-land" data-land>
      <h3>Land <em class="re-badge is-land">Vacant lot</em></h3>
      <table class="re-facts">${rows.map(([k, v]) => `<tr><th>${k}</th><td>${v}</td></tr>`).join('')}</table>
      ${l.routes ? `<h4>Price and offer</h4>
        <div class="re-land-price">${landPriced(l)}</div>
        <div class="re-land-row"><label>Offer at <input type="number" min="1" max="100" value="${esc(String(l.pct))}" data-land-pct>%</label>
          <label>Within <select data-land-radius><option value="2">2 mi</option><option value="5" selected>5 mi</option><option value="10">10 mi</option><option value="25">25 mi</option></select></label>
          <button type="button" class="ws-btn is-sm" data-land-act="price">${l.priced ? 'Price again' : 'Price it'}</button></div>
        <div data-land-comps></div>
        <div class="re-actions">
          ${cfg.can.edit ? `<button type="button" class="ws-btn is-primary is-sm" data-land-act="pipeline">${p.crm.opportunity_id ? 'Open the deal' : '+ Add to Wholesaling (land)'}</button>` : ''}
          ${cfg.can.owners ? '<button type="button" class="ws-btn is-sm" data-land-act="neighbors">Neighbors who might buy</button>' : ''}
        </div>
        <div data-land-neighbors></div>
        <p class="re-muted-line">Mail first: a blind-offer letter goes to the owner's mailing address (Land tools, Letters CSV). AI calls go only to owners who opted in.</p>` : '<p class="re-muted-line">Turn on wholesaling to price lots and add them to a pipeline.</p>'}
    </section>`;
  }
  inspector.addEventListener('click', async (e) => {
    const btn = (e.target as HTMLElement).closest<HTMLButtonElement>('[data-land-act]');
    if (!btn || !landProperty?.land?.routes) return;
    const p = landProperty, l = p.land, box = inspector.querySelector('[data-land]') as HTMLElement;
    const act = btn.dataset.landAct;
    btn.disabled = true;
    try {
      if (act === 'price') {
        const pct = (box.querySelector('[data-land-pct]') as HTMLInputElement).value || '25';
        const radius = (box.querySelector('[data-land-radius]') as HTMLSelectElement).value;
        btn.textContent = 'Pricing…';
        const d = await api('GET', `${l.routes.price}?pct=${encodeURIComponent(pct)}&radius=${encodeURIComponent(radius)}`);
        l.priced = { market_value: d.market_value, per_acre: d.per_acre, offer: d.offer, offer_pct: d.pct, priced_from: d.from, priced_on: new Date().toISOString().slice(0, 10) };
        (box.querySelector('.re-land-price') as HTMLElement).innerHTML = landPriced(l);
        (box.querySelector('[data-land-comps]') as HTMLElement).innerHTML = d.comps.length
          ? `<table class="re-comps"><thead><tr><th>Sold lot</th><th>Acres</th><th>Price</th><th>$/acre</th><th>Sold</th></tr></thead><tbody>${d.comps.slice(0, 12).map((c: any) => `<tr class="${c.in_band ? '' : 'is-off'}"><td>${esc(c.address)}${c.city ? ', ' + esc(c.city) : ''}</td><td>${esc(String(c.acres))}</td><td>${money(c.sold_price)}</td><td>${money(c.per_acre)}</td><td>${esc(c.sold_date || '')}</td></tr>`).join('')}</tbody></table>
             <p class="re-muted-line">${d.used} in the ${esc(d.band)} band count; greyed ones are other sizes.</p>${d.warning ? `<p class="re-warn">${esc(d.warning)}</p>` : ''}`
          : `<p class="re-muted-line">No sold land found within ${esc(radius)} miles in the last 2 years${d.floor ? '; using twice the assessed value' : ''}. Try a wider radius.</p>`;
        btn.textContent = 'Price again';
      } else if (act === 'pipeline') {
        if (p.crm.opportunity_url && p.crm.opportunity_id) { location.href = p.crm.opportunity_url; return; }
        const d = await api('POST', l.routes.pipeline, { offer: l.priced?.offer ?? null });
        p.crm.opportunity_id = d.deal_id; p.crm.opportunity_url = d.deal_url; p.crm.saved = true;
        btn.textContent = 'Open the deal';
        toast(d.message);
      } else if (act === 'neighbors') {
        btn.textContent = 'Reading the county roll…';
        const d = await api('GET', l.routes.neighbors);
        (box.querySelector('[data-land-neighbors]') as HTMLElement).innerHTML = d.neighbors.length
          ? `<table class="re-comps"><thead><tr><th>Next door</th><th>Owner</th><th>Mailing</th></tr></thead><tbody>${d.neighbors.map((n: any) => `<tr><td>${esc(n.address)}${n.vacant ? ' <em class="re-badge is-land">Lot</em>' : ''}</td><td>${esc(n.owner)}</td><td><small>${esc(n.mailing || '—')}</small></td></tr>`).join('')}</tbody></table>`
          : '<p class="re-muted-line">No neighbors found on the same street in the county roll.</p>';
        btn.textContent = 'Neighbors who might buy';
      }
    } catch (err: any) { toast(err.message, true); btn.textContent = act === 'price' ? 'Price it' : btn.textContent; }
    btn.disabled = false;
  });

  function renderInspector(p: any) {
    const ev = fact(p, 'est_value'), lo = fact(p, 'est_value_low'), hi = fact(p, 'est_value_high');
    const score = p.score;
    const sale = fact(p, 'last_sale_price');
    const crm = p.crm;
    const ownerName = (fact(p, 'owner_names').value || [])[0] || '';
    const comps = p.comps;
    const known = p.facts.filter((f: any) => f.value !== null && f.value !== undefined && !(Array.isArray(f.value) && !f.value.length));
    const detailKeys = ['est_value', 'last_sale_price', 'last_sale_date', 'beds', 'baths', 'sqft', 'year_built', 'property_type', 'owner_names', 'rent_estimate'];
    const hasDetails = p.sample || known.some((f: any) => detailKeys.includes(f.key));
    const county = fact(p, 'county').value;
    const rentcastOn = providers.rentcast?.configured || providers.homeharvest?.configured;
    const fetchedAt = p.refreshed_at ? new Date(String(p.refreshed_at).replace(' ', 'T')).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' }) : '';
    const sourceLine = p.sample ? 'Sample data' : p.source === 'census' ? `Address verified${county ? ' · ' + esc(county) : ''}` : `Property records${fetchedAt ? ' · updated ' + esc(fetchedAt) : ''}`;
    const getDetails = !p.sample && cfg.can.edit && rentcastOn
      ? `<button type="button" class="ws-btn is-primary is-sm" data-act="refresh">Get property details</button><small>${providers.homeharvest?.configured ? 'Free from Realtor.com: value estimate, facts, listing and sale history.' : 'Uses 1 lookup from your monthly allowance.'}</small>`
      : cfg.can.settings ? `<a class="ws-btn is-primary is-sm" href="${cfg.routes.settings}">Turn on property data</a><small>Connect a property records provider once; everyone on your team gets values, owners and sales.</small>`
      : '<small>Property details are not turned on for this workspace yet. Ask an admin to turn them on.</small>';
    const metric = (label: string, f: any, sub: string) => `<div><span>${label}</span><strong>${f.value !== null && f.value !== undefined ? money(f.value) : '<span class="re-missing">—</span>'}</strong><small>${sub}</small></div>`;
    inspector.innerHTML = `
      <header class="re-insp-head">
        <div><h2>${esc(p.address)}</h2>
          <p class="re-insp-sub">${p.sample ? '<em class="re-badge is-sample">Sample</em>' : ''}${crm.saved ? '<em class="re-badge is-crm">In CRM</em>' : ''}<small>${sourceLine}</small></p></div>
        <button type="button" class="cw-icon-button" data-close aria-label="Close">✕</button>
      </header>
      ${hasDetails ? `<div class="re-metrics">
        ${metric('Estimated value', ev, lo.value ? money(lo.value) + ' – ' + money(hi.value) : (ev.kind === 'estimated' ? 'Estimate' : 'No range'))}
        ${metric('Last sale', sale, fact(p, 'last_sale_date').value ? esc(fact(p, 'last_sale_date').value) + ` · ${p.history.years_owned} yrs ago` : 'Date unknown')}
        ${metric('Rent estimate', fact(p, 'rent_estimate'), 'per month')}
        <div><span>Opportunity</span><strong class="re-band is-${score.band}">${score.score}</strong><small>${score.band === 'high' ? 'High' : score.band === 'medium' ? 'Medium' : 'Low'} · ${Math.round(score.completeness * 100)}% of facts known</small></div>
      </div>` : `<section class="re-details-cta">
        <div class="re-details-icon" aria-hidden="true">⌂</div>
        <div><strong>Only the address is on file</strong>
        <p>Value, last sale, owner, beds and baths, and rent estimate come from property records.</p>
        <div class="re-details-act">${getDetails}</div></div>
      </section>`}
      <div class="re-actions">
        ${cfg.can.edit ? `<button type="button" class="ws-btn ${hasDetails ? 'is-primary' : ''} is-sm" data-act="crm">${crm.saved ? 'Open in CRM' : 'Save to CRM'}</button>
        <a class="ws-btn is-sm" href="${url('analyze', { id: p.id })}">Analyze deal</a>
        <button type="button" class="ws-btn is-sm" data-act="list">Add to list</button>
        <button type="button" class="ws-btn is-sm" data-act="task">Task</button>
        ${hasDetails ? '<button type="button" class="ws-btn is-sm" data-act="summary">AI summary</button>' : ''}
        ${hasDetails && !p.sample && rentcastOn ? '<button type="button" class="ws-btn is-ghost is-sm" data-act="refresh" title="Pull the latest property records">Refresh</button>' : ''}` : `<a class="ws-btn is-sm" href="${url('analyze', { id: p.id })}">Deal analysis</a>`}
      </div>
      ${hasDetails && score.reasons.length ? `<details class="re-score-box is-${score.band}"><summary>Why the opportunity score is ${score.score}</summary>
        <ul>${score.reasons.map((r: any) => `<li class="${r.points < 0 ? 'is-neg' : ''}">${r.points > 0 ? '+' : ''}${r.points} ${esc(r.text)}</li>`).join('')}</ul>
        ${score.unknowns.length ? `<p>Not known yet: ${score.unknowns.map(esc).join(', ')}</p>` : ''}<p><small>${esc(score.note)}</small></p></details>` : ''}
      ${cfg.wholesaling && p.motivation ? `<section class="re-sec"><h3>Seller motivation <strong class="re-band ${p.motivation.score >= 40 ? 'is-high' : p.motivation.score >= 15 ? 'is-medium' : 'is-low'}">${p.motivation.score}</strong></h3>
        ${p.motivation.reasons.length ? `<ul class="re-motivation">${p.motivation.reasons.map((r: any) => `<li>+${r.points} ${esc(r.text)}</li>`).join('')}</ul>` : '<p class="re-muted-line">No distress markers yet. Tick what you know; lists it is on count too (3 or more lists = stacked).</p>'}
        ${cfg.can.edit ? `<div class="re-distress">${cfg.wholesaling.markers.map((m: any) => `<label class="${p.motivation.markers.includes(m.key) ? 'is-on' : ''}"><input type="checkbox" data-distress="${m.key}" ${p.motivation.markers.includes(m.key) ? 'checked' : ''}>${esc(m.label)}</label>`).join('')}</div>` : ''}</section>` : ''}
      ${p.land ? landSection(p) : ''}
      ${p.offer && !p.land ? `<section class="re-sec re-offer"><h3>Offer</h3>
        <div class="re-offer-grid"><div><small>ARV</small><b>${money(p.offer.arv)}</b></div><div><small>Max offer (70%)</small><b>${money(p.offer.max_offer)}</b></div><div><small>Open at</small><b>${money(p.offer.opening_offer)}</b></div></div>
        <p class="re-muted-line">${esc(p.offer.arv_basis)}. ${esc(p.offer.note)}</p></section>` : ''}
      ${cfg.can.owners && !p.sample ? `<section class="re-sec re-skip" data-re-skip><h3>Owner phone & email</h3>
        <p class="re-muted-line">Checks what you already have first (free). A paid DataSkip lookup only runs if you choose it.</p>
        <button type="button" class="ws-btn is-sm" data-skip-free>Find owner phone</button><div data-skip-out></div></section>` : ''}
      <div data-panel></div>
      ${crm.saved ? `<section class="re-sec"><h3>In the CRM</h3><p>${crm.company_url ? `<a href="${crm.company_url}">Lead</a>` : ''}${crm.contact ? ` · Contact: ${esc(crm.contact)}` : ''}${crm.opportunity_url ? ` · <a href="${crm.opportunity_url}">Opportunity</a>` : ''}</p>
        <p>Call consent: ${crm.consent && crm.consent.status === 'active' ? `recorded (${esc(crm.consent.scope === 'calls_ai_voice' ? 'calls incl. AI voice' : 'calls')}, ${esc(crm.consent.source)}, ${esc(crm.consent.obtained_at)})` : 'none recorded'} ${cfg.can.edit ? '<button type="button" class="ws-btn is-ghost is-sm" data-act="consent">Update</button>' : ''}</p></section>` : ''}
      <section class="re-sec"><h3>Property facts</h3><table class="re-facts">${known.filter((f: any) => !['est_value', 'est_value_low', 'est_value_high', 'rent_estimate', 'last_sale_price', 'last_sale_date'].includes(f.key)).map((f: any) => `<tr><th>${esc(f.label)}</th><td>${factValue(f)} ${f.value !== null ? kindBadge(f) : ''}${f.conflicts?.length ? `<div class="re-conflict">Other source: ${f.conflicts.map((c: any) => esc(c.source) + ' says ' + esc(typeof c.value === 'object' ? JSON.stringify(c.value) : c.value)).join('; ')}</div>` : ''}</td></tr>`).join('')}</table>
        ${hasDetails && p.facts.length > known.length ? `<p class="re-muted-line">${p.facts.length - known.length} more facts not reported for this property.</p>` : ''}
        ${p.county_search ? `<p><a href="${esc(p.county_search)}" target="_blank" rel="noopener noreferrer">Open the county assessor record ↗</a></p>` : ''}</section>
      <section class="re-sec" data-re-bench hidden></section>
      ${hasDetails ? `<section class="re-sec"><h3>Ownership & sale history</h3>
        <p class="re-hist-sum">${p.history.recorded_sales} recorded sale${p.history.recorded_sales === 1 ? '' : 's'} with a price (${p.history.arms_length_sales} reported arm's-length) · ${p.history.transfers} transfer${p.history.transfers === 1 ? '' : 's'} without a sale price</p>
        <ol class="re-timeline">${p.history.events.map((e: any) => `<li class="is-${esc(e.kind)}"><time>${esc(e.date ?? 'Date unknown')}</time><strong>${esc(({ sale: 'Sale', transfer: 'Transfer (not a sale)', assessment: 'Tax assessment', listed: 'Listed', listing_update: 'Listing update', mortgage: 'Mortgage recorded (original amount)' } as any)[e.kind] || e.kind)}</strong> ${e.price !== null ? money(e.price) : '<span class="re-missing">no price reported</span>'}${e.arms_length === true ? ' <small>arm\'s-length</small>' : ''} <small>${esc(e.source === 'demo' ? 'sample' : e.source)}${e.document_ref ? ' · ' + esc(e.document_ref) : ''}</small></li>`).join('') || '<li>No recorded history yet.</li>'}</ol>
        <p><small>${esc(p.history.note)}</small></p></section>
      <section class="re-sec"><h3>Comparables</h3>${comps.items.length ? `<p>${comps.summary.count} used · median ${money(comps.summary.median_ppsf)}/sq ft${comps.summary.implied_value ? ' · implies about ' + money(comps.summary.implied_value) : ''}${comps.summary.from ? ` · ${esc(comps.summary.from)} to ${esc(comps.summary.to)}` : ''}</p>
        ${comps.items.some((c: any) => c.basis === 'listing') ? '<p class="re-warn">Some comparables are listings, so their prices are asking prices, not sale prices.</p>' : ''}
        <table class="re-comps"><thead><tr><th></th><th>Address</th><th>Price</th><th>$/sq ft</th><th>Beds/Baths</th><th>Date</th><th>Mi</th></tr></thead><tbody>${comps.items.map((c: any) => `<tr class="${c.excluded ? 'is-excluded' : ''}"><td>${cfg.can.edit ? `<input type="checkbox" ${c.excluded ? '' : 'checked'} data-comp="${c.id}" aria-label="Use this comparable">` : ''}</td><td>${esc(c.address)}<small>${c.basis === 'listing' ? 'asking' : 'sold'}</small></td><td>${money(c.price)}</td><td>${money(c.ppsf)}</td><td>${c.beds ?? '—'}/${c.baths ?? '—'}</td><td>${esc(c.date ?? '—')}</td><td>${c.distance_mi ?? '—'}</td></tr>`).join('')}</tbody></table><p><small>${esc(comps.summary.method)}</small></p>` : '<p class="re-missing">No comparables reported for this property.</p>'}</section>` : ''}
      ${p.lists.length ? `<section class="re-sec"><h3>Lists</h3><p>${p.lists.map((l: any) => esc(l.name)).join(', ')}</p></section>` : ''}`;

    inspector.querySelector('[data-close]')!.addEventListener('click', () => { inspector.hidden = true; state.focused = null; paint(); renderRows(true); });
    inspector.querySelectorAll<HTMLInputElement>('[data-distress]').forEach((cb) => cb.addEventListener('change', async () => {
      try { await api('POST', cfg.wholesaling.mark, { ids: [p.id], marker: cb.dataset.distress, on: cb.checked }); focus(p.id, false); search(); } catch (e: any) { toast(e.message, true); cb.checked = !cb.checked; }
    }));
    inspector.querySelectorAll<HTMLInputElement>('[data-comp]').forEach((cb) => cb.addEventListener('change', async () => { await api('POST', url('comp', { id: p.id, comp: cb.dataset.comp! })); focus(p.id, false); }));
    const panel = inspector.querySelector<HTMLElement>('[data-panel]')!;
    inspector.querySelectorAll<HTMLElement>('[data-act]').forEach((b) => b.addEventListener('click', () => action(b.dataset.act!, p, panel, ownerName)));
    const skip = inspector.querySelector<HTMLElement>('[data-re-skip]');
    if (skip) wireSkip(skip, p);
  }

  function skipHtml(r: any) {
    if (!r || !r.found) return '<p class="re-muted-line">No phone or email found.</p>';
    const phones = (r.phones || []).map((ph: any) => `<li class="${ph.dnc ? 'is-dnc' : ''}"><a href="tel:${esc(ph.number)}">${esc(String(ph.number).replace(/^\+1(\d{3})(\d{3})(\d{4})$/, '($1) $2-$3').replace(/^(\d{3})(\d{3})(\d{4})$/, '($1) $2-$3'))}</a> <small>${ph.type === 'landline' ? 'Landline' : 'Mobile'}</small>${ph.dnc ? ' <strong class="re-dnc" title="On the Do Not Call registry">Do not call</strong>' : ''}</li>`).join('');
    const mail = r.mailing && r.mailing.address ? `<p><small>Mailing address: ${esc([r.mailing.address, r.mailing.city, r.mailing.state, r.mailing.zip].filter(Boolean).join(', '))}</small></p>` : '';
    return `<div class="re-skip-res"><p><strong>${esc(r.owner_name || 'Owner')}</strong> <span class="re-src">${esc(r.source_label)}</span></p>
      ${phones ? `<ul class="re-phones">${phones}</ul>` : '<p class="re-muted-line">No phone numbers.</p>'}
      ${(r.emails || []).length ? `<p>${r.emails.map((e: string) => `<a href="mailto:${esc(e)}">${esc(e)}</a>`).join(' · ')}</p>` : ''}${mail}</div>`;
  }
  function wireSkip(box: HTMLElement, p: any) {
    const out = box.querySelector<HTMLElement>('[data-skip-out]')!;
    const paidForm = (avail: boolean, had: boolean) => avail && cfg.can.edit ? `<form class="re-form re-skip-paid" data-skip-paid>
        <p><small>${had ? 'Want more numbers?' : 'Nothing on file.'} DataSkip costs 4¢ if it finds the owner; misses are free. Enter the passcode to run it.</small></p>
        <div class="re-pair"><label>Passcode<input name="passcode" type="password" inputmode="numeric" autocomplete="off" required></label><button class="ws-btn is-primary is-sm">Skip trace (4¢)</button></div></form>` : '';
    const wirePaid = () => out.querySelector<HTMLFormElement>('[data-skip-paid]')?.addEventListener('submit', async (e) => {
      e.preventDefault(); const f = e.target as HTMLFormElement; const btn = f.querySelector('button')!; btn.disabled = true; btn.textContent = 'Looking up…';
      try {
        const d = await api('POST', url('skip', { id: p.id }), { paid: true, passcode: new FormData(f).get('passcode') });
        out.innerHTML = skipHtml(d.result) + (p.crm.person_id && d.result.found ? '<p class="re-muted-line">Added to the CRM contact. Do-not-call numbers are marked.</p>' : '');
        toast(d.result.found ? 'Owner found.' : 'No match. Nothing was charged.');
      } catch (err: any) { toast(err.message, true); btn.disabled = false; btn.textContent = 'Skip trace (4¢)'; }
    });
    box.querySelector('[data-skip-free]')!.addEventListener('click', async (ev) => {
      const b = ev.currentTarget as HTMLButtonElement; b.disabled = true;
      try {
        const d = await api('POST', url('skip', { id: p.id }), {});
        b.hidden = true;
        out.innerHTML = (d.result ? skipHtml(d.result) : '') + paidForm(d.paid_available, !!d.result); wirePaid();
        if (!d.result && !d.paid_available) out.innerHTML = '<p class="re-muted-line">Nothing on file, and paid skip tracing isn\'t set up here.</p>';
      } catch (err: any) { toast(err.message, true); b.disabled = false; }
    });
  }

  async function action(act: string, p: any, panel: HTMLElement, ownerName: string) {
    if (act === 'crm') {
      if (p.crm.saved && p.crm.opportunity_id) { location.href = p.crm.opportunity_url || p.crm.company_url; return; }
      panel.innerHTML = `<form class="re-form" data-form><h3>Save to CRM</h3><p><small>Creates a lead for this address and the owner as a contact. Contact details are only what you enter; nothing is looked up automatically.</small></p>
        <label>Contact name<input name="name" required value="${esc(p.crm.contact || ownerName)}" ${p.crm.person_id ? 'disabled' : ''}></label>
        ${p.crm.person_id ? '' : '<div class="re-pair"><label>Phone<input name="phone" inputmode="tel"></label><label>Email<input name="email" type="email"></label></div>'}
        <label class="re-check"><input type="checkbox" name="deal" value="1" checked> Create an opportunity</label>
        <div class="re-pair"><label>Pipeline<select name="pipeline_id">${cfg.pipelines.map((pl: any) => `<option value="${pl.id}">${esc(pl.name)}</option>`).join('')}</select></label><label>Value<input name="value" inputmode="numeric" value="${fact(p, 'est_value').value ?? ''}"></label></div>
        <button class="ws-btn is-primary is-sm">Save</button></form>`;
      panel.querySelector('form')!.addEventListener('submit', async (e) => {
        e.preventDefault();
        const f = new FormData(e.target as HTMLFormElement);
        try {
          await api('POST', url('save', { id: p.id }), { contact: { name: f.get('name') || p.crm.contact || ownerName, phone: f.get('phone') || null, email: f.get('email') || null }, deal: f.get('deal') === '1', pipeline_id: Number(f.get('pipeline_id')) || null, value: Number(String(f.get('value') || '').replace(/[$,]/g, '')) || null });
          toast('Saved to the CRM.');
          focus(p.id, false); search();
        } catch (err: any) { toast(err.message, true); }
      });
    } else if (act === 'task') {
      if (!p.crm.saved) { toast('Save the property to the CRM first.'); return action('crm', p, panel, ownerName); }
      panel.innerHTML = `<form class="re-form"><h3>New task</h3><label>Task<input name="title" required value="Follow up on ${esc(p.address_line)}"></label><label>Due<input name="due_at" type="datetime-local"></label><button class="ws-btn is-primary is-sm">Create task</button></form>`;
      panel.querySelector('form')!.addEventListener('submit', async (e) => {
        e.preventDefault(); const f = new FormData(e.target as HTMLFormElement);
        try { await api('POST', url('task', { id: p.id }), { title: f.get('title'), due_at: f.get('due_at') || null }); toast('Task created.'); panel.innerHTML = ''; } catch (err: any) { toast(err.message, true); }
      });
    } else if (act === 'list') {
      pickList([p.id]);
    } else if (act === 'consent') {
      panel.innerHTML = `<form class="re-form"><h3>Call consent</h3><p><small>Record only consent you actually have (for example a signed web form). AI voice calls need consent that covers artificial or prerecorded voice.</small></p>
        <label>Where it came from<input name="source" required placeholder="e.g. Seller form on our website, 2026-11-02"></label>
        <div class="re-pair"><label>Obtained on<input name="obtained_at" type="date" required></label><label>Covers<select name="scope"><option value="calls">Calls by a person</option><option value="calls_ai_voice">Calls incl. AI voice</option></select></label></div>
        <button class="ws-btn is-primary is-sm">Save consent</button> ${p.crm.consent ? '<button type="button" class="ws-btn is-ghost is-sm" data-revoke>Revoke</button>' : ''}</form>`;
      const form = panel.querySelector('form')!;
      form.addEventListener('submit', async (e) => { e.preventDefault(); const f = new FormData(form); try { renderInspector(await api('POST', url('consent', { id: p.id }), Object.fromEntries(f))); toast('Consent recorded.'); } catch (err: any) { toast(err.message, true); } });
      form.querySelector('[data-revoke]')?.addEventListener('click', async () => { renderInspector(await api('POST', url('consent', { id: p.id }), { source: 'revoked', obtained_at: new Date().toISOString().slice(0, 10), scope: 'calls', revoke: true })); toast('Consent revoked.'); });
    } else if (act === 'summary') {
      panel.innerHTML = '<p class="re-loading">Summarising from the recorded facts…</p>';
      try {
        const s = await api('POST', url('summary', { id: p.id }));
        panel.innerHTML = `<section class="re-sec re-summary"><h3>Summary <small>${s.generated_by === 'ai' ? 'AI, checked against the facts' : 'from rules'}</small></h3>
          <ul>${s.reasons.map((r: any) => `<li>${esc(r.text)} <small>evidence: ${r.evidence.map(esc).join(', ')}</small></li>`).join('') || '<li>No supported reasons.</li>'}</ul>
          ${s.unknowns?.length ? `<p>Unknown: ${s.unknowns.map(esc).join(', ')}</p>` : ''}<p><strong>Next step:</strong> ${esc(s.next_step)}</p>
          ${s.outreach_draft ? `<p><strong>Draft opener (review before use):</strong> ${esc(s.outreach_draft)}</p>` : ''}${s.note ? `<p><small>${esc(s.note)}</small></p>` : ''}</section>`;
      } catch (err: any) { panel.innerHTML = ''; toast(err.message, true); }
    } else if (act === 'refresh') {
      try {
        let res = await api('POST', url('refresh', { id: p.id }), { confirm: false });
        if (res.needs_confirmation) { if (!(await confirmDialog('Refresh property data?', esc(res.message)))) return; res = await api('POST', url('refresh', { id: p.id }), { confirm: true }); }
        if (res.errors?.length) toast(res.errors.join(' '), true); else toast('Property data refreshed.');
        renderInspector(res.property);
      } catch (err: any) { toast(err.message, true); }
    }
  }

  // ── Area tools and bulk selection ──
  document.querySelectorAll<HTMLButtonElement>('[data-re-tool]').forEach((b) => b.addEventListener('click', () => tool(b.dataset.reTool!)));
  function tool(t: string) {
    if (t === 'view') return selectInView();
    if (t === 'cancel') return endTool();
    if (t === 'finish') return finishPolygon();
    endTool();
    state.tool = t;
    map.getCanvas().style.cursor = 'crosshair';
    map.doubleClickZoom.disable();
    $('[data-re-tool="cancel"]').hidden = false;
    $('[data-re-tool="finish"]').hidden = t !== 'polygon';
    $('[data-re-radius]').hidden = t !== 'radius';
    toast(t === 'polygon' ? 'Click points around the area, then Finish.' : 'Click the center of the area.');
  }
  function endTool() {
    state.tool = ''; state.draft = [];
    map.getCanvas().style.cursor = '';
    map.doubleClickZoom.enable();
    ['cancel', 'finish'].forEach((k) => ($(`[data-re-tool="${k}"]`).hidden = true));
    $('[data-re-radius]').hidden = true;
  }
  function drawDraft(ring?: [number, number][]) {
    const pts = ring || state.draft;
    (map.getSource('draw') as GeoJSONSource)?.setData(pts.length >= 3 ? { type: 'Feature', properties: {}, geometry: { type: 'Polygon', coordinates: [[...pts, pts[0]]] } } as any : { type: 'Feature', properties: {}, geometry: { type: 'LineString', coordinates: pts } } as any);
  }
  async function onToolClick(pt: [number, number]) {
    if (state.tool === 'polygon') { state.draft.push(pt); drawDraft(); }
    else if (state.tool === 'radius') {
      const miles = Number(($('[data-re-radius] input') as HTMLInputElement).value) || 0.5;
      endTool();
      await selectArea({ circle: { lat: pt[1], lng: pt[0], miles } });
    }
  }
  async function finishPolygon() {
    if (state.draft.length < 3) { toast('Add at least three points.'); return; }
    const ring = state.draft.slice();
    endTool();
    await selectArea({ ring });
  }
  async function selectArea(body: any) {
    const p = Object.fromEntries(new FormData(filtersForm).entries());
    try {
      const res = await api('POST', cfg.routes.area, { ...body, filters: { ...p, type: new FormData(filtersForm).getAll('type[]'), listing: new FormData(filtersForm).getAll('listing[]') } });
      drawDraft(res.ring);
      res.ids.forEach((id: number) => state.selected.add(id));
      paint(); renderRows(true);
      toast(`${res.count.toLocaleString()} properties in the area${res.truncated ? ' (first 5,000)' : ''} selected.`);
    } catch (e: any) { toast(e.message, true); }
  }
  function selectInView() { state.points.forEach((p) => state.selected.add(p.id)); paint(); renderRows(true); }
  function updateSelectionBar() {
    const bar = $('[data-re-selection]');
    bar.hidden = state.selected.size === 0;
    $('[data-re-selected-count]').textContent = `${state.selected.size.toLocaleString()} selected`;
  }
  $('[data-re-selection]').addEventListener('click', async (e) => {
    const act = (e.target as HTMLElement).closest<HTMLElement>('[data-re-sel]')?.dataset.reSel;
    if (act === 'clear') { state.selected.clear(); (map.getSource('draw') as GeoJSONSource)?.setData(empty()); paint(); renderRows(true); }
    if (act === 'list') pickList([...state.selected]);
    if (act === 'outreach') outreach([...state.selected]);
    if (act === 'distress') markDistress([...state.selected]);
  });

  async function pickList(ids: number[]) {
    const lists = cfg.lists as any[];
    const body = `<p>${ids.length.toLocaleString()} propert${ids.length === 1 ? 'y' : 'ies'}</p>
      <label>Add to<select name="list"><option value="new">New list…</option>${lists.map((l) => `<option value="${l.id}">${esc(l.name)} (${l.members})</option>`).join('')}</select></label>
      <label>New list name<input name="name" placeholder="e.g. Long-held, 46220"></label>`;
    const f = await formDialog('Add to list', body, 'Add');
    if (!f) return;
    try {
      const res = f.get('list') === 'new' ? await api('POST', cfg.routes.listStore, { name: f.get('name') || 'Untitled list', ids }) : await api('POST', url('listAdd', { list: String(f.get('list')) }), { ids });
      cfg.lists = res.lists; refreshListOptions(res.lists);
      toast(`Added ${res.added} to the list.`);
    } catch (e: any) { toast(e.message, true); }
  }
  function refreshListOptions(lists: any[]) {
    const sel = $<HTMLSelectElement>('[data-re-list-filter]');
    const cur = sel.value;
    sel.innerHTML = '<option value="">Any</option>' + lists.map((l) => `<option value="${l.id}">${esc(l.name)} (${l.members})</option>`).join('');
    sel.value = cur;
    const exp = $('[data-re-list-export]');
    if (exp) exp.remove();
    if (cfg.can.export && lists.length) {
      const div = document.createElement('div');
      div.className = 're-list-links'; div.dataset.reListExport = '';
      div.innerHTML = 'Export: ' + lists.map((l) => `<a href="${url('listExport', { list: l.id })}">${esc(l.name)}</a>`).join(', ') + (lists.some((l) => l.sample) ? ' <small>(sample rows are left out)</small>' : '');
      filtersForm.append(div);
    }
    $('[data-re-list-campaign]')?.replaceWith();
    if (cfg.skipTrace && cfg.can.owners && cfg.can.edit && lists.some((l) => !l.sample && l.members)) {
      const div = document.createElement('div');
      div.className = 're-list-links'; div.dataset.reListCampaign = '';
      div.innerHTML = 'Send to BlackSync campaign: ' + lists.filter((l) => !l.sample && l.members).map((l) => `<a href="#" data-campaign-list="${l.id}">${esc(l.name)}</a>`).join(', ');
      div.querySelectorAll<HTMLElement>('[data-campaign-list]').forEach((a) => a.addEventListener('click', (e) => { e.preventDefault(); sendToCampaign(a.dataset.campaignList!); }));
      filtersForm.append(div);
    }
    const oldSkip = $('[data-re-list-skip]');
    if (oldSkip) oldSkip.outerHTML = '';
    if (cfg.skipTrace && cfg.can.owners && cfg.can.edit && lists.some((l) => !l.sample && l.members)) {
      const div = document.createElement('div');
      div.className = 're-list-links'; div.dataset.reListSkip = '';
      div.innerHTML = 'Skip trace: ' + lists.filter((l) => !l.sample && l.members).map((l) => `<a href="#" data-skip-list="${l.id}" data-n="${l.members}">${esc(l.name)}</a>`).join(', ');
      div.querySelectorAll<HTMLElement>('[data-skip-list]').forEach((a) => a.addEventListener('click', async (e) => {
        e.preventDefault();
        const n = Number(a.dataset.n);
        const f = await formDialog('Skip trace this list?', `<p>${n.toLocaleString()} propert${n === 1 ? 'y' : 'ies'}. Properties with owner phones already on file are skipped (free). DataSkip charges 4¢ per owner found, so at most $${(n * 0.04).toFixed(2)}; misses are free.</p>
          <label>Passcode<input name="passcode" type="password" inputmode="numeric" autocomplete="off" required></label>`, 'Skip trace');
        if (!f) return;
        try {
          const d = await api('POST', url('skipList', { list: a.dataset.skipList! }), { passcode: f.get('passcode') });
          toast(`Found ${d.found} of ${d.looked_up} looked up · $${(d.charged_cents / 100).toFixed(2)} charged · ${d.skipped_free} already had numbers.`);
        } catch (err: any) { toast(err.message, true); }
      }));
      filtersForm.append(div);
    }
  }

  async function markDistress(ids: number[]) {
    const f = await formDialog('Mark distress', `<p>${ids.length.toLocaleString()} propert${ids.length === 1 ? 'y' : 'ies'}</p>
      <label>Marker<select name="marker">${cfg.wholesaling.markers.map((m: any) => `<option value="${m.key}">${esc(m.label)}</option>`).join('')}</select></label>
      <label>Set<select name="on"><option value="1">Mark</option><option value="0">Clear</option></select></label>`, 'Save');
    if (!f) return;
    try {
      const res = await api('POST', cfg.wholesaling.mark, { ids, marker: f.get('marker'), on: f.get('on') === '1' });
      toast(`Updated ${res.changed} propert${res.changed === 1 ? 'y' : 'ies'}.`); search();
    } catch (e: any) { toast(e.message, true); }
  }

  async function outreach(ids: number[]) {
    try {
      const preview = await api('POST', cfg.routes.outreachPreview, { ids, ai_voice: true });
      const reasons = Object.entries(preview.reasons).map(([r, n]) => `<li>${esc(r)}: ${n}</li>`).join('');
      const f = await formDialog('Outreach preview', `<p><strong>${preview.included.length}</strong> can be included in a call campaign draft. <strong>${preview.excluded.length}</strong> left out:</p><ul>${reasons || '<li>None</li>'}</ul>
        ${preview.included.length && preview.calling_hours ? `<p>Calls go out only ${preview.calling_hours.start} AM–${preview.calling_hours.end - 12} PM in each contact's own time zone.${preview.calling_hours.outside_now ? ` Right now ${preview.calling_hours.outside_now} of them are outside that window.` : ''}${preview.calling_hours.unknown_zone ? ` ${preview.calling_hours.unknown_zone} have no known time zone; check before calling.` : ''}</p>` : ''}
        <p><small>${esc(preview.note)}</small></p>${preview.included.length ? `<label>Draft name<input name="name" required value="Property outreach ${new Date().toLocaleDateString()}"></label><label>Campaign type<select name="campaign_type"><option value="acquisition">Acquisition</option><option value="listing">Listing</option><option value="follow_up">Follow up</option></select></label>` : ''}`, preview.included.length ? 'Save draft' : 'Close');
      if (!f || !preview.included.length) return;
      const res = await api('POST', cfg.routes.outreachDraft, { name: f.get('name'), campaign_type: f.get('campaign_type'), ids, ai_voice: true });
      toast(`Draft saved with ${res.included} contacts. Nothing has been called.`);
    } catch (e: any) { toast(e.message, true); }
  }

  // ── Dialogs ──
  const dialog = $<HTMLDialogElement>('[data-re-dialog]');
  async function sendToCampaign(listId: string) {
    let camps: any;
    try { camps = await api('GET', cfg.routes.campaigns); } catch (err: any) { toast(err.message, true); return; }
    if (!camps.connected) { toast('Connect the BlackSync account in Settings → Connections first.', true); return; }
    if (!camps.campaigns.length) { toast('No paused or draft campaign in BlackSync. Create one there (leave it paused), then try again.', true); return; }
    const pick = await formDialog('Send to a BlackSync campaign', `<p>The owners go into a <strong>paused</strong> campaign. Nothing calls until you start it in BlackSync.</p>
      <label>Campaign<select name="campaign_id">${camps.campaigns.map((c: any) => `<option value="${esc(c.id)}">${esc(c.name)} (${esc(c.status)})</option>`).join('')}</select></label>`, 'Check the list');
    if (!pick) return;
    const campaign_id = String(pick.get('campaign_id'));
    let pre: any;
    try { pre = (await api('POST', url('listCampaign', { list: listId }), { campaign_id })).preview; } catch (err: any) { toast(err.message, true); return; }
    const go = await formDialog('Add these owners?', `<ul class="re-plain">
        <li><strong>${pre.in_crm}</strong> already in the CRM</li>
        <li><strong>${pre.new_contacts}</strong> skip-traced owners become CRM contacts first</li>
        <li><strong>${pre.no_number}</strong> have no callable number yet (skip trace the list first)</li></ul>
      <p>Up to ${pre.max} at a time go to <strong>${esc(pre.campaign)}</strong>. Do Not Call numbers are never dialed, and contacts BlackSync already called or suppressed are skipped. The campaign stays paused.</p>`, 'Add to campaign');
    if (!go) return;
    try {
      const d = await api('POST', url('listCampaign', { list: listId }), { campaign_id, confirmed: true });
      const skipped = Object.entries(d.skipped || {}).map(([why, n]) => `${n} ${why.toLowerCase()}`).join('; ');
      toast(`${d.added} added to the paused campaign.${skipped ? ' Skipped: ' + skipped + '.' : ''}`);
    } catch (err: any) { toast(err.message, true); }
  }
  function formDialog(title: string, body: string, ok: string): Promise<FormData | null> {
    const form = $<HTMLFormElement>('[data-re-dialog-body]');
    form.innerHTML = `<h2>${esc(title)}</h2>${body}<menu><button value="cancel" class="ws-btn is-ghost is-sm" formnovalidate>Cancel</button><button value="ok" class="ws-btn is-primary is-sm">${esc(ok)}</button></menu>`;
    dialog.showModal();
    return new Promise((resolve) => dialog.addEventListener('close', () => resolve(dialog.returnValue === 'ok' ? new FormData(form) : null), { once: true }));
  }
  async function confirmDialog(title: string, body: string) { return (await formDialog(title, `<p>${body}</p>`, 'Continue')) !== null; }

  search();
  const linked = Number(new URLSearchParams(location.search).get('property'));
  if (linked) focus(linked, true);
}

function empty(): any { return { type: 'FeatureCollection', features: [] }; }
function debounce<T extends (...a: any[]) => void>(fn: T, ms: number) { let t: number | undefined; return (...a: Parameters<T>) => { clearTimeout(t); t = window.setTimeout(() => fn(...a), ms); }; }
