<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Workspace\Contracts\Subscription as SubscriptionContract;

class Subscription extends Model implements SubscriptionContract
{
    protected $table = 'workspace_subscriptions';

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'period_end' => 'datetime', 'provider_updated_at' => 'datetime'];
}
