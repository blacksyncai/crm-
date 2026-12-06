<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Webkul\Admin\Traits\ScopesMailAccess;
use Webkul\Email\Repositories\EmailRepository;

class ConversationController extends Controller
{
    use ScopesMailAccess;

    /**
     * Create a new controller instance.
     */
    public function __construct(protected EmailRepository $emailRepository) {}

    /**
     * Email threads, newest first, with the record each one is linked to.
     */
    public function index(): View
    {
        $folder = in_array(request('folder'), ['inbox', 'sent', 'draft', 'outbox']) ? request('folder') : 'inbox';

        $query = $this->emailRepository->getModel()->newQuery()
            ->whereNull('parent_id')
            ->where('folders', 'like', '%"'.$folder.'"%')
            ->with(['lead', 'person.organization'])
            ->withCount('emails');

        if (($userIds = $this->authorizedUserIds()) !== null) {
            $query
                ->where(fn ($query) => $query->whereNull('lead_id')->orWhereHas('lead', fn ($query) => $query->whereIn('user_id', $userIds)))
                ->where(fn ($query) => $query->whereNull('person_id')->orWhereHas('person', fn ($query) => $query->whereIn('user_id', $userIds)));
        }

        if (request('unread')) {
            $query->where('is_read', 0);
        }

        if ($search = trim((string) request('q'))) {
            $query->where(fn ($query) => $query->where('subject', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
        }

        return view('workspace::conversations.index', [
            'threads' => $query->orderByDesc('updated_at')->paginate(50)->withQueryString(),
            'folder' => $folder,
            'filters' => request()->only(['q', 'unread', 'folder']),
        ]);
    }

    /**
     * Mark a thread read (done in the inbox).
     */
    public function markRead(int $id): JsonResponse
    {
        $email = $this->emailRepository->findOrFail($id);

        if (! $this->isMailInScope($email, $this->authorizedUserIds())) {
            abort(401, trans('admin::app.errors.unauthorized'));
        }

        $email->update(['is_read' => request()->has('is_read') ? (int) request()->boolean('is_read') : 1]);

        return response()->json(['message' => trans('workspace::app.conversations.marked-read')]);
    }
}
