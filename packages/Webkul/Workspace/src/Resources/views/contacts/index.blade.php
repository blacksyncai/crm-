@extends('workspace::layouts.app')

@php
    $presenter = \Webkul\Workspace\Services\Presenter::class;
    $sortLink = function ($key) use ($sort, $direction) {
        $next = $sort === $key && $direction === 'asc' ? 'desc' : 'asc';

        return request()->fullUrlWithQuery(['sort' => $key, 'direction' => $next, 'page' => null]);
    };
    $sortIcon = fn ($key) => $sort === $key ? view('workspace::partials.icon', ['name' => $direction === 'asc' ? 'arrow-up' : 'arrow-down', 'size' => 12])->render() : '';
@endphp

@section('title', $smartView?->name ?? trans('workspace::app.contacts.title'))

@section('content')
    @if($errors->any())<p class="ws-notice" role="alert">{{ $errors->first() }}</p>@endif
    <div class="ws-page-head">
        <div class="ws-page-title-row">
            <h1 class="ws-page-title">{{ $smartView?->name ?? trans('workspace::app.contacts.title') }}</h1>
            <div class="ws-page-actions">
                @if (bouncer()->hasPermission('workspace.smart_views'))
                    <button type="button" class="ws-btn is-sm" data-ws-open="ws-save-view">@include('workspace::partials.icon', ['name' => 'pin', 'size' => 14]) @lang('workspace::app.leads.save-as')</button>
                @endif
                @if (bouncer()->hasPermission('contacts.persons.create'))
                    <a class="ws-btn is-primary is-sm" href="{{ route('admin.contacts.persons.create') }}">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 14]) @lang('workspace::app.contacts.new')</a>
                @endif
            </div>
        </div>
    </div>

    <form method="GET" class="ws-toolbar" data-ws-autosubmit>
