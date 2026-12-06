<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\DB;
use Webkul\Contact\Models\PersonProxy;
use Webkul\Lead\Models\LeadProxy;

class Controller extends BaseController
{
    use ValidatesRequests;

    /**
     * The signed-in user.
     */
    protected function currentUser()
    {
        return auth()->guard('user')->user();
    }

    /**
     * User ids the signed-in user may see, or null for global access.
     */
    protected function authorizedUserIds(): ?array
    {
        return bouncer()->getAuthorizedUserIds();
    }

    /**
     * Limit a query on a table with a `user_id` owner column to the user's data scope.
     */
    protected function scopeOwned(Builder $query, string $column = 'user_id'): Builder
    {
        if (($userIds = $this->authorizedUserIds()) !== null) {
            $query->whereIn($query->getModel()->qualifyColumn($column), $userIds);
        }

        return $query;
    }

    /**
     * Abort when a record owner is outside the signed-in user's data scope.
     */
    protected function ensureOwnerVisible(?int $ownerId): void
    {
        $userIds = $this->authorizedUserIds();

        if ($userIds !== null && ! in_array($ownerId, $userIds)) {
            abort(401, trans('admin::app.errors.unauthorized'));
        }
    }

    /**
     * Apply an owner filter from the request (`me`, `all` or a user id) inside the data scope.
     */
    protected function applyOwnerFilter(Builder $query, ?string $owner, string $column = 'user_id'): Builder
    {
        $this->scopeOwned($query, $column);

        if ($owner === 'me') {
            $query->where($query->getModel()->qualifyColumn($column), $this->currentUser()->id);
        } elseif ($owner && ctype_digit($owner)) {
            $query->where($query->getModel()->qualifyColumn($column), (int) $owner);
        }

        return $query;
    }

    /**
     * Load the contacts and opportunities linked to activities.
     *
     * Persons and leads carry custom attributes that shadow Eloquent's `pivot`
     * attribute, so `with(['persons', 'leads'])` cannot match pivot rows; the
     * links are read from the pivot tables and set as relations instead.
     */
    protected function loadActivityLinks(iterable $activities): void
    {
        $activities = collect($activities);

        $ids = $activities->pluck('id')->all();

        if (empty($ids)) {
            return;
        }

        $personLinks = DB::table('person_activities')->whereIn('activity_id', $ids)->get()->groupBy('activity_id');

        $leadLinks = DB::table('lead_activities')->whereIn('activity_id', $ids)->get()->groupBy('activity_id');

        $persons = PersonProxy::modelClass()::query()
            ->with('organization')
            ->whereIn('id', $personLinks->flatten()->pluck('person_id')->unique()->all() ?: [0])
            ->get()
            ->keyBy('id');

        $leads = LeadProxy::modelClass()::query()
            ->with(['person.organization', 'stage'])
            ->whereIn('id', $leadLinks->flatten()->pluck('lead_id')->unique()->all() ?: [0])
            ->get()
            ->keyBy('id');

        foreach ($activities as $activity) {
            $activity->setRelation('persons', new EloquentCollection(
                collect($personLinks->get($activity->id, []))->map(fn ($link) => $persons->get($link->person_id))->filter()->values()->all()
            ));

            $activity->setRelation('leads', new EloquentCollection(
                collect($leadLinks->get($activity->id, []))->map(fn ($link) => $leads->get($link->lead_id))->filter()->values()->all()
            ));
        }
    }
}
