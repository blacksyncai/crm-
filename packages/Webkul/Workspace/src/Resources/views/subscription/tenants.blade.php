@extends('workspace::settings._layout')
@section('title', 'Workspaces')
@section('settings')
<header><h1>Self-serve workspaces</h1><p class="ws-muted">Businesses that signed up from the website. Each has its own private database. Paying seats: {{ $tenants->where('status', 'active')->sum('seats') }} · about ${{ number_format($mrr, 2) }}/month.</p></header>
@unless($stripeReady)<section class="ws-section"><div class="ws-section-body"><strong>Stripe is not connected.</strong> Trials still start, but customers cannot add billing until you connect Stripe in <a href="{{ route('admin.workspace.billing.index') }}">Stripe billing</a> with a secret key (sk_live_…) that can create customers, prices, checkout sessions and subscriptions.</div></section>@endunless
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
