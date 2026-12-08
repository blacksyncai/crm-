<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Contracts\AiBrief as AiBriefContract;

class AiBrief extends Model implements AiBriefContract
{
    protected $table = 'workspace_ai_briefs';

    protected $primaryKey = 'organization_id';

    public $incrementing = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'organization_id',
        'content',
        'generated_by',
    ];

    /**
     * Cast the attributes to their respective types.
     *
     * @var array
     */
    protected $casts = [
        'content' => 'array',
    ];

    /**
     * The user who generated the brief.
     */
    public function generator(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass(), 'generated_by');
    }
}
