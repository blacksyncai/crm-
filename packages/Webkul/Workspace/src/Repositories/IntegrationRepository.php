<?php

namespace Webkul\Workspace\Repositories;

use Webkul\Core\Eloquent\Repository;

class IntegrationRepository extends Repository
{
    /**
     * Specify Model class name
     */
    public function model(): string
    {
        return 'Webkul\Workspace\Contracts\Integration';
    }
}
