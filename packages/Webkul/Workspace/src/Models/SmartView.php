<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Contracts\SmartView as SmartViewContract;

class SmartView extends Model implements SmartViewContract
{
    protected $table = 'workspace_smart_views';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'entity',
        'filters',
        'is_pinned',
        'user_id',
    ];

    /**
     * Cast the attributes to their respective types.
     *
     * @var array
     */
    protected $casts = [
        'filters' => 'array',
        'is_pinned' => 'boolean',
    ];

    /**
     * The user that owns the smart view.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass());
    }

    /**
     * The workspace URL that re-runs this view.
     */
    public function url(): string
    {
        if ($this->entity === 'intelligent') {
            return route('admin.workspace.intelligent.index', ['list'=>$this->id]);
        }

        $routes = [
            'leads' => 'admin.workspace.leads.index',
            'contacts' => 'admin.workspace.contacts.index',
            'opportunities' => 'admin.workspace.opportunities.list',
        ];

        return route($routes[$this->entity] ?? 'admin.workspace.leads.index', array_merge(
            $this->filters ?? [],
            ['view' => $this->id]
        ));
    }
}
