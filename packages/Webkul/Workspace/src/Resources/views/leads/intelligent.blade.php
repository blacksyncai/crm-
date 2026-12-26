@extends('workspace::layouts.app')
@section('title','Intelligent Lists')
@section('content')
@php
    $home = route('admin.workspace.intelligent.index');
    $key = $definition['daily'] ?? '';
    $json = json_encode($definition);
    $mine = $selected && (int) $selected->user_id === (int) $uid;
    $canSave = bouncer()->hasPermission('workspace.smart_views');
    $preview = request()->has('definition');
    $label = $preview ? 'Preview' : ($selected?->name ?? ($daily[$key][0] ?? 'All leads'));
@endphp
<div class="ws-page-head">
    <div class="ws-page-title-row">
        <h1 class="ws-page-title">Intelligent Lists</h1>
        <div class="ws-page-actions">
            <a class="ws-btn" href="{{ route('admin.workspace.leads.index') }}">All lead filters</a>
            <a class="ws-btn is-primary" href="{{ $home }}?build=1">+ Create list</a>
        </div>
    </div>
</div>
<div class="ws-page-body il">
    <aside>
        <nav aria-label="Daily lists">
            <h3>My daily lists</h3>
            <a href="{{ $home }}" @if(!$key && !$selected && !$preview) aria-current="page" @endif>All leads <b data-count="total">{{ number_format($counts['total']) }}</b></a>
            @foreach($daily as $id=>[$name,$hint])
                <a href="{{ $home }}?daily={{ $id }}" title="{{ $hint }}" @if(!$selected && !$preview && $key===$id) aria-current="page" @endif>{{ $name }}<b data-count="count_{{ $id }}">{{ number_format($counts['count_'.$id]) }}</b></a>
            @endforeach
        </nav>
        @foreach([false=>'Private lists',true=>'Team lists'] as $team=>$heading)
            <nav aria-label="{{ $heading }}">
                <h3>{{ $heading }}</h3>
                @forelse($saved->filter(fn ($item)=>(int) ($item->filters['shared'] ?? false)===$team) as $item)
                    <a href="{{ $item->url() }}" @if($selected?->id===$item->id) aria-current="page" @endif>{{ $item->name }}</a>
                @empty
                    <small class="ws-muted">No lists yet</small>
                @endforelse
            </nav>
        @endforeach
    </aside>
    <section>
        @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
        <div class="il-row">
            <h2>{{ $label }} <small class="ws-muted">{{ number_format($rows->total()) }} companies</small></h2>
            <a class="ws-btn is-sm" href="{{ request()->fullUrl() }}">Refresh</a>
            @if(bouncer()->hasPermission('workspace.edit') && $rows->total())
                <a class="ws-btn is-primary is-sm" href="{{ route('admin.workspace.parallel.index',['source'=>'crm','intelligent'=>1,'definition'=>$json]) }}">Call this list</a>
            @endif
        </div>
        <p class="ws-muted">{{ $daily[$key][1] ?? 'Companies you can access, based on linked CRM activity.' }} Updated {{ now()->format('H:i T') }}</p>
        @foreach($accounts as $account)
            <details>
                <summary>AI campaign · {{ $account->data['account_name'] ?? 'BlackSync' }}</summary>
                <form class="il-row" action="{{ route('admin.workspace.native.enrollment',$account->id) }}">
                    <input type="hidden" name="intelligent" value="1">
                    <input type="hidden" name="definition" value="{{ $json }}">
                    <input class="ws-input" required name="campaign_id" placeholder="Draft or paused campaign ID" aria-label="Campaign ID">
                    <button class="ws-btn">Review contacts</button>
                </form>
            </details>
        @endforeach
        <details id="il-builder" @if($preview || request('build') || $errors->any()) open @endif>
            <summary>{{ $selected ? 'Review rules' : 'Build filters' }} · {{ count($definition['groups']) }} groups</summary>
            @if($ai && $canSave)
                <div class="il-row">
                    <input id="il-prompt" class="ws-input" maxlength="500" placeholder="Ask Jarvis, e.g. called over 3 days ago with no booking" aria-label="Describe a list">
                    <button type="button" class="ws-btn" id="il-ask">Draft rules</button>
                </div>
            @endif
            <div class="il-row">
                <label>Start with <select class="ws-select" id="il-base"><option value="">All leads</option>
                    @foreach($daily as $id=>[$name])<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select></label>
                <label>Combine groups <select class="ws-select" id="il-mode"><option value="and">All (AND)</option><option value="or">Any (OR)</option></select></label>
            </div>
            <div id="il-groups"></div>
            <div class="il-row">
                <button class="ws-btn is-sm" id="il-add" type="button">+ Group</button>
                <button class="ws-btn is-sm" id="il-preview" type="button">Preview results</button>
                <span role="status" id="il-status"></span>
            </div>
            @if($canSave)
                <form class="il-row" id="il-save" method="POST" action="{{ route('admin.workspace.intelligent.save') }}">
                    @csrf
                    <input type="hidden" name="definition">
                    <input class="ws-input" required maxlength="100" name="name" aria-label="List name" placeholder="List name" value="{{ $selected?->name }}">
                    <label><input type="checkbox" name="shared" value="1" @checked($mine && !empty($selected->filters['shared']))> Share with workspace</label>
                    @if($mine)<button class="ws-btn is-primary" name="list" value="{{ $selected->id }}">Update list</button>@endif
                    <button class="ws-btn">{{ $selected ? 'Save a copy' : 'Save list' }}</button>
                </form>
                @if($mine)
                    <form method="POST" action="{{ route('admin.workspace.smart_views.delete',$selected->id) }}" onsubmit="return confirm('Delete this saved list? Contacts will stay in the CRM.')">
                        @csrf
                        @method('DELETE')
                        <button class="ws-btn is-ghost is-sm">Delete list</button>
                    </form>
                @endif
            @endif
        </details>
        <div style="overflow:auto">
            <table class="ws-table">
                <thead><tr>
                    @foreach(['name'=>'Company','touch'=>'Last activity','talk'=>'Conversation','reply'=>'Inbound message','next_follow_up_at'=>'Follow-up','booking'=>'Meeting'] as $col=>$title)
                        <th>@if(in_array($col,['name','touch','next_follow_up_at','booking']))<a href="{{ request()->fullUrlWithQuery(['sort'=>$col,'page'=>null]) }}">{{ $title }} {{ $sort===$col ? '↑' : '' }}</a>@else{{ $title }}@endif</th>
                    @endforeach
                </tr></thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td><a class="ws-strong" href="{{ route('admin.workspace.leads.view',$row->id) }}">{{ $row->name }}</a><br><small class="ws-muted">{{ $row->owner_name ?? 'Unassigned' }}</small></td>
                            @foreach(['touch','talk','reply','next_follow_up_at','booking'] as $col)
                                @php $date = $row->$col ? \Illuminate\Support\Carbon::parse($row->$col) : null; @endphp
                                <td title="{{ $date }}" @if($col==='next_follow_up_at' && $date?->isPast()) style="color:var(--ws-danger)" @endif>{{ $date?->diffForHumans() ?? '—' }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="ws-empty">No companies match these rules. <a href="{{ $home }}">See all leads</a></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('workspace::partials.pagination',['paginator'=>$rows])
    </section>
</div>
<style>
.il{display:grid!important;grid-template-columns:230px minmax(0,1fr);align-items:start;gap:16px;overflow:auto;padding:2px}
.il aside,.il section{background:var(--ws-surface);border:1px solid var(--ws-border);border-radius:18px;padding:16px;min-width:0}
.il h3{font-size:11px;text-transform:uppercase;letter-spacing:.08em;color:var(--ws-muted);margin:6px 8px 10px}
.il nav+nav{border-top:1px solid var(--ws-border);padding-top:12px;margin-top:12px}
.il nav a{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:9px;border-radius:10px;font-size:13px;color:inherit;text-decoration:none;overflow-wrap:anywhere}
.il nav a:hover,.il fieldset{background:var(--cb-glass-3,#edf3f7)}
.il nav a[aria-current]{background:var(--cb-pill,#15212a);color:var(--cb-on-pill,#fff)}
.il nav b{font-variant-numeric:tabular-nums;font-size:12px}
.il h2{font-size:19px;margin:0 auto 0 0;overflow-wrap:anywhere}
.il h2 small{font-size:13px;font-weight:400}
.il-row{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:10px 0}
.il details{border-block:1px solid var(--ws-border);margin:14px 0;padding:12px 0}
.il summary{font-weight:600;cursor:pointer}
.il fieldset{border:1px solid var(--ws-border);border-radius:12px;min-width:0;margin:12px 0;padding:12px}
.il .ws-input,.il .ws-select{width:auto;max-width:100%;min-width:0}
.il .ws-input{flex:1 1 140px}
.il label{font-size:13px;max-width:100%}
.il td,.il th{white-space:nowrap}
@media(max-width:900px){
.il{grid-template-columns:minmax(0,1fr);display:block!important}
.il aside{padding:8px;margin-bottom:10px}
.il nav{display:flex;overflow:auto;align-items:center;white-space:nowrap}
.il nav:has(>small){display:none}
.il nav a{flex:none}
.il nav+nav{margin:0;padding-top:4px}
.il section{padding:10px}
}
</style>
@endsection
@push('scripts')
<script>
(() => {
    const fields = @json($fields);
    const original = @json($definition);
    const el = id => document.getElementById('il-' + id);
    const status = el('status');
    let draft = structuredClone(original);
    const rule = () => ({field:'attempt',op:'never',value:''});
    const addGroup = () => {
        if (draft.groups.length < 5) draft.groups.push({mode:'and',rules:[rule()]});
        render();
    };
    function node(parent, tag, cls, text='') {
        const item = document.createElement(tag);
        item.className = cls;
        item.textContent = text;
        parent.append(item);
        return item;
    }
    function button(parent, text, action) {
        const item = node(parent,'button','ws-btn is-sm',text);
        item.type='button';
        item.onclick=()=>{action();render()};
        return item;
    }
    function select(parent, binding, key, choices) {
        const box = node(parent,'select','ws-select');
        box.setAttribute('aria-label',key);
        for (const [id,name] of Object.entries(choices)) box.add(new Option(name,id));
        box.value = binding[key] ?? '';
        box.onchange = () => {
            binding[key] = box.value;
            if (key==='field') binding.op = Object.keys(fields[box.value][1])[0];
            if (key==='op'||key==='field') binding.value='';
            render();
        };
    }
    function render() {
        el('base').value=draft.daily||'';
        el('mode').value=draft.mode;
        el('groups').replaceChildren();
        el('add').disabled=draft.groups.length>=5;
        draft.groups.forEach((group,i)=>{
            const panel=node(el('groups'),'fieldset','');
            const top=node(panel,'div','il-row');
            node(top,'strong','','Group '+(i+1));
            select(top,group,'mode',{and:'Match all',or:'Match any'});
            button(top,'Remove group',()=>draft.groups.splice(i,1));
            group.rules.forEach((r,j)=>{
                const row=node(panel,'div','il-row');
                select(row,r,'field',Object.fromEntries(Object.entries(fields).map(([k,v])=>[k,v[0]])));
                const [,ops,choices]=fields[r.field];
                select(row,r,'op',ops);
                if (choices) {
                    select(row,r,'value',{'':'Choose…',...choices});
                } else if (['min','max','within','older','next','is','not'].includes(r.op)) {
                    const input=node(row,'input','ws-input');
                    input.value=r.value||'';
                    input.placeholder=['min','max'].includes(r.op)?'0–100':['is','not'].includes(r.op)?'Value':'Hours (24 = one day)';
                    input.setAttribute('aria-label',input.placeholder);
                    input.oninput=()=>r.value=input.value;
                }
                button(row,'Remove',()=>{
                    group.rules.splice(j,1);
                    if (!group.rules.length) draft.groups.splice(i,1);
                });
            });
            button(panel,'+ Condition',()=>group.rules.push(rule())).disabled=group.rules.length>=8;
        });
    }
    el('base').onchange=e=>draft.daily=e.target.value;
    el('mode').onchange=e=>draft.mode=e.target.value;
    el('add').onclick=addGroup;
    function valid() {
        for(const group of draft.groups) for(const r of group.rules) {
            const value=(r.value||'').trim();
            if ((['is','not'].includes(r.op)&&!value) ||
                (['min','max','within','older','next'].includes(r.op) &&
                (!/^\d+$/.test(value) || (['min','max'].includes(r.op)?+value>100:+value<1||+value>87600)))) {
                status.textContent='Enter a valid value for '+fields[r.field][0];
                return false;
            }
        }
        return true;
    }
    el('preview').onclick=()=>{
        if(!valid())return;
        const url=new URL(location.href);
        url.searchParams.delete('page');
        url.searchParams.delete('daily');
        url.searchParams.set('definition',JSON.stringify(draft));
        location.assign(url);
    };
    el('save')?.addEventListener('submit',e=>{
        if(!valid())return e.preventDefault();
        e.target.elements.definition.value=JSON.stringify(draft);
    });
    el('ask')?.addEventListener('click',async()=>{
        el('ask').disabled=true;
        status.textContent='Drafting…';
        try {
            draft=await ws.request('POST',@json(route('admin.workspace.intelligent.suggest')),{prompt:el('prompt').value});
            render();
            status.textContent='Review these rules, then preview the results.';
        } catch(e) {status.textContent=e.message}
        finally {el('ask').disabled=false}
    });
    let updating = false;
    async function refreshCounts() {
        if (document.hidden || updating || el('builder').open) return;
        updating=true;
        try {
            const response=await fetch(location.href,{headers:{'X-List-Counts':'1',Accept:'application/json'}});
            if (!response.ok || response.redirected) return;
            const counts=await response.json();
            document.querySelectorAll('.il [data-count]').forEach(item=>{
                if (Object.hasOwn(counts,item.dataset.count)) item.textContent=Number(counts[item.dataset.count]).toLocaleString();
            });
        } catch {} finally {updating=false}
    }
    setInterval(refreshCounts,90000);
    document.addEventListener('visibilitychange',refreshCounts);
    if(new URLSearchParams(location.search).has('build'))addGroup();else render();
})();
</script>
@endpush
