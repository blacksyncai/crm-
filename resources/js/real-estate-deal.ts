// Real Estate › Deal analysis: recalculates on the server (one source of truth for the math) as assumptions change.
import '../css/real-estate.css';

const root = document.querySelector<HTMLElement>('[data-re-deal]');
if (root) {
  const cfg = JSON.parse(document.getElementById('re-deal-config')?.textContent || '{}');
  const csrf = document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content || '';
  const form = root.querySelector<HTMLFormElement>('[data-re-inputs]')!;
  const out = root.querySelector<HTMLElement>('[data-re-results]')!;
  const toast = (m: string, e = false) => (window as any).ws?.toast?.(m, e);
  const money = (v: number | null) => (v === null || v === undefined ? '—' : (v < 0 ? '−$' : '$') + Math.abs(Math.round(v)).toLocaleString('en-US'));
  const esc = (v: unknown) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]!);
  const cls = (v: number | null) => (v === null ? '' : v < 0 ? 'is-neg' : 'is-pos');
  const route = (name: string, p: Record<string, any>) => Object.entries(p).reduce((u, [k, v]) => u.replace(`__${k.toUpperCase()}__`, String(v)), cfg.routes[name]);
  const send = async (method: string, url: string, body: unknown) => {
    const r = await fetch(url, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body), credentials: 'same-origin' });
    const d = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(d.message || 'Request failed');
    return d;
  };
  const inputs = () => Object.fromEntries(new FormData(form).entries());

  function render(r: any) {
    const missing = r.missing.length ? `<p class="re-warn">Missing: ${r.missing.map((k: string) => esc(k.replace(/_/g, ' '))).join(', ')}. Those parts are left blank, not guessed.</p>` : '';
    out.innerHTML = `
      <div class="re-big">
        <div><span>Gross spread</span><strong class="${cls(r.gross_spread)}">${money(r.gross_spread)}</strong><small>buyer price − purchase price</small></div>
        <div><span>Net estimate</span><strong class="${cls(r.net_spread)}">${money(r.net_spread)}</strong><small>after your costs</small></div>
        <div><span>End buyer's projected profit</span><strong class="${cls(r.buyer_profit)}">${money(r.buyer_profit)}</strong><small>${r.buyer_margin_pct !== null ? r.buyer_margin_pct + '% of ARV' : ''}</small></div>
      </div>
      ${missing}${r.warnings.map((w: string) => `<p class="re-warn">${esc(w)}</p>`).join('')}
      <table class="re-tbl"><tbody>
        <tr><td>Buyer repairs incl. contingency</td><td>${money(r.buyer_costs.repairs)}</td></tr>
        <tr><td>Holding</td><td>${money(r.buyer_costs.holding)}</td></tr>
        <tr><td>Buyer closing</td><td>${money(r.buyer_costs.closing)}</td></tr>
        <tr><td>Financing</td><td>${money(r.buyer_costs.financing)}</td></tr>
        <tr><td>Resale costs</td><td>${money(r.buyer_costs.selling)}</td></tr>
        <tr><th>Buyer costs besides the price</th><th>${money(r.buyer_costs.total)}</th></tr>
        <tr><td>Highest buyer price to break even</td><td>${money(r.max_buyer_price_break_even)}</td></tr>
        <tr><td>Highest buyer price at the target margin</td><td>${money(r.max_buyer_price_at_target)}</td></tr>
        <tr><td>Highest purchase price for your fee at that margin</td><td>${money(r.max_purchase_price)}</td></tr>
        ${r.buyer_profit_range.arv_low !== undefined ? `<tr><td>Buyer profit at low ARV</td><td>${money(r.buyer_profit_range.arv_low)}</td></tr>` : ''}
        ${r.buyer_profit_range.arv_high !== undefined ? `<tr><td>Buyer profit at high ARV</td><td>${money(r.buyer_profit_range.arv_high)}</td></tr>` : ''}
      </tbody></table>
      ${r.sensitivity.length ? `<h3 style="font-size:13px;margin:16px 0 6px">Buyer profit sensitivity</h3><table class="re-tbl"><thead><tr><th>ARV</th><th>Repairs −20%</th><th>As entered</th><th>Repairs +20%</th></tr></thead><tbody>
        ${r.sensitivity.map((s: any) => `<tr><td>${s.arv_change_pct > 0 ? '+' : ''}${s.arv_change_pct}% · ${money(s.arv)}</td><td class="${cls(s.profit['-20'])}">${money(s.profit['-20'])}</td><td class="${cls(s.profit['0'])}">${money(s.profit['0'])}</td><td class="${cls(s.profit['20'])}">${money(s.profit['20'])}</td></tr>`).join('')}</tbody></table>` : ''}
      <p class="ws-muted" style="font-size:11.5px;margin-top:10px">${esc(r.label)}</p>`;
  }

  let timer: number | undefined;
  form.addEventListener('input', () => { clearTimeout(timer); timer = window.setTimeout(async () => { try { render(await send('POST', cfg.routes.calculate, { inputs: inputs() })); } catch (e: any) { toast(e.message, true); } }, 250); });
  render(cfg.results);

  root.querySelector('[data-re-save]')?.addEventListener('click', async () => {
    const checklist = [...root.querySelectorAll<HTMLInputElement>('[data-re-checklist] input:checked')].map((i) => i.value);
    try {
      const d = await send('POST', route('saveAnalysis', { id: cfg.property }), { inputs: inputs(), notes: root.querySelector<HTMLTextAreaElement>('[data-re-notes]')?.value || null, checklist });
      toast(`Saved version ${d.version}.`);
      setTimeout(() => location.reload(), 500);
    } catch (e: any) { toast(e.message, true); }
  });
  root.querySelectorAll<HTMLElement>('[data-re-load]').forEach((b) => b.addEventListener('click', () => {
    const v = cfg.versions.find((x: any) => String(x.version) === b.dataset.reLoad);
    for (const [k, val] of Object.entries(v.inputs)) { const el = form.elements.namedItem(k) as HTMLInputElement | null; if (el) el.value = val === null ? '' : String(val); }
    form.dispatchEvent(new Event('input'));
  }));
  const setStatus = async (id: string, status: string) => { try { await send('PUT', route('analysisStatus', { id: cfg.property, analysis: id }), { status }); toast('Status updated.'); location.reload(); } catch (e: any) { toast(e.message, true); } };
  root.querySelectorAll<HTMLElement>('[data-re-status]').forEach((b) => b.addEventListener('click', () => setStatus(b.dataset.reStatus!, b.dataset.status!)));
  root.querySelectorAll<HTMLSelectElement>('[data-re-status-select]').forEach((s) => s.addEventListener('change', () => setStatus(s.dataset.reStatusSelect!, s.value)));
}
