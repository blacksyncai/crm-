<?php

namespace Webkul\Workspace\DataGrids;

use Illuminate\Database\Query\Builder;
use Webkul\Admin\DataGrids\Mail\EmailDataGrid;

class PrivateEmailDataGrid extends EmailDataGrid
{
    public function prepareQueryBuilder(): Builder
    {
        $query = parent::prepareQueryBuilder();
        $user = auth()->guard('user')->user() ?? auth()->user();
        if ($user) {
            // This legacy grid uses the query builder, so the Email model's mailbox-owner scope does not apply.
            $query->whereNotExists(fn ($links) => $links->selectRaw('1')->from('workspace_mail_links')->join('workspace_connections', 'workspace_connections.id', '=', 'workspace_mail_links.connection_id')->whereColumn('workspace_mail_links.email_id', 'emails.id')->where('workspace_connections.user_id', '!=', $user->id));
        }

        return $query;
    }
}
