@php $facts = \Webkul\Workspace\Platform\LeadFacts::filled($leadProfile?->data ?? []); @endphp
<section class="ws-card-box ws-facts">
    <header class="ws-card-box-head"><span>About this lead</span>@if ($canEdit)<a class="ws-btn is-ghost is-sm" href="#ws-edit-facts" data-ws-edit-facts>Edit</a>@endif</header>
    <div class="ws-card-box-body">
        @forelse ($facts as $group)
            <div class="ws-facts-group">
                <h4>{{ $group['label'] }}</h4>
                <dl>@foreach ($group['items'] as $label => $value)<dt>{{ $label }}</dt><dd>{{ $value }}</dd>@endforeach</dl>
            </div>
        @empty
            <p class="ws-muted">Nothing filled in yet: their CRM, lead sources, markets, what they want and who they're comparing. @if ($canEdit)<a href="#ws-edit-facts" data-ws-edit-facts>Add it</a>@endif</p>
        @endforelse
        @if ($leadProfile?->next_action)<p class="ws-facts-next"><strong>Next:</strong> {{ $leadProfile->next_action }}@if ($leadProfile->next_follow_up_at) · {{ $leadProfile->next_follow_up_at->format('M j') }}@endif</p>@endif
    </div>
</section>
<script>document.querySelectorAll('[data-ws-edit-facts]').forEach(a => a.addEventListener('click', e => { const d = document.getElementById('ws-edit-facts'); if (!d) return; e.preventDefault(); d.open = true; d.scrollIntoView({ behavior: 'smooth', block: 'start' }); }));</script>
