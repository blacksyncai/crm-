<?php

namespace Webkul\Workspace\Repositories;

use Webkul\Core\Eloquent\Repository;

class SmartViewRepository extends Repository
{
    /**
     * Specify Model class name
     */
    public function model(): string
    {
        return 'Webkul\Workspace\Contracts\SmartView';
    }

    /**
     * Smart views visible to a user, pinned first.
     */
    public function forUser(int $userId)
    {
        return $this->getModel()->newQuery()
            ->where('user_id', $userId)
            ->orderByDesc('is_pinned')
            ->orderBy('name')
            ->get();
    }

    /**
     * One of the user's own smart views, or null.
     */
    public function findForUser(?int $id, int $userId)
    {
        if (! $id) {
            return null;
        }

        return $this->getModel()->newQuery()->where('user_id', $userId)->find($id);
    }
}
