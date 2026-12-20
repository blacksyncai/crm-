<?php

namespace Webkul\Workspace\RealEstate\Providers;

use RuntimeException;

class ProviderException extends RuntimeException
{
    public function __construct(string $message, public int $status = 502)
    {
        parent::__construct($message);
    }
}
