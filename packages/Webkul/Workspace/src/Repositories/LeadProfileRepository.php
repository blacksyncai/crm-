<?php

namespace Webkul\Workspace\Repositories;

use Webkul\Core\Eloquent\Repository;

class LeadProfileRepository extends Repository
{
    public function model(): string
    {
        return 'Webkul\Workspace\Contracts\LeadProfile';
    }
}
