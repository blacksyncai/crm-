@extends('workspace::layouts.app')
@section('title', 'Wholesaling')

@section('content')
<div class="ws-page-head">
    <div class="ws-page-title-row">
        <div>
            <h1 class="ws-page-title">Wholesaling</h1>
            <p class="ws-muted" style="margin:4px 0 0">Find motivated sellers, run the numbers, lock up the contract and match it to cash buyers, all in one place.</p>
        </div>
    </div>
</div>
@if (session('success'))<p class="ws-flash" role="status">{{ session('success') }}</p>@endif
<section class="ws-wh-off">
    <ol class="ws-wh-steps">
        <li><strong>Find sellers</strong><span>One-tap distress lists on the map: absentee owners, high equity, long-time owners, stale and expired listings.</span></li>
        <li><strong>Reach them</strong><span>Free owner lookups first; paid skip tracing only when you approve it. Send a list to a paused BlackSync AI calling campaign.</span></li>
        <li><strong>Make the offer</strong><span>ARV from comps, repairs and your maximum offer worked out for you on every property.</span></li>
        <li><strong>Sell the contract</strong><span>Contract terms with a due-diligence countdown, and the cash buyers who fit each deal.</span></li>
    </ol>
    <div class="ws-wh-cta">
        <p><strong>Wholesaling tools are off in this workspace.</strong> Turning them on adds the Wholesale deals board, cash buyers and Field Scout. Nothing is sent and no data changes.</p>
        @if (bouncer()->hasPermission('workspace.real_estate.settings'))
            <form method="POST" action="{{ route('admin.workspace.real_estate.wholesale.switch') }}">@csrf<input type="hidden" name="on" value="1"><button class="ws-btn is-primary">Turn on wholesaling</button></form>
        @else
            <p class="ws-muted">Ask a workspace admin to turn it on under Settings → Property data.</p>
        @endif
        <a class="ws-btn" href="{{ route('admin.workspace.real_estate.index') }}">Explore properties</a>
    </div>
</section>
@endsection
