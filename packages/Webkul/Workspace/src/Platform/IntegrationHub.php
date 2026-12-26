<?php

namespace Webkul\Workspace\Platform;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Http\Middleware\BlacksyncApiToken;
use Webkul\Workspace\RealEstate\Providers\Registry;
use Webkul\Workspace\Services\Plivo;
use Webkul\Workspace\Services\Twilio;

/**
 * One list of every tool a workspace can plug in, each with a plain status read from what is stored here.
 * It never calls an outside service, so the page stays fast.
 */
class IntegrationHub
{
    public function cards(int $userId, bool $isAdmin, bool $isMain): array
    {
        $count = fn (string $kind, ?callable $where = null) => rescue(function () use ($kind, $where) {
            $q = DB::table('workspace_connections')->where('kind', $kind);
            if ($where) {
                $where($q);
            }

            return $q->count();
        }, 0, false);
        $tokens = rescue(fn () => DB::table('workspace_connections')->where('kind', 'mcp_token')->get(['data']), collect(), false);
        $restKeys = $tokens->filter(fn ($r) => empty(json_decode($r->data ?? '[]', true)['client_id']))->count();
        $aiClients = $tokens->count() - $restKeys;
        $appTokens = rescue(fn () => DB::table('workspace_connections')->where('kind', BlacksyncApiToken::KIND)->get(['data']), collect(), false);
        $appUsed = $appTokens->map(fn ($r) => json_decode($r->data ?? '[]', true)['last_used_at'] ?? null)->filter()->max();
        $native = $count('native');
        $mail = $count('mailbox', fn ($q) => $q->where('user_id', $userId)->where('status', 'connected'));
        $google = $count('mailbox', fn ($q) => $q->where('user_id', $userId)->where('provider', 'google')->where('status', 'connected'));
        $calCom = $count('ingestion', fn ($q) => $q->where('provider', 'cal_com')->where('user_id', $userId)->where('status', '!=', 'disconnected'));
        $calendly = $count('ingestion', fn ($q) => $q->where('provider', 'calendly')->where('user_id', $userId)->where('status', '!=', 'disconnected'));
        $billing = $count('billing', fn ($q) => $q->where('status', '!=', 'disconnected'));
        $texting = rescue(fn () => app(Twilio::class)->sends(), false, false);
        $forms = $count('ingestion', fn ($q) => $q->where('provider', 'website'));
        $crms = rescue(fn () => DB::table('workspace_integrations')->count(), 0, false);
        $plivo = rescue(fn () => app(Plivo::class)->configured(), false, false);
        $property = $count(Registry::KIND);
        $drive = $count(GoogleDrive::KIND);
        $lists = rescue(fn () => DB::table('workspace_records')->where('kind', DriveSync::KIND)->get(['status']), collect(), false);

        $cards = [
            ['key' => 'blacksync', 'icon' => 'sparkles', 'group' => 'Calling', 'name' => 'BlackSync AI', 'blurb' => 'AI phone agents. Every call lands on the lead with its recording, summary and next step.',
                'on' => $native > 0 || $appTokens->isNotEmpty(),
                'status' => $native > 0 ? 'Connected' : ($appTokens->isNotEmpty() ? ($appUsed ? 'Receiving calls · last '.Carbon::createFromTimestamp($appUsed)->diffForHumans() : 'Token created, no calls yet') : 'Not connected'),
                'route' => $isMain ? route('admin.workspace.blacksync_ai.index') : route('admin.workspace.api.index').'#blacksync', 'admin' => true],
            ['key' => 'email', 'logo' => 'gmail', 'logo2' => 'microsoftoutlook', 'group' => 'Email', 'name' => 'Gmail or Outlook', 'blurb' => 'Your inbox inside the CRM. Emails file themselves on the right lead.',
                'on' => $mail > 0, 'status' => $mail ? $mail.' '.str('mailbox')->plural($mail).' connected' : 'Not connected', 'route' => route('admin.workspace.mailboxes.index'), 'admin' => false],
            ['key' => 'gcal', 'logo' => 'googlecalendar', 'group' => 'Calendar & booking', 'name' => 'Google Calendar', 'blurb' => 'Your meetings on the CRM calendar, both ways. Comes with your Google account.',
                'on' => $google > 0, 'status' => $google ? 'Connected' : 'Not connected', 'route' => route('admin.workspace.calendar_apps.index').'#google', 'admin' => false],
            ['key' => 'calcom', 'logo' => 'caldotcom', 'group' => 'Calendar & booking', 'name' => 'Cal.com', 'blurb' => 'Bookings become leads and meetings. Book open times right from a lead.',
                'on' => $calCom > 0, 'status' => $calCom ? 'Connected' : 'Not connected', 'route' => route('admin.workspace.calendar_apps.index').'#cal-com', 'admin' => false],
            ['key' => 'calendly', 'logo' => 'calendly', 'group' => 'Calendar & booking', 'name' => 'Calendly', 'blurb' => 'Bookings become leads and meetings. Send your link from any lead, already filled in.',
                'on' => $calendly > 0, 'status' => $calendly ? 'Connected' : 'Not connected', 'route' => route('admin.workspace.calendar_apps.index').'#calendly', 'admin' => false],
            ['key' => 'texting', 'logo' => 'twilio', 'group' => 'Calling', 'name' => 'Texting', 'blurb' => 'Text leads from the CRM with your own Twilio number. Replies land on the lead.',
                'on' => (bool) $texting, 'status' => $texting ? 'Ready' : 'Not set up', 'route' => route('admin.workspace.texting.index'), 'admin' => true],
            ['key' => 'payments', 'logo' => 'stripe', 'logo2' => 'square', 'group' => 'Payments', 'name' => 'Stripe or Square', 'blurb' => 'See who paid and what they owe on each customer. Read-only.',
                'on' => $billing > 0, 'status' => $billing ? 'Connected' : 'Not connected', 'route' => route('admin.workspace.billing.index'), 'admin' => true],
            ['key' => 'phone', 'icon' => 'phone', 'group' => 'Calling', 'name' => 'Phone numbers', 'blurb' => 'Call and text from the CRM with your own number.',
                'on' => $plivo, 'status' => $plivo ? 'Ready' : 'Not set up', 'route' => route('admin.workspace.phone_numbers.index'), 'admin' => true],
            ['key' => 'forms', 'icon' => 'globe', 'group' => 'Lead sources', 'name' => 'Website forms', 'blurb' => 'Form fills from your website turn into leads with an owner and a follow-up task.',
                'on' => $forms > 0, 'status' => $forms ? $forms.' '.str('form')->plural($forms).' connected' : 'Not connected', 'route' => route('admin.workspace.operations.ingestion'), 'admin' => true],
            ['key' => 'drive', 'logo' => 'googlesheets', 'group' => 'Lead sources', 'name' => 'Google Drive and Sheets', 'blurb' => 'Sheets, CSV and Excel lists in your Drive become leads and contacts, and stay in sync as rows change.',
                'on' => $drive > 0, 'status' => ! $drive ? 'Not connected' : ($lists->where('status', 'error')->count() ? $lists->where('status', 'error')->count().' '.str('list')->plural($lists->where('status', 'error')->count()).' need attention' : ($lists->count() ? $lists->count().' '.str('list')->plural($lists->count()).' syncing' : 'Connected, no lists yet')),
                'route' => route('admin.workspace.drive.index'), 'admin' => true],
            ['key' => 'crm', 'logo' => 'hubspot', 'group' => 'Lead sources', 'name' => 'Other CRMs', 'blurb' => 'Bring in companies, contacts, deals and history from Close, HubSpot, Pipedrive and more.',
                'on' => $crms > 0, 'status' => $crms ? $crms.' connected' : 'Not connected', 'route' => route('admin.workspace.settings.integrations.index'), 'admin' => true],
            ['key' => 'zapier', 'logo' => 'zapier', 'group' => 'Apps & AI', 'name' => 'Zapier and other apps', 'blurb' => 'Connect thousands of apps with a REST API key.',
                'on' => $restKeys > 0, 'status' => $restKeys ? $restKeys.' API '.str('key')->plural($restKeys) : 'No keys yet', 'route' => route('admin.workspace.api.index').'#apps', 'admin' => false],
            ['key' => 'ai', 'logo' => 'openai', 'logo2' => 'claude', 'group' => 'Apps & AI', 'name' => 'ChatGPT and Claude', 'blurb' => 'Ask your AI assistant about your leads and let it update the CRM.',
                'on' => $aiClients > 0, 'status' => $aiClients ? $aiClients.' connected' : 'Not connected', 'route' => route('admin.workspace.mcp.index'), 'admin' => false],
            ['key' => 'property', 'icon' => 'building', 'group' => 'Real estate', 'name' => 'Property data', 'blurb' => 'Owner lookups, values and distress lists for real estate and wholesaling.',
                'on' => $property > 0, 'status' => $property ? $property.' '.str('provider')->plural($property).' set up' : 'Free sources only', 'route' => route('admin.workspace.real_estate.settings'), 'admin' => true],
        ];

        return array_values(array_filter($cards, fn ($c) => $isAdmin || ! $c['admin']));
    }
}
