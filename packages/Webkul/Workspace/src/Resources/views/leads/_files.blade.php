{{-- Every file on this company: uploads, email attachments, activity files and call recordings. --}}
@php
    $sources = ['upload' => 'Uploaded', 'email' => 'Email attachments', 'activity' => 'Activity files', 'recording' => 'Call recordings'];
    $icons = ['pdf' => 'file', 'image' => 'image', 'doc' => 'note', 'sheet' => 'sheet', 'slides' => 'columns', 'audio' => 'audio', 'video' => 'video', 'archive' => 'archive', 'file' => 'file'];
    $size = fn ($bytes) => $bytes ? ($bytes >= 1048576 ? number_format($bytes / 1048576, 1).' MB' : max(1, round($bytes / 1024)).' KB') : null;
@endphp
<div class="ws-tab-toolbar" id="lead-files">
    <input class="ws-input" type="search" data-ws-list-search="files" placeholder="Search files">
    <div class="ws-chip-group" role="group" aria-label="Filter files">
        <button type="button" class="ws-chip is-active" data-ws-file-filter="">All <span>{{ $files->count() }}</span></button>
        @foreach ($sources as $key => $label)
            @php $count = $files->where('source', $key)->count(); @endphp
            @if ($count)<button type="button" class="ws-chip" data-ws-file-filter="{{ $key }}">{{ $label }} <span>{{ $count }}</span></button>@endif
        @endforeach
    </div>
    <span class="ws-spacer"></span>
    @if ($canEdit)
        <form method="POST" action="{{ route('admin.workspace.documents.upload', $organization->id) }}" enctype="multipart/form-data" class="ws-upload">@csrf
            <label class="ws-btn is-sm is-primary">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 13]) Upload file
                <input type="file" name="document" required hidden onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()" accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.ppt,.pptx,.jpg,.jpeg,.png,.webp,.heic,.rtf,.zip">
            </label>
        </form>
    @endif
</div>
@if ($errors->has('document'))<p class="ws-error" role="alert">{{ $errors->first('document') }}</p>@endif
<p class="ws-muted ws-tab-note">Email attachments come from your own connected mailbox. Uploads are limited to 5 MB.</p>

<div class="ws-file-list" data-ws-list="files">
    @forelse ($files as $file)
        <div class="ws-file-row" data-ws-file-source="{{ $file['source'] }}" data-ws-search-text="{{ $file['name'] }} {{ $file['detail'] }}">
            <span class="ws-file-icon is-{{ $file['type'] }}">@include('workspace::partials.icon', ['name' => $icons[$file['type']] ?? 'file', 'size' => 16])</span>
            <div class="ws-file-main">
                @if ($file['open'])
                    <a class="ws-file-name" href="{{ $file['open'] }}" target="_blank" rel="noopener noreferrer">{{ $file['name'] }}</a>
                @else
                    <a class="ws-file-name" href="{{ $file['url'] }}">{{ $file['name'] }}</a>
                @endif
                <div class="ws-file-meta">
                    <span>{{ $sources[$file['source']] === 'Email attachments' ? 'Email: '.$file['detail'] : $file['detail'] }}</span>
                    @if ($size($file['size']))<span>{{ $size($file['size']) }}</span>@endif
                    @if ($file['at'])<span>{{ $file['at']->format('M j, Y') }}</span>@endif
                </div>
                @if ($file['source'] === 'recording')
                    <audio controls preload="none" src="{{ $file['url'] }}"></audio>
                @endif
            </div>
            <div class="ws-file-actions">
                @if ($file['open'] && $file['source'] !== 'recording')
                    <a class="ws-btn is-sm" href="{{ $file['open'] }}" target="_blank" rel="noopener noreferrer">@include('workspace::partials.icon', ['name' => 'eye', 'size' => 13]) Open</a>
                @endif
                @if ($file['source'] !== 'recording')
                    <a class="ws-btn is-sm is-icon" href="{{ $file['url'] }}" title="Download" aria-label="Download {{ $file['name'] }}">@include('workspace::partials.icon', ['name' => 'download', 'size' => 14])</a>
                @else
                    <a class="ws-btn is-sm is-icon" href="{{ $file['url'] }}" target="_blank" rel="noopener noreferrer" title="Open recording">@include('workspace::partials.icon', ['name' => 'external', 'size' => 14])</a>
                @endif
            </div>
        </div>
    @empty
        <div class="ws-empty" style="padding: 40px 0;">
            <div class="ws-empty-icon">@include('workspace::partials.icon', ['name' => 'paperclip', 'size' => 24])</div>
            <p>No files yet. Attachments from emails, call recordings and anything you upload will show up here.</p>
        </div>
    @endforelse
    <p class="ws-muted ws-tab-note" data-ws-list-empty hidden>No files match.</p>
</div>
