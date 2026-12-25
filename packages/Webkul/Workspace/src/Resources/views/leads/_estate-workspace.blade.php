{{-- Wholesale property workspace: everything about this house and its estate, each value with its source. --}}
@php
    $ef = $estateFile;
    $money = fn ($v) => $v === null ? null : '$'.number_format((int) $v);
    $deadline = $ef['deadline'];
    $urgency = $deadline ? ($deadline['passed'] ? 'is-passed' : ($deadline['days'] <= 30 ? 'is-hot' : ($deadline['days'] <= 60 ? 'is-warm' : ''))) : '';
@endphp
<section class="ws-est" data-ws-estate>
    <header class="ws-est-top">
        <div class="ws-est-title">
            <span class="ws-est-kicker">Property workspace</span>
            <h2>{{ $ef['address'] }}</h2>
            <div class="ws-est-chips">
                @if ($ef['estate'])<span class="ws-est-chip is-red">Tax forfeiture</span><span class="ws-est-chip is-violet">Estate / probate</span>@endif
                @if (($ef['estate']['free_and_clear'] ?? null) === 'yes')<span class="ws-est-chip is-green">No mortgage holder listed</span>@endif
                @if ($ef['owner_differs'])<span class="ws-est-chip is-amber" title="The county roll names a different owner than the decedent on the forfeiture list.">Check title: owner of record differs</span>@endif
                @if (! empty($ef['estate']['list_score']))<span class="ws-est-chip">List score {{ $ef['estate']['list_score'] }}</span>@endif
            </div>
        </div>
        @if ($deadline)
            <div class="ws-est-clock {{ $urgency }}">
                <strong>{{ $deadline['passed'] ? 'Passed' : $deadline['days'] }}</strong>
                <span>{{ $deadline['passed'] ? 'Redemption deadline passed' : 'days to redeem' }}</span>
                <small>Taxes due by {{ $deadline['date']->format('M j, Y') }}</small>
            </div>
        @endif
        <div class="ws-est-links">
            <a class="ws-btn is-sm" href="{{ $ef['maps']['map'] }}" target="_blank" rel="noopener">@include('workspace::partials.icon', ['name' => 'pin', 'size' => 13]) Map</a>
            @if ($ef['maps']['street'])<a class="ws-btn is-sm" href="{{ $ef['maps']['street'] }}" target="_blank" rel="noopener">@include('workspace::partials.icon', ['name' => 'external', 'size' => 13]) Street View</a>@endif
        </div>
    </header>

    <div class="ws-est-grid">
        <div class="ws-est-card">
            <h3>The house</h3>
            <dl class="ws-est-kv">
                @foreach ($ef['facts'] as $f)
                    <div><dt>{{ $f['label'] }}</dt><dd>@if ($f['value'] !== null && $f['value'] !== ''){{ $f['value'] }}@if ($f['source'])<em title="Source">{{ $f['source'] }}</em>@endif @else<span class="ws-est-blank">Not in public records</span>@endif</dd></div>
                @endforeach
            </dl>
            @if ($ef['condition'])<p class="ws-est-note">County depreciation on the building: {{ $ef['condition'] }}% (a rough sign of age and condition, not an inspection).</p>@endif
        </div>

        <div class="ws-est-card">
            <h3>Money</h3>
            <dl class="ws-est-kv">
                @foreach ($ef['money'] as $f)
                    <div><dt>{{ $f['label'] }}</dt><dd>
                        @if ($f['value'] !== null){{ $money($f['value']) }}@if ($f['label'] === 'Last sale' && $ef['last_sale_date']) · {{ \Illuminate\Support\Carbon::parse($ef['last_sale_date'])->format('M Y') }}@endif<em>{{ $f['source'] }}</em>
                        @elseif ($f['label'] === 'Last sale')<span class="ws-est-blank">No recent sale in the county roll.</span> <a href="{{ $ef['links']['deeds'] }}" target="_blank" rel="noopener">Look up the deed</a>
                        @elseif ($f['label'] === 'Back taxes to redeem')<span class="ws-est-blank">Not published in bulk.</span> <a href="{{ $ef['links']['treasurer'] }}" target="_blank" rel="noopener">Check with the Treasurer</a>
                        @else<span class="ws-est-blank">Not in public records</span>@endif
                    </dd></div>
                @endforeach
                <div><dt>Mortgage and liens</dt><dd>
                    @if (($ef['estate']['free_and_clear'] ?? null) === 'yes')No mortgage holder named on the forfeiture notice<em>{{ $ef['estate']['list'] ? 'Forfeiture list' : '' }}</em>
                    @elseif ($ef['estate'])<span class="ws-est-blank">Unknown.</span> {{ $ef['estate']['liens_named'] === 0 ? 'No liens named on the notice.' : '' }} <a href="{{ $ef['links']['deeds'] }}" target="_blank" rel="noopener">Search recorded mortgages</a>
                    @else<span class="ws-est-blank">Unknown</span>@endif
                </dd></div>
            </dl>
            <p class="ws-est-note">The county's market value estimate is its assessor's figure (about twice the assessed value), not an appraisal or ARV. Confirm with comps.</p>
        </div>

        <div class="ws-est-card">
            <h3>Estate and people</h3>
            <dl class="ws-est-kv">
                <div><dt>Decedent</dt><dd>{{ $ef['estate']['decedent'] ?? '' }}@if ($ef['estate'])<em>Forfeiture list</em>@else<span class="ws-est-blank">Not known</span>@endif</dd></div>
                <div><dt>Heirs / estate contacts</dt><dd>@if (! empty($ef['estate']['heirs'])){{ implode(', ', $ef['estate']['heirs']) }}<em>Forfeiture list</em>@else<span class="ws-est-blank">None named on the list</span>@endif</dd></div>
                <div><dt>Owner of record</dt><dd>@if ($ef['owner_of_record']){{ $ef['owner_of_record'] }}<em>County roll 2026</em>@else<span class="ws-est-blank">Not in public records</span>@endif</dd></div>
                <div><dt>Tax bill mailed to</dt><dd>@if ($ef['owner_mailing']){{ $ef['owner_mailing'] }}<em>County roll</em>@else<span class="ws-est-blank">Not in public records</span>@endif</dd></div>
                <div><dt>Probate</dt><dd><span class="ws-est-blank">Not checked yet.</span> <a href="{{ $ef['links']['probate'] }}" target="_blank" rel="noopener">Search Wayne County Probate Court</a></dd></div>
                @if ($ef['estate']['notes'] ?? null)<div><dt>List notes</dt><dd>{{ $ef['estate']['notes'] }}</dd></div>@endif
            </dl>
            @if ($ef['owner_differs'])<p class="ws-est-note is-warn">The county roll lists {{ $ef['owner_of_record'] }}, not {{ $ef['estate']['decedent'] }}. The house may have been deeded to someone else; confirm who holds title before making an offer.</p>@endif
            <p class="ws-est-note">Phone numbers are not on public lists. Add them to the contacts below when you find them.</p>
        </div>

        <div class="ws-est-card" data-ws-offer>
            <h3>Offer worksheet</h3>
            <div class="ws-est-offer">
                <label>ARV<input type="number" min="0" step="1000" data-o="arv" value="{{ $ef['offer']['arv'] }}" placeholder="After-repair value"></label>
                <label>Percent<input type="number" min="1" max="100" step="1" data-o="pct" value="{{ $ef['offer']['percent'] }}"></label>
                <label>Repairs<input type="number" min="0" step="1000" data-o="repairs" placeholder="Your estimate"></label>
                <label>Assignment fee<input type="number" min="0" step="500" data-o="fee" placeholder="e.g. 10000"></label>
            </div>
            <div class="ws-est-mao"><span>Max offer</span><strong data-o-out>—</strong></div>
            <p class="ws-est-note">ARV × percent − repairs − your fee. ARV starts at {{ $ef['offer']['arv'] ? 'the county estimate' : 'blank' }}; replace it with a comp-based number. Nothing here is saved.</p>
        </div>
    </div>

    @if ($ef['script'])
        <details class="ws-est-script" open>
            <summary>Call script for an heir @if (! empty($ef['estate']['heirs']))({{ $ef['estate']['heirs'][0] }})@endif</summary>
            <ol>
                @foreach ($ef['script'] as $line)
                    <li><b>{{ $line['step'] }}</b><span>{{ str_replace(['{you}', '{company}'], [auth()->guard('user')->user()?->name ?? 'your name', $ef['business']], $line['say']) }}</span></li>
                @endforeach
            </ol>
            <p class="ws-est-note">Call only between 8 AM and 9 PM local time, honor do-not-call requests right away, and never pressure a grieving family.</p>
        </details>
    @endif
    <footer class="ws-est-foot">Sources: @if ($ef['estate']){{ $ef['estate']['list'] }}, published {{ $ef['estate']['published'] }} via {{ $ef['estate']['via'] }}; @endif<a href="{{ $ef['links']['assessment'] }}" target="_blank" rel="noopener">Wayne County 2026 assessment roll</a>; US Census geocoder. Empty fields were not in those records.</footer>
