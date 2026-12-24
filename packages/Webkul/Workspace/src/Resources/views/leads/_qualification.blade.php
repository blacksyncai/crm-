{{-- Where this lead came from and how qualified it is. Editing opens a sheet; the logo is changed from the avatar. --}}
@php
    $originalSource = $acquisitionSources->get($leadProfile?->original_source_id)?->label;
    $latestSource = $acquisitionSources->get($leadProfile?->latest_source_id)?->label;
    $lifecycleNames = ['prospect' => 'Prospect', 'qualified' => 'Qualified', 'customer' => 'Customer', 'nurture' => 'Nurture', 'lost' => 'Lost', 'trial' => 'Trial', 'onboarding' => 'Onboarding'];
    $lifecycle = $leadProfile?->lifecycle;
    $eventNames = fn ($type) => ucfirst(str_replace(['_', '-'], ' ', (string) $type));
@endphp
<section class="ws-card-box">
    <header class="ws-card-box-head"><span>Source & qualification</span>@if ($canEdit)<button type="button" class="ws-btn is-ghost is-sm" data-ws-open="ws-edit-facts">Edit</button>@endif</header>
    <div class="ws-card-box-body">
        <dl class="ws-kv">
            <dt>First source</dt><dd>{{ $originalSource ?? 'Not recorded' }}</dd>
            @if ($latestSource && $latestSource !== $originalSource)<dt>Latest source</dt><dd>{{ $latestSource }}</dd>@endif
            @if ($leadProfile?->acquired_at)<dt>First seen</dt><dd>{{ $leadProfile->acquired_at->format('M j, Y') }}</dd>@endif
            @if ($lifecycle)<dt>Lifecycle</dt><dd>{{ $lifecycleNames[$lifecycle] ?? ucfirst($lifecycle) }}</dd>@endif
            @if ($leadProfile?->lead_score !== null)<dt>Lead score</dt><dd>{{ $leadProfile->lead_score }} / 100</dd>@endif
            @if ($leadProfile?->product_interest)<dt>Interested in</dt><dd>{{ $leadProfile->product_interest }}</dd>@endif
        </dl>
        @if ($sourceHistory->isNotEmpty())
            <details class="ws-quiet-details">
                <summary>Source history ({{ $sourceHistory->count() }})</summary>
                <ul class="ws-history-list">
                    @foreach ($sourceHistory as $touch)
                        <li><span>{{ $acquisitionSources->get($touch->source_id)?->label ?? 'Unknown source' }}</span><small>{{ $eventNames($touch->event_type) }} · {{ $touch->occurred_at?->format('M j, Y g:i A') }}</small></li>
                    @endforeach
                </ul>
            </details>
        @endif
        @if ($canEdit)
            <form method="POST" action="{{ route('admin.workspace.customers.create') }}" style="margin-top: 12px;">@csrf<input type="hidden" name="organization_id" value="{{ $organization->id }}"><button class="ws-btn is-sm">@include('workspace::partials.icon', ['name' => 'user', 'size' => 13]) Customer profile</button></form>
        @endif
    </div>
</section>