<select class="ws-select" name="industry" aria-label="Industry"><option value="">All industries</option><option value="unclassified" @selected(request('industry')==='unclassified')>Unclassified</option>@foreach($industries as $item)<option value="{{ $item->id }}" @selected(request('industry')==$item->id)>{{ $item->name }}</option>@endforeach</select>
        @if (request('view'))<input type="hidden" name="view" value="{{ request('view') }}">@endif
        <div class="ws-search-inline">
            @include('workspace::partials.icon', ['name' => 'search', 'size' => 14])
            <input class="ws-input" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="@lang('workspace::app.common.search')">
        </div>
        <label class="ws-filter-chip">
            @include('workspace::partials.icon', ['name' => 'filter', 'size' => 14])
            <select name="has">
                @foreach (trans('workspace::app.contacts.has') as $key => $label)
                    <option value="{{ $key === 'any' ? '' : $key }}" @selected(($filters['has'] ?? '') === ($key === 'any' ? '' : $key))>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="ws-filter-chip">
            @include('workspace::partials.icon', ['name' => 'users', 'size' => 14])
            <select name="owner">
                <option value="">@lang('workspace::app.common.all-users')</option>
                <option value="me" @selected(($filters['owner'] ?? '') === 'me')>@lang('workspace::app.common.me')</option>
            </select>
        </label>
        <span class="ws-muted">@lang('workspace::app.contacts.count', ['count' => number_format($persons->total())])</span>
        @if (array_filter($filters))
            <a class="ws-btn is-ghost is-sm" href="{{ route('admin.workspace.contacts.index') }}">@lang('workspace::app.common.clear')</a>
        @endif
    </form>

    <div class="ws-page-body" style="border-top: 1px solid var(--ws-border);">
        <table class="ws-table">
            <thead>
                <tr>
                    <th style="padding-left: 24px;"><a href="{{ $sortLink('name') }}">@lang('workspace::app.contacts.columns.name') {!! $sortIcon('name') !!}</a></th>
                    <th>@lang('workspace::app.contacts.columns.title')</th>
                    <th>@lang('workspace::app.contacts.columns.lead')</th>
                    <th>@lang('workspace::app.contacts.columns.email')</th>
                    <th>@lang('workspace::app.contacts.columns.phone')</th>
                    <th><a href="{{ $sortLink('created') }}">@lang('workspace::app.contacts.columns.last-activity') {!! $sortIcon('created') !!}</a></th>
                    <th>@lang('workspace::app.contacts.columns.owner')</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($persons as $person)
                    @php
                        $email = $presenter::first($person->emails);
                        $phone = $presenter::first($person->contact_numbers);
                        $last = $lastActivity[$person->id] ?? null;
                    @endphp
                    <tr>
                        <td style="padding-left: 24px;" class="ws-cell-truncate">
                            @if(bouncer()->hasPermission('workspace.edit'))<button type="button" class="ws-avatar-edit" data-ws-open="ws-contact-photo" data-photo-action="{{ route('admin.workspace.assets.save',['person',$person->id]) }}" data-photo-name="{{ $person->name }}" title="Change photo" aria-label="Change photo for {{ $person->name }}">@include('workspace::partials.record-avatar',['avatarType'=>'person','avatarId'=>$person->id,'avatarName'=>$person->name])</button>@else@include('workspace::partials.record-avatar',['avatarType'=>'person','avatarId'=>$person->id,'avatarName'=>$person->name])@endif<a class="ws-link" href="{{ $person->organization_id ? route('admin.workspace.leads.view', $person->organization_id) : route('admin.contacts.persons.view', $person->id) }}">{{ $person->name }}</a><br>@include('workspace::industries.badge', ['person'=>$person]) 
                        </td>
                        <td class="ws-muted ws-cell-truncate">{{ $person->job_title }}</td>
                        <td class="ws-cell-truncate">
                            @if ($person->organization)
                                <a class="ws-link" href="{{ route('admin.workspace.leads.view', $person->organization->id) }}">{{ $person->organization->name }}</a>
                            @endif
                        </td>
                        <td class="ws-cell-truncate">@if ($email)<a class="ws-link" href="mailto:{{ $email }}">{{ $email }}</a>@endif</td>
                        <td class="ws-nowrap">@if ($phone)<a class="ws-link" href="tel:{{ $phone }}">{{ $phone }}</a>@endif</td>
                        <td class="ws-muted ws-nowrap">{{ $last ? \Carbon\Carbon::parse($last)->diffForHumans() : trans('workspace::app.common.never') }}</td>
                        <td class="ws-muted ws-nowrap">{{ $person->user?->name ?? trans('workspace::app.common.unassigned') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="ws-empty"><p>{{ collect(request()->except(['page', 'sort', 'direction']))->filter(fn ($v) => $v !== null && $v !== '')->isEmpty() ? trans('workspace::app.contacts.none') : trans('workspace::app.contacts.empty') }}</p></div></td></tr>
                @endforelse
            </tbody>
        </table>

        @include('workspace::partials.pagination', ['paginator' => $persons])
    </div>

    @if(bouncer()->hasPermission('workspace.edit'))<div class="ws-modal-backdrop" id="ws-contact-photo" hidden><div class="ws-modal" role="dialog" aria-modal="true" aria-label="Contact photo"><div class="ws-modal-head"><h2>Contact photo · <span data-photo-person></span></h2><button type="button" class="ws-btn is-icon" data-ws-close aria-label="Close">×</button></div><form method="POST" enctype="multipart/form-data" data-contact-photo-form>@csrf<div class="ws-modal-body"><label class="ws-field">Verified contact photo<input class="ws-input" type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif"></label><p class="ws-muted">Upload the person's real photo, up to 2 MB. No generated or guessed portraits are used.</p></div><div class="ws-modal-foot"><button class="ws-btn" name="action" value="remove">Use initials</button><button class="ws-btn is-primary" name="action" value="upload">Save photo</button></div></form></div></div>@endif
    @include('workspace::partials.save-view' , ['entity' => 'contacts'])
@endsection

@push('scripts')<script>document.addEventListener('click',e=>{const button=e.target.closest('[data-photo-action]');if(!button)return;const modal=document.getElementById('ws-contact-photo');modal.querySelector('form').action=button.dataset.photoAction;modal.querySelector('[data-photo-person]').textContent=button.dataset.photoName;modal.querySelector('[name=image]').value=''});</script>@endpush
