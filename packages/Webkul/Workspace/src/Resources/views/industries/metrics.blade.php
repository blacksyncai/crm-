<div class="ie-summary">
@foreach(['leads'=>'Company leads','contacts'=>'Contacts','opportunities'=>'Opportunities','pipeline_value'=>'Open pipeline','conversion'=>'Lead → customer','overdue'=>'Overdue follow-ups'] as $key=>$label)
<div><b>{{ $key === 'pipeline_value' ? \Webkul\Workspace\Services\Presenter::money($metrics[$key], true) : ($key === 'conversion' ? ($metrics[$key] === null ? '—' : $metrics[$key].'%') : number_format($metrics[$key])) }}</b><span>{{ $label }}</span></div>
@endforeach
</div>
