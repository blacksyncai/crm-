<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Lead\Repositories\LeadRepository;

class SearchController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(
        protected OrganizationRepository $organizationRepository,
        protected PersonRepository $personRepository,
        protected LeadRepository $leadRepository
    ) {}

    /**
     * Global search across leads, contacts and opportunities.
     */
    public function __invoke(): JsonResponse
    {
        $term = trim((string) request('q'));

        if (mb_strlen($term) < 2) {
            return response()->json(['data' => []]);
        }

        $results = [];

        $organizations = $this->scopeOwned($this->organizationRepository->getModel()->newQuery())
            ->where('name', 'like', "%{$term}%")
            ->limit(6)
            ->get();

        foreach ($organizations as $organization) {
            $results[] = [
                'type' => trans('workspace::app.search.lead'),
                'title' => $organization->name,
                'url' => route('admin.workspace.leads.view', $organization->id),
            ];
        }

        $persons = $this->scopeOwned($this->personRepository->getModel()->newQuery())
            ->where(fn ($query) => $query->where('name', 'like', "%{$term}%")->orWhere('emails', 'like', "%{$term}%"))
            ->with('organization')
            ->limit(6)
            ->get();

        foreach ($persons as $person) {
            $results[] = [
                'type' => trans('workspace::app.search.contact'),
                'title' => $person->name,
                'subtitle' => $person->organization?->name,
                'url' => $person->organization_id
                    ? route('admin.workspace.leads.view', $person->organization_id)
                    : route('admin.contacts.persons.view', $person->id),
            ];
        }

        $leads = $this->scopeOwned($this->leadRepository->getModel()->newQuery())
            ->where('title', 'like', "%{$term}%")
            ->with('stage')
            ->limit(6)
            ->get();

        foreach ($leads as $lead) {
            $results[] = [
                'type' => trans('workspace::app.search.opportunity'),
                'title' => $lead->title,
                'subtitle' => $lead->stage?->name,
                'url' => route('admin.leads.view', $lead->id),
            ];
        }

        return response()->json(['data' => $results]);
    }
}
