{{-- Wholesale command center: today, who to call first, deadlines and the pipeline at a glance. --}}
@php
    $c = $command;
    $k = fn ($v) => $v >= 1000000 ? '$'.round($v / 1000000, 1).'M' : '$'.number_format(round($v / 1000)).'k';
    $maxStage = max(1, collect($c['stages'])->max('count'));
@endphp
<section class="wc" data-ws-command>
    <div class="wc-kpis">
        <div class="wc-kpi {{ $c['deadline_days'] !== null && $c['deadline_days'] <= 30 ? 'is-hot' : '' }}">
            <span>Next redemption deadline</span>
            <strong>{{ $c['deadline_days'] ?? '—' }}<small>{{ $c['deadline_days'] !== null ? ' days' : '' }}</small></strong>
            <em>{{ $c['next_deadline'] ? $c['next_deadline']->format('M j, Y') : 'No deadlines on file' }}</em>
        </div>
        <div class="wc-kpi"><span>Open leads</span><strong>{{ $c['open'] }}</strong><em>{{ $c['never_touched'] }} not contacted yet</em></div>
        <div class="wc-kpi"><span>County value in pipeline</span><strong>{{ $c['value'] ? $k($c['value']) : '—' }}</strong><em>Assessor estimates, not ARV</em></div>
        <div class="wc-kpi"><span>No mortgage listed</span><strong>{{ $c['free_and_clear'] }}</strong><em>On the forfeiture notice</em></div>
        <div class="wc-kpi {{ $c['no_phone'] ? 'is-warn' : '' }}"><span>Need a phone number</span><strong>{{ $c['no_phone'] }}</strong><em>Skip tracing is your call</em></div>
        <div class="wc-kpi {{ $c['title_flags'] ? 'is-warn' : '' }}"><span>Check title first</span><strong>{{ $c['title_flags'] }}</strong><em>Owner of record differs</em></div>
    </div>

    <div class="wc-grid">
        <div class="wc-card wc-hot">
            <header><h2>Call these first</h2><span class="ws-muted">Ranked by heir, equity, phone, deadline and value. Hover a lead for why.</span></header>
            @forelse ($c['hot'] as $i => $d)
                <a class="wc-row" href="{{ $d->organization_id ? route('admin.workspace.leads.view', $d->organization_id) : route('admin.leads.view', $d->id) }}" title="{{ collect($d->reasons)->map(fn ($r) => ($r['points'] > 0 ? '+' : '').$r['points'].' '.$r['why'])->implode(' · ') }}">
                    <b class="wc-rank">{{ $i + 1 }}</b>
                    <span class="wc-main"><strong>{{ $d->address_line ?: $d->title }}</strong><small>{{ $d->city }} · {{ $d->contact ?: 'No contact' }} · {{ $d->stage }}</small></span>
                    <span class="wc-tags">
                        @foreach (array_slice(array_filter($d->reasons, fn ($r) => $r['points'] > 0), 0, 3) as $r)<i>{{ $r['why'] }}</i>@endforeach
                        @if ($d->title_flag)<i class="is-warn">Check title</i>@endif
                    </span>
                    <span class="wc-days {{ $d->days !== null && $d->days <= 30 ? 'is-hot' : '' }}">{{ $d->days !== null ? $d->days.'d' : '' }}</span>
                </a>
            @empty
                <p class="ws-muted">No open wholesale leads yet.</p>
            @endforelse
        </div>

        <div class="wc-side">
            <div class="wc-card">
                <header><h2>Due today</h2></header>
                @forelse ($c['tasks'] as $t)
                    <a class="wc-task" href="{{ $t->organization_id ? route('admin.workspace.leads.view', $t->organization_id) : '#' }}"><span class="{{ $t->overdue ? 'is-hot' : '' }}">{{ $t->overdue ? 'Overdue' : \Illuminate\Support\Carbon::parse($t->schedule_from)->format('g:i A') }}</span><strong>{{ $t->title }}</strong><small>{{ $t->deal }}</small></a>
                @empty
                    <p class="ws-muted">Nothing scheduled for today. Start with the first lead on the left.</p>
                @endforelse
            </div>
            <div class="wc-card">
                <header><h2>Redemption deadlines</h2></header>
                @foreach ($c['deadline_buckets'] as $label => $n)
                    <div class="wc-bucket"><span>{{ $label }}</span><b>{{ $n }}</b></div>
                @endforeach
            </div>
            <div class="wc-card">
                <header><h2>Pipeline</h2></header>
                @foreach ($c['stages'] as $s)
                    <div class="wc-stage"><span>{{ $s['name'] }}</span><i style="--w: {{ round($s['count'] / $maxStage * 100) }}%"></i><b>{{ $s['count'] }}</b></div>
                @endforeach
            </div>
        </div>
    </div>