</section>
<style>
    .ws-est{border:1px solid var(--ws-border,#e7e5e4);border-radius:16px;background:var(--ws-surface,#fff);padding:18px 20px;margin:0 0 16px}
    .ws-est-top{display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start;justify-content:space-between;margin-bottom:14px}
    .ws-est-title{flex:1 1 340px;min-width:0}.ws-est-title h2{font-size:20px;font-weight:650;margin:2px 0 8px;letter-spacing:-.01em}
    .ws-est-kicker{font-size:11px;text-transform:uppercase;letter-spacing:.08em;color:var(--ws-muted,#78716c);font-weight:600}
    .ws-est-chips{display:flex;flex-wrap:wrap;gap:6px}.ws-est-chip{font-size:12px;padding:3px 9px;border-radius:999px;background:#f5f5f4;color:#44403c;font-weight:550}
    .ws-est-chip.is-red{background:#fee2e2;color:#991b1b}.ws-est-chip.is-violet{background:#ede9fe;color:#5b21b6}.ws-est-chip.is-green{background:#dcfce7;color:#166534}.ws-est-chip.is-amber{background:#fef3c7;color:#92400e}
    .ws-est-clock{display:grid;text-align:center;padding:10px 18px;border-radius:14px;background:#f5f5f4;min-width:150px}
    .ws-est-clock strong{font-size:30px;line-height:1;font-weight:700}.ws-est-clock span{font-size:12px;font-weight:600}.ws-est-clock small{font-size:11px;color:var(--ws-muted,#78716c)}
    .ws-est-clock.is-warm{background:#fef3c7}.ws-est-clock.is-hot{background:#fee2e2;color:#991b1b}.ws-est-clock.is-passed{background:#e7e5e4;color:#57534e}
    .ws-est-links{display:flex;gap:6px;align-self:center}
    .ws-est-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px}
    .ws-est-card{border:1px solid var(--ws-border,#e7e5e4);border-radius:12px;padding:12px 14px}.ws-est-card h3{font-size:13px;font-weight:650;margin:0 0 8px}
    .ws-est-kv{display:grid;gap:6px;margin:0}.ws-est-kv div{display:grid;grid-template-columns:118px 1fr;gap:8px;font-size:13px}.ws-est-kv dt{color:var(--ws-muted,#78716c)}.ws-est-kv dd{margin:0;font-weight:550;min-width:0;overflow-wrap:anywhere}
    .ws-est-kv em{display:block;font-style:normal;font-size:11px;font-weight:450;color:var(--ws-muted,#a8a29e)}.ws-est-kv a{font-weight:500;text-decoration:underline}
    .ws-est-blank{color:var(--ws-muted,#a8a29e);font-weight:450}
    .ws-est-note{font-size:12px;color:var(--ws-muted,#78716c);margin:10px 0 0}.ws-est-note.is-warn{color:#92400e;background:#fffbeb;border-radius:8px;padding:6px 8px}
    .ws-est-offer{display:grid;grid-template-columns:1fr 1fr;gap:8px}.ws-est-offer label{display:grid;gap:3px;font-size:12px;color:var(--ws-muted,#78716c)}
    .ws-est-offer input{border:1px solid var(--ws-border,#e7e5e4);border-radius:8px;padding:6px 8px;font-size:14px;color:inherit;background:transparent;width:100%}
    .ws-est-mao{display:flex;justify-content:space-between;align-items:baseline;margin-top:10px;padding:10px 12px;border-radius:10px;background:#f0fdf4}.ws-est-mao strong{font-size:22px;color:#166534}
    .ws-est-script{margin-top:12px;border:1px solid var(--ws-border,#e7e5e4);border-radius:12px;padding:10px 14px}.ws-est-script summary{cursor:pointer;font-weight:650;font-size:13px}
    .ws-est-script ol{margin:10px 0 0;padding-left:18px;display:grid;gap:8px}.ws-est-script li{font-size:13px}.ws-est-script li b{display:block;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--ws-muted,#78716c)}
    .ws-est-foot{margin-top:10px;font-size:11px;color:var(--ws-muted,#a8a29e)}.ws-est-foot a{text-decoration:underline}
    @media (max-width:640px){.ws-est{padding:14px}.ws-est-kv div{grid-template-columns:1fr}.ws-est-links{width:100%}}
</style>
<script>
    (() => {
        const box = document.currentScript.previousElementSibling.previousElementSibling.querySelector('[data-ws-offer]');
        if (!box) return;
        const val = (k) => parseFloat(box.querySelector(`[data-o="${k}"]`).value) || 0;
        const out = box.querySelector('[data-o-out]');
        const calc = () => {
            const arv = val('arv');
            if (!arv) { out.textContent = '—'; return; }
            const mao = Math.round((arv * val('pct') / 100 - val('repairs') - val('fee')) / 500) * 500;
            out.textContent = (mao < 0 ? '-$' : '$') + Math.abs(mao).toLocaleString();
        };
        box.addEventListener('input', calc);
        calc();
    })();
</script>
