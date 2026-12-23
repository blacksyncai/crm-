@extends('workspace::layouts.app')
@section('title', 'Field Scout')

@section('content')
<div class="ws-page-head">
    <div class="ws-page-title-row">
        <div>
            <h1 class="ws-page-title">Field Scout</h1>
            <p class="ws-muted" style="margin:4px 0 0">Driving for dollars: add a house you spotted, tick what you saw, and it lands on the map in the "Field Scout" list with its motivation score.</p>
        </div>
    </div>
    @include('workspace::real-estate._tabs')
</div>

@if ($canEdit)
    <section class="re-card re-scout">
        <form method="POST" action="{{ route('admin.workspace.real_estate.scout.store') }}" class="re-ws-form">@csrf
            <label class="is-wide">Address<input name="address" required minlength="5" maxlength="255" autocomplete="street-address" placeholder="123 Main St, Detroit, MI 48201" value="{{ old('address') }}"></label>
            <fieldset class="is-wide"><legend>What you saw</legend>
                @foreach ($markers as $key => $marker)<label class="re-ws-check"><input type="checkbox" name="markers[]" value="{{ $key }}" @checked(in_array($key, old('markers', []), true))>{{ $marker['label'] }}</label>@endforeach
            </fieldset>
            <label class="is-wide">Notes<textarea name="notes" rows="3" maxlength="2000" placeholder="Overgrown yard, boarded windows, mail piling up…">{{ old('notes') }}</textarea></label>
            <div class="is-wide"><button class="ws-btn is-primary">Save property</button></div>
        </form>
    </section>
@endif

<section class="re-card" style="margin-top:14px">
    <h2>Recent finds</h2>
    @if ($recent->isEmpty())
        <p class="ws-muted">Nothing scouted yet.</p>
    @else
        <table class="re-ws-table">
            <thead><tr><th>Property</th><th>Seen</th><th>Notes</th><th>Motivation</th><th>Owner</th></tr></thead>
            <tbody>
            @foreach ($recent as $r)
                <tr>
                    <td><strong>{{ $r->property?->address_line ?? 'Removed' }}</strong><small>{{ collect([$r->property?->city, $r->property?->state, $r->property?->zip])->filter()->implode(' ') }}@if ($r->property && $r->property->lat === null) · not on the map yet @endif</small></td>
                    <td>{{ \Illuminate\Support\Carbon::parse($r->at)->format('M j') }}<small>{{ $r->by }}</small></td>
                    <td>{{ collect($r->markers)->map(fn ($m) => $markers[$m]['label'] ?? $m)->implode(', ') }}@if ($r->notes)<small>{{ \Illuminate\Support\Str::limit($r->notes, 140) }}</small>@endif</td>
                    <td>@if ($r->property)<span class="re-ws-score {{ $r->property->motivation >= 40 ? 'is-low' : '' }}">{{ $r->property->motivation }}</span>@endif</td>
                    <td>{{ $r->owner ?? '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>
@endsection

@push('styles')
@vite(['resources/css/real-estate.css'], 'build')
@endpush