</section>
<style>
    .wc{margin:0 0 18px}
    .wc-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;margin-bottom:12px}
    .wc-kpi{border:1px solid var(--ws-border,#e7e5e4);border-radius:14px;padding:12px 14px;background:var(--ws-surface,#fff);display:grid;gap:2px}
    .wc-kpi span{font-size:12px;color:var(--ws-muted,#78716c);font-weight:550}.wc-kpi strong{font-size:26px;font-weight:700;line-height:1.1}.wc-kpi strong small{font-size:13px;font-weight:550}
    .wc-kpi em{font-style:normal;font-size:11px;color:var(--ws-muted,#a8a29e)}.wc-kpi.is-hot{background:#fee2e2;border-color:#fecaca}.wc-kpi.is-hot strong{color:#991b1b}.wc-kpi.is-warn strong{color:#b45309}
    .wc-grid{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(260px,1fr);gap:12px}
    .wc-card{border:1px solid var(--ws-border,#e7e5e4);border-radius:14px;padding:12px 14px;background:var(--ws-surface,#fff)}
    .wc-card header{display:flex;flex-wrap:wrap;align-items:baseline;gap:8px;margin-bottom:8px}.wc-card h2{font-size:14px;font-weight:650;margin:0}.wc-card header .ws-muted{font-size:12px}
    .wc-side{display:grid;gap:12px;align-content:start}
    .wc-row{display:grid;grid-template-columns:26px minmax(0,1fr) auto 44px;gap:10px;align-items:center;padding:8px 6px;border-radius:10px;color:inherit;text-decoration:none}
    .wc-row:hover{background:#f5f5f4}.wc-rank{display:grid;place-items:center;width:24px;height:24px;border-radius:999px;background:#f5f5f4;font-size:12px}
    .wc-main{display:grid;min-width:0}.wc-main strong{font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.wc-main small{font-size:12px;color:var(--ws-muted,#78716c);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .wc-tags{display:flex;flex-wrap:wrap;gap:4px;justify-content:flex-end}.wc-tags i{font-style:normal;font-size:11px;padding:2px 7px;border-radius:999px;background:#f0fdf4;color:#166534;white-space:nowrap}.wc-tags i.is-warn{background:#fef3c7;color:#92400e}
    .wc-days{font-size:12px;font-weight:650;text-align:right;color:var(--ws-muted,#78716c)}.wc-days.is-hot{color:#b91c1c}
    .wc-task{display:grid;grid-template-columns:64px 1fr;gap:2px 8px;padding:6px 0;color:inherit;text-decoration:none;border-top:1px solid var(--ws-border,#f5f5f4)}.wc-task:first-of-type{border-top:0}
    .wc-task span{grid-row:span 2;font-size:12px;font-weight:650}.wc-task span.is-hot{color:#b91c1c}.wc-task strong{font-size:13px}.wc-task small{font-size:11px;color:var(--ws-muted,#78716c)}
    .wc-bucket{display:flex;justify-content:space-between;font-size:13px;padding:4px 0}
    .wc-stage{display:grid;grid-template-columns:120px 1fr 28px;gap:8px;align-items:center;font-size:12px;padding:3px 0}.wc-stage span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .wc-stage i{display:block;height:8px;border-radius:999px;background:linear-gradient(90deg,#16a34a var(--w),#f5f5f4 var(--w))}.wc-stage b{text-align:right}
    @media (max-width:900px){.wc-grid{grid-template-columns:1fr}.wc-row{grid-template-columns:24px minmax(0,1fr) 40px}.wc-tags{display:none}}
</style>
