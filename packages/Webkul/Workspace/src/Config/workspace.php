<?php

return [
    'nango' => [
        'secret' => env('NANGO_SECRET_KEY'),
        'development' => env('NANGO_SECRET_KEY_DEV'),
    ],
    // Skip tracing (owner phones and emails) through DataSkip. Only the BlackSync workspace uses this key; each paid pull
    // needs the passcode, kept here only as a hash.
    // Who may open the Admin console (every workspace, its team, contacts and deals). Comma-separated emails.
    'owner_emails' => array_values(array_filter(array_map(fn ($e) => mb_strtolower(trim($e)), explode(',', (string) env('WORKSPACE_OWNER_EMAILS', 'hamza@blacksync.ai'))))),

    'dataskip' => [
        'key' => env('DATASKIP_API_KEY'),
        'passcode_hash' => env('SKIPTRACE_PASSCODE_HASH'),
    ],

    'clerk' => [
        'publishable_key' => env('CLERK_PUBLISHABLE_KEY'),
        'secret_key' => env('CLERK_SECRET_KEY'),
        'migration_from' => env('CLERK_MIGRATION_FROM'),
        'migration_to' => env('CLERK_MIGRATION_TO'),
        'migration_until' => env('CLERK_MIGRATION_UNTIL'),
    ],

    /*
    | Provider credentials from deployment variables: Google (Gmail) and Microsoft
    | (Outlook) OAuth apps and the Plivo account. When set, these take precedence
    | over keys saved in Settings. The Plivo caller ID is chosen in the CRM.
    */
    'mailboxes' => [
        'plivo' => [
            'auth_id' => env('PLIVO_AUTH_ID'),
            'auth_token' => env('PLIVO_AUTH_TOKEN'),
        ],
        'google' => [
            'client_id' => env('GOOGLE_CLIENT_ID'),
            'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        ],
        'microsoft' => [
            'client_id' => env('MICROSOFT_CLIENT_ID'),
            'client_secret' => env('MICROSOFT_CLIENT_SECRET'),
        ],
    ],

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
    'timezone' => [
        // Each person sees their own zone once the database stores UTC (workspace:timezone go).
        'per_user' => (bool) env('WORKSPACE_USER_TIMEZONES', false),
        // For anyone whose browser hasn't told us their zone yet.
        'default' => env('WORKSPACE_DEFAULT_TIMEZONE', 'America/New_York'),
    ],

    'voice' => [
        'deepgram_key' => env('DEEPGRAM_API_KEY'),
        'deepgram_model' => env('DEEPGRAM_MODEL', 'nova-3'),
        // Jarvis speaks with Deepgram Aura-2 when the key is set: Draco is a warm British baritone.
        'deepgram_voice' => env('DEEPGRAM_VOICE', 'aura-2-draco-en'),
        'cartesia_key' => env('CARTESIA_API_KEY'),
        'cartesia_voice' => env('CARTESIA_VOICE_ID', '30894953-bcce-41fe-892c-15ce19c843ff'),
        'cartesia_model' => env('CARTESIA_MODEL', 'sonic-3.5'),
    ],

    'ai' => [
        'key' => env('MISTRAL_API_KEY'),
        'model' => env('MISTRAL_MODEL', 'mistral-medium-latest'),
        'url' => env('MISTRAL_API_URL', 'https://api.mistral.ai/v1'),
        'timeout' => (int) env('MISTRAL_TIMEOUT', 60),
        'transcribe_model' => env('MISTRAL_TRANSCRIBE_MODEL', 'voxtral-mini-latest'),
        // Jarvis's agent loop: the strongest tool-calling model, a step cap and a token budget per request.
        'agent_model' => env('JARVIS_MODEL', 'mistral-large-latest'),
        // Jarvis on screen: a fast model that does not reason at length, so each step takes about a second, not ten.
        'pilot_model' => env('JARVIS_PILOT_MODEL', 'mistral-medium-latest'),
        'agent_steps' => (int) env('JARVIS_MAX_STEPS', 12),
        'agent_token_budget' => (int) env('JARVIS_TOKEN_BUDGET', 120000),
        'agent_timeout' => (int) env('JARVIS_TIMEOUT', 45),
        'agent_web' => (bool) env('JARVIS_WEB', true),
        // Web search through Mistral's web_search tool (about $0.03 a search): a daily cap for the whole app.
        'search_model' => env('JARVIS_SEARCH_MODEL', 'mistral-medium-latest'),
        'search_daily_limit' => (int) env('JARVIS_SEARCH_DAILY_LIMIT', 40),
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

    /*
    |--------------------------------------------------------------------------
    | BlackSync opportunity agent
    |--------------------------------------------------------------------------
    |
    | Scores every company on how well it fits BlackSync, works out where
    | BlackSync would plug into its stack, and writes the pitch angle. Uses
    | the company's CRM history, its website and Mistral (when configured).
    |
    */
    'blacksync' => [
        'website' => env('BLACKSYNC_WEBSITE', 'https://www.blacksync.ai'),

        // What we sell, as the agent should understand it. Override to retune the scoring.
        'profile' => env('BLACKSYNC_PROFILE', 'BlackSync AI (blacksync.ai) runs AI phone agents for businesses. '
            .'The agents call new leads within seconds of an inquiry (speed to lead), answer inbound calls 24/7 so no call is missed, '
            .'qualify callers, book appointments onto calendars, follow up and reactivate old or cold leads in bulk outbound campaigns, '
            .'and log every call, transcript and outcome back into the CRM. Lead Finder finds owner phone numbers for property addresses; '
            .'Radar watches a connected CRM and picks who to call right now. BlackSync connects to CRMs such as Close, HubSpot, '
            .'GoHighLevel, Pipedrive, Salesforce and Follow Up Boss, and to calendars, web forms and phone numbers. '
            .'Best customers: businesses that live on the phone and get a steady flow of inbound leads or have a large lead database: '
            .'real estate teams and brokerages, mortgage, insurance, home services and contractors, solar, roofing, HVAC, legal intake, '
            .'medical and dental clinics, med spas, auto dealers, property management and agencies that serve them.'),

        // Days before a company is analyzed again by the scheduled scan.
        'stale_days' => (int) env('BLACKSYNC_RESCAN_DAYS', 14),

        // Companies the scheduled scan analyzes per run.
        'batch' => (int) env('BLACKSYNC_SCAN_BATCH', 25),

        // Fetch company websites for signals (forms, chat widgets, booking, CRM pixels).
        'scan_websites' => (bool) env('BLACKSYNC_SCAN_WEBSITES', true),
    ],

    'invitations' => [
        'expires_days' => 7,
    ],

    /*
    | Self-serve workspaces: STRIPE_SECRET overrides the Stripe account connected
    | in the main CRM for charging workspace subscriptions.
    */
    'saas' => [
        'stripe_secret' => env('STRIPE_SECRET'),
    ],

    /*
    | Real Estate workspace (map, property intelligence, deal analysis). Set REAL_ESTATE_ENABLED=false to hide it.
    | Provider keys are added in Settings → Property data (or RENTCAST_API_KEY, MAPTILER_KEY, GOOGLE_MAP_TILES_KEY).
    */
    'real_estate' => [
        'enabled' => (bool) env('REAL_ESTATE_ENABLED', true),
        'keys' => [
            'rentcast' => env('RENTCAST_API_KEY'),
            'maptiler' => env('MAPTILER_KEY'),
            'google_3d' => env('GOOGLE_MAP_TILES_KEY'),
            'regrid' => env('REGRID_TOKEN'),
            'hud' => env('HUD_API_TOKEN'),
        ],
        // Python with HomeHarvest (blacksyncai/lead-finder-re) installed; the Dockerfile puts it here.
        'homeharvest' => ['python' => env('HOMEHARVEST_PYTHON', '/opt/homeharvest/bin/python')],
    ],
];
