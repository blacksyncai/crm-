<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\User\Models\RoleProxy;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Contracts\Invitation as InvitationContract;

class Invitation extends Model implements InvitationContract
{
    protected $table = 'workspace_invitations';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'email',
        'name',
        'view_permission',
        'token',
        'role_id',
        'invited_by',
        'user_id',
        'expires_at',
        'accepted_at',
    ];

    /**
     * The hashed token is never exposed.
     *
     * @var array
     */
    protected $hidden = [
        'token',
    ];

    /**
     * Cast the attributes to their respective types.
     *
     * @var array
     */
    protected $casts = [
        'expires_at' => 'datetime',
        'accepted_at' => 'datetime',
    ];

    /**
     * The role the invitee will get.
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(RoleProxy::modelClass());
    }

    /**
     * The user who sent the invitation.
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass(), 'invited_by');
    }

    /**
     * Whether the invitation can still be accepted.
     */
    public function isPending(): bool
    {
        return ! $this->accepted_at && $this->expires_at->isFuture();
    }
}
