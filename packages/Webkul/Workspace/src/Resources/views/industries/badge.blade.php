@php
$industryKey = isset($lead) ? ($lead->person?->organization_id ? 'organization:'.$lead->person->organization_id : ($lead->person_id ? 'person:'.$lead->person_id : 'lead:'.$lead->id)) : ($person->organization_id ? 'organization:'.$person->organization_id : 'person:'.$person->id);
$industryBadge = $industryAssignments->get($industryKey);
@endphp
<a class="ws-muted" style="font-size:11px" href="{{ route('admin.workspace.industries.show',$industryBadge?->id ?? 'unclassified') }}">{{ $industryBadge?->name ?? 'Unclassified' }}</a>
