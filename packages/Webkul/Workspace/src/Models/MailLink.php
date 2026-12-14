<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Workspace\Contracts\MailLink as MailLinkContract;

class MailLink extends Model implements MailLinkContract
{
    protected $table = 'workspace_mail_links';

    protected $fillable = ['connection_id', 'email_id', 'remote_id', 'remote_thread_id', 'metadata'];

    protected $casts = ['metadata' => 'array'];
}
