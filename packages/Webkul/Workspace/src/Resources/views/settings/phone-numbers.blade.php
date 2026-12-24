@extends('workspace::settings._layout')
@section('title', 'Phone numbers')
@section('settings')
@php
    $wsRegion = fn ($r) => preg_replace_callback('/\b[A-Z]{3,}(?:\s+[A-Z]{3,})*\b/', fn ($m) => ucwords(strtolower($m[0])), (string) $r);
    $wsPhone = fn ($n) => preg_match('/^\+1(\d{3})(\d{3})(\d{4})$/', (string) $n, $m) ? "+1 ({$m[1]}) {$m[2]}-{$m[3]}" : $n;
@endphp
<header><h1>Phone numbers</h1><p class="ws-muted">Choose the number your leads see when you call or text them from the CRM.</p></header>

@if(! $configured)
<section class="ws-section"><div class="ws-section-body"><p class="ws-muted">Add your Plivo Auth ID and Auth token under <a class="ws-link" href="{{ route('admin.workspace.mailboxes.index') }}">Email &amp; calling</a> first.</p></div></section>
@else
@if($error)<p class="ws-error" role="alert">{{ $error }}</p>@endif

@php($crmNumbers = array_values(array_filter($owned, fn ($number) => ($number['routing'] ?? null) !== 'Voice agents')))
@php($agentNumbers = array_values(array_filter($owned, fn ($number) => ($number['routing'] ?? null) === 'Voice agents')))
<section class="ws-section"><header><h2>Caller ID</h2><span class="ws-badge {{ $current ? 'is-ok' : '' }}">{{ $current ?: 'Not chosen' }}</span></header><div class="ws-section-body">
<p class="ws-muted">The number leads see when you call or text them from the CRM. Claim your own below, one at a time.</p>
</div></section>

<section class="ws-section"><header><h2>Claim a number</h2></header><div class="ws-section-body">
<form method="GET" action="{{ route('admin.workspace.phone_numbers.index') }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
<label class="ws-field">State<select class="ws-select" name="state"><option value="">Any state</option>@foreach($states as $name)<option value="{{ $name }}" @selected($state === $name)>{{ $name }}</option>@endforeach</select></label>
<label class="ws-field">Area code <span class="ws-faint">(optional)</span><input class="ws-input" name="area_code" value="{{ $areaCode }}" inputmode="numeric" pattern="[0-9]{2,6}" placeholder="e.g. 512"></label>
<input type="hidden" name="country" value="US">
<button class="ws-btn is-primary" type="submit">Search numbers</button>
</form>
@if(is_array($results))
<p class="ws-muted" style="margin:14px 0 4px">Pick one. Nothing is bought until you click <strong>Claim</strong> and confirm the price.</p>
@forelse($results as $number)
<div class="ws-module-row"><div style="flex:1"><strong>{{ $wsPhone($number['number']) }}</strong><p class="ws-muted">{{ trim($number['city'].', '.$number['region'], ', ') }} · {{ $number['voice'] ? 'Voice' : '' }}{{ $number['voice'] && $number['sms'] ? ' + ' : '' }}{{ $number['sms'] ? 'SMS' : '' }} · ${{ number_format($number['monthly'], 2) }}/month{{ $number['setup'] > 0 ? ' + $'.number_format($number['setup'], 2).' setup' : '' }}@if($number['restriction']) · Requires address verification @endif</p></div>
<form method="POST" action="{{ route('admin.workspace.phone_numbers.buy') }}" data-ws-ajax data-ws-confirm="Claim {{ $number['number'] }} for ${{ number_format($number['monthly'], 2) }}/month on your Plivo account? It becomes your caller ID and its calls and texts come into the CRM.">@csrf<input type="hidden" name="number" value="{{ $number['number'] }}"><input type="hidden" name="confirm" value="1"><button class="ws-btn" type="submit">Claim</button></form></div>
@empty
<p class="ws-muted" style="margin-top:12px">No numbers available there. Try another area code or just the state.</p>
@endforelse
@endif
</div></section>

<section class="ws-section"><header><h2>CRM numbers</h2><span class="ws-badge">{{ count($crmNumbers) }}</span></header><div class="ws-section-body">
@forelse($crmNumbers as $number)
<div class="ws-module-row"><div style="flex:1"><strong>{{ $wsPhone($number['number']) }}</strong>@if($number['alias'])<span class="ws-muted"> · {{ $number['alias'] }}</span>@endif<p class="ws-muted">{{ $wsRegion($number['region']) }} · {{ $number['voice'] ? 'Voice' : '' }}{{ $number['voice'] && $number['sms'] ? ' + ' : '' }}{{ $number['sms'] ? 'SMS' : '' }}</p></div>
@if($current === $number['number'])<span class="ws-badge is-ok">Your caller ID</span>@else<form method="POST" action="{{ route('admin.workspace.phone_numbers.select') }}" data-ws-ajax>@csrf<input type="hidden" name="number" value="{{ $number['number'] }}"><button class="ws-btn" type="submit">Use as caller ID</button></form>@endif</div>
@empty
<p class="ws-muted">No CRM numbers yet. Claim one above.</p>
@endforelse
</div></section>

@if(count($agentNumbers))
<section class="ws-section"><details><summary style="cursor:pointer;padding:14px 18px"><strong>Voice agent numbers</strong> <span class="ws-badge">{{ count($agentNumbers) }}</span> <span class="ws-muted">— already on your Plivo account for BlackSync voice agents, not bought by the CRM</span></summary><div class="ws-section-body">
<p class="ws-muted">Calls to these go to your voice agents. You can still use one as caller ID; that doesn't change where its calls go.</p>
@foreach($agentNumbers as $number)
<div class="ws-module-row"><div style="flex:1"><strong>{{ $wsPhone($number['number']) }}</strong>@if($number['alias'])<span class="ws-muted"> · {{ $number['alias'] }}</span>@endif<p class="ws-muted">{{ $wsRegion($number['region']) }} · {{ $number['voice'] ? 'Voice' : '' }}{{ $number['voice'] && $number['sms'] ? ' + ' : '' }}{{ $number['sms'] ? 'SMS' : '' }}</p></div>
@if($current === $number['number'])<span class="ws-badge is-ok">Your caller ID</span>@else<form method="POST" action="{{ route('admin.workspace.phone_numbers.select') }}" data-ws-ajax>@csrf<input type="hidden" name="number" value="{{ $number['number'] }}"><button class="ws-btn" type="submit">Use as caller ID</button></form>@endif</div>
@endforeach
</div></details></section>
@endif
@endif
@endsection
