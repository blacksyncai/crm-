@extends('workspace::layouts.app')
@section('title','Campaign enrollment')
@section('content')
<div class="ws-page-head"><h1 class="ws-page-title">Enroll CRM contacts</h1><p>{{ $campaign['name']??'Campaign' }} · {{ $campaign['status'] }} · {{ $connection->data['account_name']??'BlackSync' }}</p></div>
<div class="ws-page-body is-padded"><p>Preview checks identity, phone format, do not contact flags and existing memberships. Only untouched contacts are eligible. This does not start the campaign. BlackSync controls schedules and calling eligibility.</p>
@if(request()->boolean('intelligent'))<p>Intelligent Lists · First 200 matching contacts. Select up to 20 to preview.</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if($rows)<section class="ws-section"><div class="ws-section-body">@foreach($rows as $row)<p><strong>{{ $row['name'] }}</strong> · {{ $row['phone']??'Missing phone' }} · {{ $row['reason'] }}</p>@endforeach</div></section>@endif
@if($token)<form method="POST">@csrf<input type="hidden" name="campaign_id" value="{{ request('campaign_id') }}"><input type="hidden" name="preview_token" value="{{ $token }}">@foreach(request('person_ids',[]) as $id)<input type="hidden" name="person_ids[]" value="{{ $id }}">@endforeach<label><input type="checkbox" name="confirmed" value="1" required> I authorize sending the eligible contacts shown above to this paused campaign.</label><button class="ws-btn is-primary">Confirm enrollment</button></form>@else<form method="POST">@csrf<input type="hidden" name="campaign_id" value="{{ request('campaign_id') }}"><label class="ws-field">Contacts (choose up to 20)<select class="ws-select" name="person_ids[]" multiple size="12" required>@foreach($contacts as $contact)<option value="{{ $contact->id }}">{{ $contact->name }} · {{ $contact->organization?->name }}</option>@endforeach</select></label><p class="ws-muted">Shows the first 200 contacts in your CRM permissions.</p><button class="ws-btn">Preview without enrolling</button></form>@endif
</div>
@endsection
