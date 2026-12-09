<?php

return [
    'brand' => [
        'name' => env('WORKSPACE_BRAND_NAME', 'BlackSync CRM'),
    ],

    /*
    |--------------------------------------------------------------------------
    | AI assistant
    |--------------------------------------------------------------------------
    |
    | Lead briefs, email drafts and note clean-up use Mistral's chat API.
    | Leave MISTRAL_API_KEY empty to hide the AI features.
    |
    */
    'ai' => [
        'key' => env('MISTRAL_API_KEY'),
        'model' => env('MISTRAL_MODEL', 'mistral-large-latest'),
        'url' => env('MISTRAL_API_URL', 'https://api.mistral.ai/v1'),
        'timeout' => (int) env('MISTRAL_TIMEOUT', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Email delivery
    |--------------------------------------------------------------------------
    |
    | With RESEND_API_KEY set, system mail and the workspace sender use
    | Resend's HTTPS API. Connected personal mailboxes use their provider.
    |
    */
    'resend' => [
        'key' => env('RESEND_API_KEY'),
        'host' => env('RESEND_SMTP_HOST', 'smtp.resend.com'),
        'port' => (int) env('RESEND_SMTP_PORT', 465),
    ],

    /*
    |--------------------------------------------------------------------------
    | Sync
    |--------------------------------------------------------------------------
    */
    'sync' => [
        // Minutes between automatic syncs of each connected CRM.
        'interval' => (int) env('WORKSPACE_SYNC_INTERVAL', 60),

        // Queue that imports run on; give it its own worker in production.
        'queue' => env('WORKSPACE_SYNC_QUEUE', 'default'),

        // Items per page requested from provider APIs.
        'page_size' => 100,
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    |
    | Email notifications go out when Resend is configured. Set
    | WORKSPACE_EMAIL_NOTIFICATIONS to true or false to force it either way.
    |
    */
    'notifications' => [
        'email' => env('WORKSPACE_EMAIL_NOTIFICATIONS'),

        // Minutes before a task or meeting is due to send a reminder.
        'reminder_minutes' => (int) env('WORKSPACE_REMINDER_MINUTES', 15),
    ],

    'invitations' => [
        'expires_days' => 7,
    ],
];
