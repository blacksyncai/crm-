@extends('workspace::settings._layout')
@section('title', 'Workspaces')
@section('settings')
<header><h1>Self-serve workspaces</h1><p class="ws-muted">Businesses that signed up from the website. Each has its own private database. Paying seats: {{ $tenants->where('status', 'active')->sum('seats') }} · about ${{ number_format($mrr, 2) }}/month.</p></header>
@if(session('success'))<p role="status" class="ws-section" style="padding:12px 16px">{{ session('success') }}</p>@endif
@if($errors->any())<p role="alert" class="ws-section" style="padding:12px 16px;color:#b42318">{{ $errors->first() }}</p>@endif
<section class="ws-section" id="stripe-key"><header>Stripe for subscriptions</header><div class="ws-section-body">
@if($stripeSource === 'env')
<p><strong>Connected</strong> through the server's STRIPE_SECRET variable. Remove that variable on Railway to manage the key here instead.</p>
@else
<p class="ws-muted">Paste your Stripe <strong>secret key</strong> (starts with <code>sk_live_</code>). Find it in Stripe under Developers → API keys. It is used to start each workspace's $14/seat plan after the trial, and it is stored encrypted. Only the last four characters are ever shown.</p>
@if($stripeSaved)<p><strong>Connected:</strong> <code>{{ substr($stripeSaved, 0, 8) }}…{{ substr($stripeSaved, -4) }}</code></p>
@elseif($stripeSource === 'connection')<p><strong>Connected</strong> through the Stripe account in <a href="{{ route('admin.workspace.billing.index') }}">Stripe billing</a>. Saving a key here takes priority.</p>
@else<p><strong>Stripe is not connected.</strong> Trials still start, but customers cannot add billing until a key is saved.</p>@endif
<form method="POST" action="{{ route('admin.workspace.tenants.stripe') }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;margin-top:10px">@csrf @method('PUT')
<label class="ws-field" style="flex:1;min-width:260px">{{ $stripeSaved ? 'Replace secret key' : 'Stripe secret key' }}<input class="ws-input" type="password" name="stripe_key" placeholder="sk_live_…" autocomplete="off" spellcheck="false" required></label>
<button class="ws-btn is-primary">Verify &amp; save</button></form>
@if($stripeSaved)<form method="POST" action="{{ route('admin.workspace.tenants.stripe') }}" style="margin-top:8px" onsubmit="return confirm('Remove the Stripe key? Customers will not be able to add billing until a new key is saved.')">@csrf @method('PUT')<input type="hidden" name="remove" value="1"><button class="ws-btn">Remove key</button></form>@endif
@endif
</div></section>
<section class="ws-section"><div class="ws-section-body">
@if($tenants->isEmpty())<p class="ws-muted">No sign-ups yet.</p>@else
<table class="ws-table"><thead><tr><th>Workspace</th><th>Owner</th><th>Status</th><th>Users</th><th>Trial ends</th><th>Created</th><th></th></tr></thead><tbody>
@foreach($tenants as $t)<tr>
<td><strong>{{ $t->name }}</strong><br><span class="ws-muted">{{ $t->slug }}</span></td><td>{{ $t->owner_name }}<br><span class="ws-muted">{{ $t->owner_email }}</span></td>
<td><span class="ws-badge">{{ str_replace('_', ' ', $t->status) }}</span>@if($t->error)<br><span class="ws-muted">{{ \Illuminate\Support\Str::limit($t->error, 80) }}</span>@endif</td>
<td>{{ $t->seats }}</td><td>{{ $t->trial_ends_at ? \Carbon\Carbon::parse($t->trial_ends_at)->toFormattedDateString() : '—' }}</td><td>{{ \Carbon\Carbon::parse($t->created_at)->diffForHumans() }}</td>
<td style="white-space:nowrap">@foreach(['extend' => '+14 days', $t->status === 'suspended' ? 'resume' : 'suspend' => $t->status === 'suspended' ? 'Resume' : 'Suspend'] as $action => $label)<form method="POST" action="{{ route('admin.workspace.tenants.update', $t->id) }}" style="display:inline">@csrf @method('PUT')<input type="hidden" name="action" value="{{ $action }}"><button class="ws-btn is-sm" type="submit">{{ $label }}</button></form> @endforeach</td>
</tr>@endforeach</tbody></table>@endif
</div></section>
@endsection
