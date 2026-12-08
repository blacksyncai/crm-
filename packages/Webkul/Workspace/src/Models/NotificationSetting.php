<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Workspace\Contracts\NotificationSetting as NotificationSettingContract;

class NotificationSetting extends Model implements NotificationSettingContract
{
    protected $table = 'workspace_notification_settings';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'user_id',
        'email_enabled',
        'muted_types',
    ];

    /**
     * Cast the attributes to their respective types.
     *
     * @var array
     */
    protected $casts = [
        'email_enabled' => 'boolean',
        'muted_types' => 'array',
    ];
}
