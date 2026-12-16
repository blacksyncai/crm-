<section id="lead-files" style="margin:16px;padding:18px;border:1px solid var(--ws-border);border-radius:18px">
<h2>Email, files & documents</h2>
@if($errors->any())<p class="ws-error" role="alert">{{ $errors->first() }}</p>@endif
<p>{{ number_format($emailCount) }} matching emails available. Personal mailbox copies and their attachments are visible only to their mailbox owner.</p>
<div class="ws-toolbar"><a class="ws-btn is-sm" href="{{ route('admin.workspace.inbox.index',['organization'=>$organization->id,'panel'=>request()->boolean('panel')?1:null]) }}">All emails with this lead</a><a class="ws-btn is-sm" href="{{ route('admin.workspace.mailboxes.connect','google') }}" target="_top">Connect Gmail</a><a class="ws-btn is-sm" href="{{ route('admin.workspace.mailboxes.index') }}">Import past emails</a></div>
<details><summary style="cursor:pointer;margin:12px 0">Files & documents</summary>
@foreach($leadDocuments as $document)<p><a class="ws-link" href="{{ route('admin.workspace.documents.download',[$organization->id,$document->id]) }}">{{ $document->title }}</a> <span class="ws-muted">{{ number_format((float)$document->file_size/1024,1) }} KB · {{ $document->created_at?->format('M j, Y') }}</span></p>@endforeach
<h3>Activity files ({{ number_format($activityFiles->total()) }})</h3>
@foreach($activityFiles as $file)<p><a class="ws-link" href="{{ route('admin.workspace.documents.legacy',[$organization->id,$file->id]) }}">{{ $file->name }}</a></p>@endforeach
{{ $activityFiles->links() }}
<h3>Email attachments</h3>
@foreach($emailFiles as $mailLink)@foreach($mailLink->metadata['attachments']??[] as $attachment)<p><a class="ws-link" href="{{ route('admin.workspace.mail.attachment',[$mailLink->id,$attachment['id']]) }}">{{ $attachment['name'] }}</a> <span class="ws-muted">{{ $mailLink->message_subject }} · {{ $mailLink->message_at ? \Carbon\Carbon::parse($mailLink->message_at)->format('M j, Y') : 'Email attachment' }}</span></p>@endforeach @endforeach
{{ $emailFiles->links() }}
@if($canEdit)<form method="POST" action="{{ route('admin.workspace.documents.upload',$organization->id) }}" enctype="multipart/form-data">@csrf<label>Attach a document (up to 5 MB)<input class="ws-input" name="document" type="file" required></label><button class="ws-btn is-sm">Upload document</button></form>@endif
</details></section>
