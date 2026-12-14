@extends('workspace::settings._layout')
@section('title', 'Phone numbers')
@section('settings')
<header><h1>Phone numbers</h1><p class="ws-muted">Choose the number your leads see when you call or text them from the CRM.</p></header>

@if(! $configured)
<section class="ws-section"><div class="ws-section-body"><p class="ws-muted">Add your Plivo Auth ID and Auth token under <a class="ws-link" href="{{ route('admin.workspace.mailboxes.index') }}">Email &amp; calling</a> first.</p></div></section>
@else
@if($error)<p class="ws-error" role="alert">{{ $error }}</p>@endif

<section class="ws-section"><header><h2>Caller ID</h2><span class="ws-badge {{ $current ? 'is-ok' : '' }}">{{ $current ?: 'Not chosen' }}</span></header><div class="ws-section-body">
<p class="ws-muted">Click-to-call and SMS use this number. Using one of your existing numbers here only changes what leads see; its current routing (for example your BlackSync voice agents) stays as it is.</p>
</div></section>

<section class="ws-section"><header><h2>Find a new number</h2></header><div class="ws-section-body">
<form method="GET" action="{{ route('admin.workspace.phone_numbers.index') }}" class="ws-field-row" style="align-items:flex-end">
<label class="ws-field">Area code<input class="ws-input" name="area_code" value="{{ $areaCode }}" inputmode="numeric" pattern="[0-9]{2,6}" placeholder="e.g. 415" required></label>
<label class="ws-field">Country<select class="ws-select" name="country">@foreach(['US' => 'United States', 'CA' => 'Canada', 'GB' => 'United Kingdom', 'AU' => 'Australia'] as $code => $name)<option value="{{ $code }}" @selected($country === $code)>{{ $name }}</option>@endforeach</select></label>
<button class="ws-btn is-primary" type="submit">Search</button>
</form>
@if(is_array($results))
@forelse($results as $number)
<div class="ws-module-row"><div style="flex:1"><strong>{{ $number['number'] }}</strong><p class="ws-muted">{{ trim($number['city'].', '.$number['region'], ', ') }} · {{ $number['voice'] ? 'Voice' : '' }}{{ $number['voice'] && $number['sms'] ? ' + ' : '' }}{{ $number['sms'] ? 'SMS' : '' }} · ${{ number_format($number['monthly'], 2) }}/month{{ $number['setup'] > 0 ? ' + $'.number_format($number['setup'], 2).' setup' : '' }}@if($number['restriction']) · Requires address verification @endif</p></div>
<form method="POST" action="{{ route('admin.workspace.phone_numbers.buy') }}" data-ws-ajax data-ws-confirm="Rent {{ $number['number'] }} for ${{ number_format($number['monthly'], 2) }}/month on your Plivo account and use it as your caller ID?">@csrf<input type="hidden" name="number" value="{{ $number['number'] }}"><input type="hidden" name="confirm" value="1"><button class="ws-btn" type="submit">Get this number</button></form></div>
@empty
<p class="ws-muted" style="margin-top:12px">No numbers available for {{ $areaCode }}. Try a nearby area code.</p>
@endforelse
@endif
</div></section>

<section class="ws-section"><header><h2>Your Plivo numbers</h2><span class="ws-badge">{{ count($owned) }}</span></header><div class="ws-section-body">
@forelse($owned as $number)
<div class="ws-module-row"><div style="flex:1"><strong>{{ $number['number'] }}</strong>@if($number['alias'])<span class="ws-muted"> · {{ $number['alias'] }}</span>@endif @if(($number['routing'] ?? null) === 'Voice agents')<span class="ws-badge" title="Inbound calls to this number go to your BlackSync voice agents. Using it as caller ID does not change that.">Voice agents</span>@elseif(($number['routing'] ?? null) === 'CRM')<span class="ws-badge is-ok" title="Inbound calls and texts to this number come into the CRM.">CRM</span>@endif<p class="ws-muted">{{ $number['region'] }} · {{ $number['voice'] ? 'Voice' : '' }}{{ $number['voice'] && $number['sms'] ? ' + ' : '' }}{{ $number['sms'] ? 'SMS' : '' }}</p></div>
@if($current === $number['number'])<span class="ws-badge is-ok">Your caller ID</span>@else<form method="POST" action="{{ route('admin.workspace.phone_numbers.select') }}" data-ws-ajax>@csrf<input type="hidden" name="number" value="{{ $number['number'] }}"><button class="ws-btn" type="submit">Use this number</button></form>@endif</div>
@empty
<p class="ws-muted">No numbers on this Plivo account yet. Search by area code above.</p>
@endforelse
</div></section>
@endif
@endsection
