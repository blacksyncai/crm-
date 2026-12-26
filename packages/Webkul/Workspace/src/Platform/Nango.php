<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\Http;
use Webkul\Workspace\Tenancy\Tenancy;

class Nango
{
    public const APPS = [
        'google-mail'=>'Gmail', 'outlook'=>'Outlook', 'google-calendar'=>'Google Calendar',
        'cal-com-v2'=>'Cal.com', 'calendly'=>'Calendly', 'google-drive'=>'Google Drive',
        'hubspot'=>'HubSpot', 'pipedrive'=>'Pipedrive', 'close'=>'Close',
        'google-sheet'=>'Google Sheets', 'highlevel'=>'HighLevel', 'followupboss'=>'Follow Up Boss',
        'salesforce'=>'Salesforce', 'mailchimp'=>'Mailchimp', 'wordpress'=>'WordPress',
        'squarespace'=>'Squarespace', 'twilio'=>'Twilio', 'stripe'=>'Stripe', 'squareup'=>'Square',
    ];

    public const PERSONAL = ['google-mail','outlook','google-calendar','cal-com-v2','calendly'];

    public const SYNC = [...self::PERSONAL,'google-drive','hubspot','pipedrive','close'];

    private array $tokens = [];

    public function secret(): ?string
    {
        return app()->environment('local','development','testing')
            ? config('workspace.nango.development')
            : config('workspace.nango.secret');
    }

    private function api()
    {
        if (! $this->secret()) {
            throw new IntegrationException('Nango is not configured for this environment.');
        }
        return Http::baseUrl('https://api.nango.dev')->acceptJson()->withToken($this->secret())
            ->withoutRedirecting()->connectTimeout(4)->timeout(12);
    }

    private function tags(int $user): array
    {
        $tenant = app(Tenancy::class)->key();
        $org = hash_hmac('sha256','workspace:'.$tenant,config('app.key'));
        return ['organization_id'=>$org,'end_user_id'=>hash_hmac('sha256',$org.':'.$user,config('app.key'))];
    }

    private function owned(array $connection, int $user, string $provider): bool
    {
        $tags = $this->tags($user);
        return ($connection['provider_config_key'] ?? '') === 'blacksync-'.$provider
            && ($connection['provider'] ?? '') === $provider
            && ($connection['tags']['organization_id'] ?? '') === $tags['organization_id']
            && ($connection['tags']['end_user_id'] ?? '') === $tags['end_user_id'];
    }

    public function catalog(int $user, bool $admin): array
    {
        $apps = [];
        foreach ($this->api()->get('integrations')->throw()->json('data') as $item) {
            $p = $item['provider'];
            if (!isset(self::APPS[$p]) || $item['unique_key'] !== 'blacksync-'.$p || (!$admin && !in_array($p,self::PERSONAL,true))) {
                continue;
            }
            $apps[$p] = ['name'=>self::APPS[$p],'ready'=>empty($item['missing_fields']),'accounts'=>[]];
        }
        $connections = $this->api()->get('connections',['tags'=>$this->tags($user),'limit'=>100])->throw()->json('connections');
        foreach ($connections as $row) {
            $p = $row['provider'];
            if (isset($apps[$p]) && $this->owned($row,$user,$p)) {
                $apps[$p]['accounts'][] = ['id'=>$row['connection_id'],'healthy'=>empty($row['errors'])];
            }
        }
        ksort($apps);
        return $apps;
    }

    public function connect(int $user, string $provider): string
    {
        $url = $this->api()->post('connect/sessions',[
            'tags'=>$this->tags($user),'allowed_integrations'=>['blacksync-'.$provider],
        ])->throw()->json('data.connect_link');
        if (!is_string($url) || !str_starts_with($url,'https://connect.nango.dev/')) {
            throw new IntegrationException('Invalid connection link.');
        }
        return $url;
    }

    // Only the encrypted connection reference is persisted by BlackSync.
    public function token(array $ref, bool $refresh = false): string
    {
        $p = $ref['provider'];
        $id = $ref['id'];
        $user = (int) $ref['user'];
        $key = json_encode([$this->tags($user),$p,$id]);
        if (!$refresh && ($this->tokens[$key][0] ?? 0) > time()) {
            return $this->tokens[$key][1];
        }
        try {
            $data = $this->api()->get('connections/'.rawurlencode($id),[
                'provider_config_key'=>'blacksync-'.$p,'force_refresh'=>$refresh?'true':'false',
            ])->throw()->json();
        } catch (\Throwable) {
            throw new IntegrationException('Nango authorization unavailable. Check the connection in Integrations.');
        }
        $token = $data['credentials'][$p === 'cal-com-v2' ? 'apiKey' : 'access_token'] ?? null;
        if (!$token || ($data['connection_id'] ?? '') !== $id || !$this->owned($data,$user,$p)) {
            throw new IntegrationException('The connected account is unavailable in this workspace.');
        }
        $this->tokens[$key] = [time()+60,$token];
        return $token;
    }

    public static function credential($account, string $field): ?string
    {
        $credentials = $account->credentials ?? [];
        return isset($credentials['nango']) ? app(self::class)->token($credentials['nango']) : ($credentials[$field] ?? null);
    }
}
