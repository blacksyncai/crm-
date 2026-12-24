<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Contact\Models\OrganizationProxy;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Contracts\BlacksyncFit as BlacksyncFitContract;

class BlacksyncFit extends Model implements BlacksyncFitContract
{
    /**
     * Fit bands, best first, with the lowest score in each.
     */
    public const BANDS = ['hot' => 75, 'warm' => 50, 'cold' => 25, 'none' => 0];

    protected $table = 'workspace_blacksync_fits';

    protected $primaryKey = 'organization_id';

    public $incrementing = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'organization_id',
        'website',
        'score',
        'fit',
        'analysis',
        'signals',
        'source',
        'error',
        'analyzed_at',
        'analyzed_by',
        'hot_at',
        'hot_digested_at',
    ];

    /**
     * Cast the attributes to their respective types.
     *
     * @var array
     */
    protected $casts = [
        'analysis' => 'array',
        'signals' => 'array',
        'score' => 'integer',
        'analyzed_at' => 'datetime',
        'hot_at' => 'datetime',
        'hot_digested_at' => 'datetime',
    ];

    /**
     * The band a score falls in.
     */
    public static function band(?int $score): ?string
    {
        if ($score === null) {
            return null;
        }

        foreach (self::BANDS as $band => $minimum) {
            if ($score >= $minimum) {
                return $band;
            }
        }

        return 'none';
    }

    /**
     * The company this fit is about.
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(OrganizationProxy::modelClass(), 'organization_id');
    }

    /**
     * Who ran the last analysis; null when the scheduled scan did.
     */
    public function analyzer(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass(), 'analyzed_by');
    }
}
