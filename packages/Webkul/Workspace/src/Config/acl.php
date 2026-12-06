<?php

return [
    [
        'key' => 'workspace',
        'name' => 'workspace::app.acl.title',
        'route' => [
            'admin.workspace.inbox.index',
            'admin.workspace.opportunities.index',
            'admin.workspace.opportunities.list',
            'admin.workspace.leads.index',
            'admin.workspace.leads.view',
            'admin.workspace.contacts.index',
            'admin.workspace.activities.index',
            'admin.workspace.conversations.index',
            'admin.workspace.reports.index',
            'admin.workspace.search',
        ],
        'sort' => 1,
    ], [
        'key' => 'workspace.edit',
        'name' => 'workspace::app.acl.edit',
        'route' => [
            'admin.workspace.leads.store',
            'admin.workspace.leads.status',
            'admin.workspace.leads.mass_status',
            'admin.workspace.opportunities.stage',
            'admin.workspace.activities.store',
            'admin.workspace.activities.complete',
            'admin.workspace.activities.snooze',
            'admin.workspace.conversations.read',
        ],
        'sort' => 1,
    ], [
        'key' => 'workspace.smart_views',
        'name' => 'workspace::app.acl.smart-views',
        'route' => [
            'admin.workspace.smart_views.store',
            'admin.workspace.smart_views.delete',
        ],
        'sort' => 2,
    ],
];