@if ($canEdit)
    <div class="ws-modal-backdrop" id="ws-edit-facts" hidden>
        <form class="ws-modal" style="width: min(640px, 100%);" method="POST" action="{{ route('admin.workspace.operations.profile', $organization->id) }}">
            @csrf
            <div class="ws-modal-head"><h2>Edit lead details</h2><button type="button" class="ws-btn is-ghost is-icon" data-ws-close aria-label="Close">@include('workspace::partials.icon', ['name' => 'x'])</button></div>
            <div class="ws-modal-body">
                <div class="ws-field-row">
                    <label class="ws-field">Lifecycle<select class="ws-select" name="lifecycle">@foreach ($lifecycleNames as $value => $name)<option value="{{ $value }}" @selected(($lifecycle ?? 'prospect') === $value)>{{ $name }}</option>@endforeach</select></label>
                    <label class="ws-field">Lead score (0 to 100)<input class="ws-input" type="number" name="lead_score" min="0" max="100" value="{{ $leadProfile?->lead_score }}"></label>
                </div>
                <label class="ws-field">Interested in<input class="ws-input" name="product_interest" value="{{ $leadProfile?->product_interest }}" list="ws-product-interests" placeholder="Pick one or type your own"></label>
                <datalist id="ws-product-interests">@foreach (['Outbound AI', 'Inbound / Front Desk AI', 'Managed Service', 'Self-Serve', 'Enterprise', 'Lead Reactivation', 'Speed-to-Lead', 'Expired Listings', 'FSBO', 'Circle Prospecting', 'Equipment Finance', 'Custom Implementation'] as $interest)<option>{{ $interest }}</option>@endforeach</datalist>
                <div class="ws-field-row">
                    <label class="ws-field">Next step<input class="ws-input" name="next_action" value="{{ $leadProfile?->next_action }}" placeholder="Send the proposal"></label>
                    <label class="ws-field">Follow up on<input class="ws-input" type="datetime-local" name="next_follow_up_at" value="{{ $leadProfile?->next_follow_up_at?->format('Y-m-d\TH:i') }}"></label>
                </div>
                @foreach (\Webkul\Workspace\Platform\LeadFacts::GROUPS as $group)
                    <fieldset class="ws-facts-edit"><legend>{{ $group['label'] }}</legend>
                        @foreach ($group['fields'] as $field => $label)
                            <label class="ws-field">{{ $label }}@if (in_array($field, \Webkul\Workspace\Platform\LeadFacts::LONG, true))<textarea class="ws-input" name="{{ $field }}" rows="2">{{ $leadProfile?->data[$field] ?? '' }}</textarea>@else<input class="ws-input" name="{{ $field }}" value="{{ $leadProfile?->data[$field] ?? '' }}">@endif</label>
                        @endforeach
                    </fieldset>
                @endforeach
            </div>
            <div class="ws-modal-foot"><button type="button" class="ws-btn" data-ws-close>Cancel</button><button class="ws-btn is-primary" type="submit">Save details</button></div>
        </form>
    </div>

    <div class="ws-modal-backdrop" id="ws-company-logo" hidden>
        <form class="ws-modal" style="width: min(440px, 100%);" method="POST" enctype="multipart/form-data" action="{{ route('admin.workspace.assets.save', ['organization', $organization->id]) }}">
            @csrf
            <div class="ws-modal-head"><h2>Company logo</h2><button type="button" class="ws-btn is-ghost is-icon" data-ws-close aria-label="Close">@include('workspace::partials.icon', ['name' => 'x'])</button></div>
            <div class="ws-modal-body">
                <div class="ws-logo-preview">@include('workspace::partials.record-avatar', ['avatarType' => 'organization', 'avatarId' => $organization->id, 'avatarName' => $organization->name, 'avatarClass' => 'is-lg'])<div><strong>{{ $organization->name }}</strong><p class="ws-faint" style="margin: 2px 0 0;">Shown on lists, the pipeline and this page.</p></div></div>
                <label class="ws-upload">@include('workspace::partials.icon', ['name' => 'image', 'size' => 18])<span><strong>Upload a logo</strong><small>PNG, JPG, WebP or GIF</small></span><input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" onchange="this.closest('form').querySelector('[data-ws-logo-upload]').hidden = ! this.files.length; this.closest('label').querySelector('small').textContent = this.files[0]?.name || 'PNG, JPG, WebP or GIF'"></label>
                <button class="ws-btn is-primary" name="action" value="upload" data-ws-logo-upload hidden>Save this logo</button>
            </div>
            <div class="ws-modal-foot"><button class="ws-btn" name="action" value="remove">Use initials</button><button class="ws-btn" name="action" value="refresh">@include('workspace::partials.icon', ['name' => 'refresh', 'size' => 13]) Get from website</button></div>
        </form>
    </div>
@endif
