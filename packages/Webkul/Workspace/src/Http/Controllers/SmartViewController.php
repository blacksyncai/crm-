<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Webkul\Workspace\Repositories\SmartViewRepository;

class SmartViewController extends Controller
{
    /**
     * Filters a smart view may store, per entity.
     */
    public const FILTERS = [
        'leads' => ['channel', 'focus', 'match', 'q', 'status', 'owner', 'sort', 'direction', 'industry', 'tag', 'source', 'acquired_from', 'acquired_to', 'contacted_before', 'followup_before', 'score_min', 'product_interest', 'lifecycle'],
        'contacts' => ['industry', 'q', 'owner', 'has', 'sort', 'direction'],
        'opportunities' => ['channel', 'q', 'owner', 'close', 'pipeline', 'stage', 'sort', 'direction', 'industry'],
    ];

    /**
     * Create a new controller instance.
     */
    public function __construct(protected SmartViewRepository $smartViewRepository) {}

    /**
     * Save the current filters as a smart view, pinned to the sidebar.
     */
    public function store(): JsonResponse|RedirectResponse
    {
        $data = $this->validate(request(), [
            'name' => 'required|string|max:100',
            'entity' => 'required|in:'.implode(',', array_keys(self::FILTERS)),
            'filters' => 'nullable|array',
        ]);

        $filters = collect($data['filters'] ?? [])
            ->only(self::FILTERS[$data['entity']])
            ->filter(fn ($value) => $value !== null && $value !== '' && $value !== [])
            ->all();

        $view = $this->smartViewRepository->create([
            'name' => $data['name'],
            'entity' => $data['entity'],
            'filters' => $filters,
            'is_pinned' => true,
            'user_id' => $this->currentUser()->id,
        ]);

        if (request()->wantsJson()) {
            return response()->json([
                'message' => trans('workspace::app.smart-views.saved'),
                'url' => $view->url(),
            ]);
        }

        session()->flash('success', trans('workspace::app.smart-views.saved'));

        return redirect()->to($view->url());
    }

    /**
     * Delete one of the user's smart views.
     */
    public function destroy(int $id): JsonResponse|RedirectResponse
    {
        $view = $this->smartViewRepository->findOrFail($id);

        if ($view->user_id !== $this->currentUser()->id) {
            abort(401, trans('admin::app.errors.unauthorized'));
        }

        $view->delete();

        if (request()->wantsJson()) {
            return response()->json(['message' => trans('workspace::app.smart-views.deleted')]);
        }

        session()->flash('success', trans('workspace::app.smart-views.deleted'));

        return redirect()->route($view->entity === 'intelligent' ? 'admin.workspace.intelligent.index' : 'admin.workspace.leads.index');
    }
}
