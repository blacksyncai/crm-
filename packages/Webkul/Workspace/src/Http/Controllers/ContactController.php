<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Workspace\Repositories\IndustryRepository;
use Webkul\Workspace\Repositories\SmartViewRepository;

class ContactController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(
        protected PersonRepository $personRepository,
        protected SmartViewRepository $smartViewRepository
    ) {}

    /**
     * Every contact, with its company.
     */
    public function index(): View
    {
        $query = $this->personRepository->getModel()->newQuery()
            ->select('persons.*')
            ->with(['organization', 'user']);

        $this->applyOwnerFilter($query, request('owner'));
        app(IndustryRepository::class)->filterRelated($query, 'person', request('industry'));

        if ($search = trim((string) request('q'))) {
            $query->where(function ($query) use ($search) {
                $query->where('persons.name', 'like', "%{$search}%")
                    ->orWhere('persons.emails', 'like', "%{$search}%")
                    ->orWhere('persons.contact_numbers', 'like', "%{$search}%")
                    ->orWhere('persons.job_title', 'like', "%{$search}%")
                    ->orWhereHas('organization', fn ($query) => $query->where('name', 'like', "%{$search}%"));
            });
        }

        if (request('has') === 'email') {
            $query->where('persons.emails', 'like', '%@%');
        } elseif (request('has') === 'phone') {
            $query->where('persons.contact_numbers', 'like', '%value%');
        }

        $sort = in_array(request('sort'), ['name', 'created']) ? request('sort') : 'name';

        $direction = request('direction') === 'desc' ? 'desc' : 'asc';

        $persons = $query
            ->orderBy($sort === 'name' ? 'persons.name' : 'persons.created_at', $direction)
            ->paginate(50)
            ->withQueryString();

        $ids = $persons->pluck('id')->all();

        $lastActivity = empty($ids) ? [] : DB::table('person_activities')
            ->join('activities', 'activities.id', '=', 'person_activities.activity_id')
            ->whereIn('person_activities.person_id', $ids)
            ->groupBy('person_activities.person_id')
            ->selectRaw('person_activities.person_id as person_id, max(activities.created_at) as last_at')
            ->pluck('last_at', 'person_id')
            ->all();

        return view('workspace::contacts.index', [
            'persons' => $persons,
            'lastActivity' => $lastActivity,
            'filters' => request()->only(['q', 'owner', 'has']),
            'sort' => $sort,
            'direction' => $direction,
            'smartView' => $this->smartViewRepository->findForUser((int) request('view'), $this->currentUser()->id),
        ]);
    }
}
