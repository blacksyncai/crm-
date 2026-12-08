<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Webkul\Admin\Repositories\NotificationRepository;
use Webkul\Workspace\Notifications\Notifier;
use Webkul\Workspace\Services\Presenter;

class NotificationController extends Controller
{
    public function __construct(protected NotificationRepository $notificationRepository) {}

    /**
     * The notification centre, or the bell's feed as JSON.
     */
    public function index(): View|JsonResponse
    {
        $userId = $this->currentUser()->id;

        if (request()->wantsJson()) {
            return response()->json([
                'unread' => $this->notificationRepository->unreadCount($userId),
                'items' => $this->query()->limit(15)->get()->map(fn ($notification) => $this->present($notification)),
            ]);
        }

        $notifications = $this->query()
            ->when(request('filter') === 'unread', fn ($query) => $query->where('is_read', false))
            ->paginate(30)
            ->withQueryString();

        return view('workspace::notifications.index', [
            'notifications' => $notifications,
            'unread' => $this->notificationRepository->unreadCount($userId),
            'filter' => request('filter') === 'unread' ? 'unread' : 'all',
        ]);
    }

    /**
     * The unread count, polled by the bell.
     */
    public function count(): JsonResponse
    {
        $latest = $this->query()->where('is_read', false)->first();

        return response()->json([
            'unread' => $this->notificationRepository->unreadCount($this->currentUser()->id),
            'latest' => $latest ? $this->present($latest) : null,
        ]);
    }

    /**
     * Mark one notification read and open what it is about.
     */
    public function read(int $id): JsonResponse|RedirectResponse
    {
        $notification = $this->query()->whereKey($id)->firstOrFail();

        $notification->update(['is_read' => true]);

        if (request()->wantsJson()) {
            return response()->json(['message' => trans('workspace::app.notifications.marked-read')]);
        }

        $url = $notification->route;

        return $url && $this->isLocal($url) ? redirect()->to($url) : redirect()->route('admin.workspace.notifications.index');
    }

    /**
     * Mark everything read.
     */
    public function readAll(): JsonResponse|RedirectResponse
    {
        $this->query()->where('is_read', false)->update(['is_read' => true]);

        if (request()->wantsJson()) {
            return response()->json(['message' => trans('workspace::app.notifications.all-read')]);
        }

        session()->flash('success', trans('workspace::app.notifications.all-read'));

        return redirect()->back();
    }

    /**
     * The signed-in user's notifications, newest first.
     */
    protected function query()
    {
        return $this->notificationRepository->getModel()->newQuery()
            ->where('user_id', $this->currentUser()->id)
            ->orderByDesc('id');
    }

    /**
     * A notification as the bell shows it.
     */
    protected function present($notification): array
    {
        $type = Notifier::typeOf($notification);

        return [
            'id' => $notification->id,
            'type' => $type,
            'icon' => Notifier::icon($type),
            'title' => $notification->title,
            'body' => $notification->description,
            'url' => route('admin.workspace.notifications.read', $notification->id),
            'time' => Presenter::ago($notification->created_at),
            'read' => (bool) $notification->is_read,
        ];
    }

    /**
     * Only follow links into this application.
     */
    protected function isLocal(string $url): bool
    {
        return str_starts_with($url, '/') && ! str_starts_with($url, '//')
            || parse_url($url, PHP_URL_HOST) === request()->getHost()
            || parse_url($url, PHP_URL_HOST) === parse_url(config('app.url'), PHP_URL_HOST);
    }
}
