@php
    $effectiveAvatarType=$avatarType;
    $effectiveAvatarId=$avatarId;
    if(!in_array($avatarType.':'.$avatarId,$wsAssetKeys??[]) && isset($avatarFallbackId) && in_array(($avatarFallbackType??'person').':'.$avatarFallbackId,$wsAssetKeys??[])) {
        $effectiveAvatarType=$avatarFallbackType??'person';
        $effectiveAvatarId=$avatarFallbackId;
    }
@endphp
@if(in_array($effectiveAvatarType.':'.$effectiveAvatarId,$wsAssetKeys??[]))<img data-ws-avatar-type="{{ $avatarType }}" data-ws-avatar-id="{{ $avatarId }}" data-avatar-name="{{ $avatarName }}" data-avatar-initials="{{ \Webkul\Workspace\Services\Presenter::initials($avatarName) }}" data-fallback-id="{{ $avatarFallbackId??'' }}" class="ws-avatar {{ $avatarClass??'is-sm' }}" style="object-fit:{{ $effectiveAvatarType==='organization'?'contain':'cover' }};flex-shrink:0;{{ $effectiveAvatarType==='organization'?'padding:2px;background:#fff':'' }}" src="{{ route('admin.workspace.assets.show',[$effectiveAvatarType,$effectiveAvatarId,'v'=>$wsAssetVersions[$effectiveAvatarType.':'.$effectiveAvatarId]??0]) }}" alt="{{ $avatarName }}" loading="lazy" decoding="async" fetchpriority="low">@else<span data-ws-avatar-type="{{ $avatarType }}" data-ws-avatar-id="{{ $avatarId }}" data-avatar-name="{{ $avatarName }}" data-avatar-initials="{{ \Webkul\Workspace\Services\Presenter::initials($avatarName) }}" data-fallback-id="{{ $avatarFallbackId??'' }}" class="ws-avatar {{ $avatarClass??'is-sm' }}" style="background:{{ \Webkul\Workspace\Services\Presenter::avatarColor($avatarName) }};flex-shrink:0">{{ \Webkul\Workspace\Services\Presenter::initials($avatarName) }}</span>@endif
