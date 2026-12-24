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
            <p class="ws-muted">Nothing filled in yet. It fills in on its own after a call, or press "Fill from calls &amp; website". @if ($canEdit)<a href="#ws-edit-facts" data-ws-edit-facts>Add it</a>@endif</p>
        @endforelse
        @if ($canEdit && isset($organization))
            <form method="POST" action="{{ route('admin.workspace.leads.autofill', $organization->id) }}" class="ws-facts-fill" data-ws-autofill>@csrf<button type="submit" class="ws-btn is-sm" title="Fill empty fields from this lead's calls and company website">@include('workspace::partials.icon', ['name' => 'sparkles', 'size' => 13]) <span>Fill from calls &amp; website</span></button></form>
        @endif
        @if ($leadProfile?->next_action)<p class="ws-facts-next"><strong>Next:</strong> {{ $leadProfile->next_action }}@if ($leadProfile->next_follow_up_at) · {{ $leadProfile->next_follow_up_at->format('M j') }}@endif</p>@endif
    </div>
</section>
@if (! empty($leadProfile?->data['autofilled_at']))<p class="ws-muted ws-facts-note">Some fields were filled in from calls and the website. Check them, and edit anything that's off.</p>@endif
<script>document.querySelectorAll('[data-ws-autofill]').forEach(f => f.addEventListener('submit', () => { const b = f.querySelector('button'); b.disabled = true; b.querySelector('span').textContent = 'Reading calls and website…'; }));
document.querySelectorAll('[data-ws-edit-facts]').forEach(a => a.addEventListener('click', e => { const d = document.getElementById('ws-edit-facts'); if (!d) return; e.preventDefault(); d.open = true; d.scrollIntoView({ behavior: 'smooth', block: 'start' }); }));</script>
