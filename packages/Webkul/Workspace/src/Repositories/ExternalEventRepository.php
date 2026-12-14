<?php

namespace Webkul\Workspace\Repositories;

use Webkul\Core\Eloquent\Repository;

class ExternalEventRepository extends Repository
{
    public function model(): string
    {
        return 'Webkul\Workspace\Contracts\ExternalEvent';
    }
}
