<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Webkul\Activity\Repositories\FileRepository;
use Webkul\Lead\Models\LeadProxy;
use Webkul\Workspace\Repositories\RecordRepository;

class LeadDocumentController extends Controller
{
    public function upload(int $id)
    {
        abort_unless(bouncer()->hasPermission('workspace.edit'), 403);
        app(PlatformController::class)->organization($id);
        $data = request()->validate(['document' => 'required|file|max:5120|mimes:pdf,doc,docx,xls,xlsx,csv,txt,ppt,pptx,jpg,jpeg,png,webp,heic,rtf,zip']);
        $file = $data['document'];
        app(RecordRepository::class)->create(['kind' => 'document', 'organization_id' => $id, 'user_id' => $this->currentUser()->id, 'title' => mb_substr(basename($file->getClientOriginalName()), 0, 255), 'status' => 'available', 'data' => ['content' => Crypt::encryptString(base64_encode($file->getContent())), 'size' => $file->getSize(), 'mime' => $file->getMimeType()]]);

        return back()->with('success', 'Document added to this lead.');
    }

    public function download(int $id, int $documentId)
    {
        app(PlatformController::class)->organization($id);
        $record = app(RecordRepository::class)->getModel()->where('kind', 'document')->where('organization_id', $id)->findOrFail($documentId);
        $name = str_replace(["\r", "\n", '"', '/', '\\'], '_', basename($record->title));
        $body = base64_decode(Crypt::decryptString($record->data['content']), true);
        abort_if($body === false, 404);

        return response($body, 200, ['Content-Type' => 'application/octet-stream', 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private,no-store']);
    }

    public function legacy(int $id, int $legacyFileId)
    {
        $organization = app(PlatformController::class)->organization($id);
        $personIds = $organization->persons()->pluck('id');
        $leadIds = LeadProxy::modelClass()::whereIn('person_id', $personIds)->pluck('id');
        $record = app(FileRepository::class)->getModel()->whereKey($legacyFileId)->whereHas('activity', fn ($q) => $q->where(function ($q) use ($id, $personIds, $leadIds) {
            $q->whereHas('persons', fn ($p) => $p->whereIn('persons.id', $personIds))->orWhereHas('leads', fn ($l) => $l->whereIn('leads.id', $leadIds))->orWhereIn('activities.id', DB::table('workspace_organization_activities')->where('organization_id', $id)->select('activity_id'));
        }))->firstOrFail();
        abort_unless(Storage::exists($record->path), 404);

        return Storage::download($record->path, basename($record->name), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private,no-store']);
    }
}
