<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Workspace\Contracts\Receipt as ReceiptContract;

class Receipt extends Model implements ReceiptContract
{
    protected $table = 'workspace_receipts';

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'paid_at' => 'datetime'];
}
