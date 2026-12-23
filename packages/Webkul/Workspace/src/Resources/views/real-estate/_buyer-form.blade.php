<form method="POST" action="{{ $action }}" class="re-ws-form">@csrf @if ($method === 'PUT') @method('PUT') @endif
    <label>Name<input name="name" required maxlength="150" value="{{ old('name', $buyer->name ?? '') }}"></label>
    <label>Company<input name="company" maxlength="150" value="{{ $buyer->company ?? '' }}"></label>
    <label>Email<input type="email" name="email" maxlength="191" value="{{ $buyer->email ?? '' }}"></label>
    <label>Phone<input name="phone" maxlength="50" value="{{ $buyer->phone ?? '' }}"></label>
    <label class="is-wide">Zip codes they buy in<input name="zips" placeholder="48201, 48202, 48205" value="{{ implode(', ', $buyer->zips ?? []) }}"></label>
    <label>States<input name="states" placeholder="MI, OH" value="{{ implode(', ', $buyer->states ?? []) }}"></label>
    <label>Funding<select name="funding">@foreach ($funding as $key => $label)<option value="{{ $key }}" @selected(($buyer->funding ?? 'cash') === $key)>{{ $label }}</option>@endforeach</select></label>
    <label>Price from<input name="price_min" inputmode="decimal" value="{{ $buyer->price_min ?? '' }}"></label>
    <label>Price up to<input name="price_max" inputmode="decimal" value="{{ $buyer->price_max ?? '' }}"></label>
    <fieldset class="is-wide"><legend>Property types (none ticked = any)</legend>
        @foreach ($types as $type)<label class="re-ws-check"><input type="checkbox" name="property_types[]" value="{{ $type }}" @checked(in_array($type, $buyer->property_types ?? [], true))>{{ $type }}</label>@endforeach
    </fieldset>
    <label class="is-wide">Notes<textarea name="notes" rows="2" maxlength="5000">{{ $buyer->notes ?? '' }}</textarea></label>
    @if ($buyer)<label class="re-ws-check"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" @checked($buyer->active)>Active</label>@endif
    <div class="is-wide"><button class="ws-btn is-primary is-sm">{{ $buyer ? 'Save buyer' : 'Add buyer' }}</button></div>
</form>
