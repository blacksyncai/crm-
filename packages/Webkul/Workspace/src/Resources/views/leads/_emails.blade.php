{{-- Emails with this company: newest first, readable in place, with their attachments. --}}
@php $plain = fn ($html) => \Webkul\Workspace\Http\Controllers\CommunicationCenterController::plain($html); @endphp
<div class="ws-tab-toolbar">
    <input class="ws-input" type="search" data-ws-list-search="emails" placeholder="Search emails">
    <span class="ws-spacer"></span>
    <a class="ws-btn is-sm" href="{{ route('admin.workspace.inbox.index', ['organization' => $organization->id, 'panel' => request()->boolean('panel') ? 1 : null]) }}">@include('workspace::partials.icon', ['name' => 'inbox', 'size' => 13]) Open in inbox</a>
    @if ($mailboxes->isEmpty())
        <a class="ws-btn is-sm is-primary" href="{{ route('admin.workspace.mailboxes.connect', 'google') }}" target="_top">Connect Gmail</a>
    @else
        <a class="ws-btn is-sm" href="{{ route('admin.workspace.mailboxes.index') }}">Import past emails</a>
    @endif
</div>
@if ($emailCount > $emails->count())
    <p class="ws-muted ws-tab-note">Showing the latest {{ $emails->count() }} of {{ number_format($emailCount) }} emails. Open the inbox to see all of them.</p>
@endif
<div class="ws-mail-list" data-ws-list="emails">
    @forelse ($emails as $email)
        @php
            $link = $profileMailLinks->get($email->id);
            $attachments = collect($link?->metadata['attachments'] ?? [])->filter(fn ($a) => ! empty($a['id']) && ! empty($a['name']));
            $sender = $presenter::sender($email);
            $text = $plain($email->reply);
            $threadUrl = $link ? route('admin.workspace.inbox.index', ['message' => $link->id, 'organization' => $organization->id, 'panel' => request()->boolean('panel') ? 1 : null]) : null;
        @endphp
        <details class="ws-mail-row" data-ws-search-text="{{ $sender }} {{ $email->subject }} {{ \Illuminate\Support\Str::limit($text, 400, '') }}">
            <summary>
                <span class="ws-avatar" style="background: {{ $presenter::avatarColor($sender ?: '?') }}">{{ $presenter::initials($sender ?: '?') }}</span>
                <span class="ws-mail-row-main">
                    <span class="ws-mail-row-top"><b>{{ $sender ?: 'Unknown sender' }}</b>@if ($attachments->isNotEmpty())<span class="ws-muted ws-nowrap">@include('workspace::partials.icon', ['name' => 'paperclip', 'size' => 12]) {{ $attachments->count() }}</span>@endif<time>{{ $email->created_at?->format('M j, Y g:ia') }}</time></span>
                    <span class="ws-mail-row-subject">{{ $email->subject ?: '(No subject)' }}</span>
                    <span class="ws-mail-row-preview">{{ \Illuminate\Support\Str::limit($text, 160) }}</span>
                </span>
            </summary>
            <div class="ws-mail-row-body">
                <p class="ws-muted" style="margin: 0 0 10px; font-size: 12px;">{{ implode(', ', (array) $email->from) }} → {{ implode(', ', (array) $email->reply_to) }}@if (! empty($email->cc)) · cc {{ implode(', ', (array) $email->cc) }}@endif</p>
                <div class="ws-event-body">{!! \Webkul\Workspace\Services\MailText::linked($text ?: 'No text in this email.') !!}</div>
                @if ($attachments->isNotEmpty())
                    <div class="ws-file-chips">
                        @foreach ($attachments as $attachment)
                            @php $url = route('admin.workspace.mail.attachment', [$link->id, $attachment['id']]); @endphp
                            <span class="ws-file-chip">@include('workspace::partials.icon', ['name' => 'paperclip', 'size' => 12])
                                <a href="{{ \Webkul\Workspace\Services\FileResponse::previewable($attachment['name']) ? $url.'?inline=1' : $url }}" target="_blank" rel="noopener">{{ $attachment['name'] }}</a>
                                <a href="{{ $url }}" title="Download" aria-label="Download {{ $attachment['name'] }}">@include('workspace::partials.icon', ['name' => 'download', 'size' => 12])</a>
                            </span>
                        @endforeach
                    </div>
                @endif
                <div class="ws-toolbar" style="margin-top: 12px;">
                    @if ($threadUrl)
                        <a class="ws-btn is-sm" href="{{ $threadUrl }}">@include('workspace::partials.icon', ['name' => 'inbox', 'size' => 13]) Open thread</a>
                        @if ($canEdit)<a class="ws-btn is-sm" href="{{ $threadUrl }}&compose=reply">@include('workspace::partials.icon', ['name' => 'send', 'size' => 13]) Reply</a>@endif
                    @else
                        <a class="ws-btn is-sm" href="{{ route('admin.mail.view', ['route' => collect($email->folders)->first() ?? 'inbox', 'id' => $email->id]) }}" target="_top">Open email</a>
                    @endif
                </div>
            </div>
        </details>
    @empty
        <div class="ws-empty" style="padding: 40px 0;">
            <div class="ws-empty-icon">@include('workspace::partials.icon', ['name' => 'mail', 'size' => 24])</div>
            <p>No emails with this company yet. {{ $mailboxes->isEmpty() ? 'Connect Gmail to see past conversations here.' : 'Emails to or from its contacts show up here automatically.' }}</p>
        </div>
    @endforelse
    <p class="ws-muted ws-tab-note" data-ws-list-empty hidden>No emails match your search.</p>
</div>
