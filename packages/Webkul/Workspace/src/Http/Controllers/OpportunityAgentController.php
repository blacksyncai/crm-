<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Workspace\Ai\Mistral;
use Webkul\Workspace\Ai\OpportunityAgent;
use Webkul\Workspace\Models\BlacksyncFit;

/**
 * The BlackSync opportunity board: every company ranked by how well BlackSync fits it.
 */
class OpportunityAgentController extends Controller
{
    public function __construct(
        protected OrganizationRepository $organizationRepository,
        protected OpportunityAgent $agent
    ) {}

    /**
     * Companies ranked by BlackSync fit.
     */
    public function index(): View
    {
        $band = array_key_exists((string) request('fit'), BlacksyncFit::BANDS) || request('fit') === 'pending' ? request('fit') : null;

        $base = fn () => $this->applyOwnerFilter($this->organizationRepository->getModel()->newQuery(), request('owner'), 'organizations.user_id')
            ->leftJoin('workspace_blacksync_fits as fits', 'fits.organization_id', '=', 'organizations.id')
            ->when(request('q'), fn ($query, $search) => $query->where('organizations.name', 'like', '%'.mb_substr($search, 0, 100).'%'));

        $counts = $base()
            ->selectRaw("coalesce(fits.fit, 'pending') as band, count(*) as total")
            ->groupBy('band')
            ->pluck('total', 'band');

        $organizations = $base()
            ->when($band === 'pending', fn ($query) => $query->whereNull('fits.score'))
            ->when($band && $band !== 'pending', fn ($query) => $query->where('fits.fit', $band))
            ->select('organizations.*', 'fits.score as fit_score', 'fits.fit as fit_band', 'fits.analysis as fit_analysis', 'fits.signals as fit_signals', 'fits.website as fit_website', 'fits.analyzed_at as fit_analyzed_at', 'fits.source as fit_source')
            ->with('user')
            ->orderByRaw('fits.score is null')
            ->orderByDesc('fits.score')
            ->orderBy('organizations.name')
            ->paginate(50)
            ->withQueryString();

        return view('workspace::blacksync.index', [
            'organizations' => $organizations,
            'counts' => $counts,
            'band' => $band,
            'filters' => request()->only(['q', 'owner', 'fit']),
            'aiReady' => app(Mistral::class)->configured(),
        ]);
    }

    /**
     * Analyze one company now.
     */
    public function analyze(int $id): JsonResponse|RedirectResponse
    {
        $organization = $this->organizationRepository->with('persons')->findOrFail($id);

        $this->ensureOwnerVisible($organization->user_id);

        $data = $this->validate(request(), ['website' => 'nullable|string|max:255']);

        $website = bouncer()->hasPermission('workspace.edit') && request()->has('website') ? (string) ($data['website'] ?? '') : null;

        $fit = $this->agent->analyze($organization, $this->currentUser()->id, $website);

        if (! request()->wantsJson()) {
            return redirect()->back()->with('success', trans('workspace::app.blacksync.analyzed', ['score' => $fit->score]));
        }

        return response()->json([
            'message' => trans('workspace::app.blacksync.analyzed', ['score' => $fit->score]),
            'fit' => [
                'score' => $fit->score,
                'fit' => $fit->fit,
                'website' => $fit->website,
                'analysis' => $fit->analysis,
                'source' => $fit->source,
            ],
            'html' => view('workspace::blacksync._card', ['fit' => $fit, 'organization' => $organization])->render(),
        ]);
    }

    /**
     * Queue the next batch of companies for analysis.
     */
    public function scan(): JsonResponse|RedirectResponse
    {
        Artisan::call('workspace:blacksync-scan', ['--limit' => 50]);

        $message = trans('workspace::app.blacksync.scan-queued');

        return request()->wantsJson()
            ? response()->json(['message' => $message])
            : redirect()->back()->with('success', $message);
    }
}
