<?php

namespace Webkul\Workspace\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reads a company's public homepage and pulls out the sales signals that matter to
 * BlackSync: which CRM and chat tools they run, whether they collect leads through
 * forms or ads, how phone-driven they are, and what industry they are in.
 *
 * Only public hosts are fetched: every hop is resolved and private, loopback and
 * reserved addresses are refused, and the connection is pinned to the checked address.
 */
class WebsiteScanner
{
    /**
     * Replaces DNS resolution (host => IP address); for tests.
     */
    public static ?\Closure $resolver = null;

    /**
     * Mailbox providers whose domain says nothing about the company.
     */
    public const FREE_MAIL = [
        'gmail.com', 'googlemail.com', 'yahoo.com', 'ymail.com', 'hotmail.com', 'outlook.com', 'live.com', 'msn.com',
        'icloud.com', 'me.com', 'mac.com', 'aol.com', 'proton.me', 'protonmail.com', 'gmx.com', 'gmx.net', 'mail.com',
        'zoho.com', 'yandex.com', 'comcast.net', 'att.net', 'verizon.net', 'sbcglobal.net', 'bellsouth.net', 'cox.net',
    ];

    /**
     * Tools recognised in page source: key => [label, kind, needles].
     */
    public const TOOLS = [
        'hubspot' => ['HubSpot', 'crm', ['js.hs-scripts.com', 'hs-forms', 'hsforms', 'hubspot']],
        'gohighlevel' => ['GoHighLevel', 'crm', ['leadconnectorhq', 'msgsndr', 'gohighlevel', 'highlevel']],
        'salesforce' => ['Salesforce', 'crm', ['salesforce.com', 'pardot', 'force.com']],
        'followupboss' => ['Follow Up Boss', 'crm', ['followupboss']],
        'kvcore' => ['kvCORE', 'crm', ['kvcore']],
        'lofty' => ['Lofty (Chime)', 'crm', ['lofty.com', 'chime.me']],
        'sierra' => ['Sierra Interactive', 'crm', ['sierrainteractive']],
        'pipedrive' => ['Pipedrive', 'crm', ['pipedrive']],
        'zoho' => ['Zoho', 'crm', ['zohopublic', 'zoho.com/crm', 'salesiq.zoho']],
        'servicetitan' => ['ServiceTitan', 'crm', ['servicetitan']],
        'housecallpro' => ['Housecall Pro', 'crm', ['housecallpro']],
        'jobber' => ['Jobber', 'crm', ['getjobber', 'jobber.com']],
        'intercom' => ['Intercom', 'chat', ['widget.intercom.io', 'intercomcdn']],
        'drift' => ['Drift', 'chat', ['js.driftt.com', 'drift.com']],
        'tawk' => ['tawk.to', 'chat', ['tawk.to']],
        'livechat' => ['LiveChat', 'chat', ['livechatinc']],
        'podium' => ['Podium', 'chat', ['podium.com', 'podiumwebchat']],
        'birdeye' => ['Birdeye', 'chat', ['birdeye']],
        'zendesk' => ['Zendesk', 'chat', ['zdassets', 'zendesk']],
        'calendly' => ['Calendly', 'booking', ['calendly.com']],
        'acuity' => ['Acuity', 'booking', ['acuityscheduling']],
        'callrail' => ['CallRail', 'calls', ['callrail']],
        'meta_pixel' => ['Meta ads pixel', 'ads', ['fbq(', 'connect.facebook.net']],
        'google_ads' => ['Google Ads', 'ads', ['googleadservices', "gtag('config', 'aw-", 'googletagmanager.com/gtag/js?id=aw-']],
    ];

    /**
     * Industries BlackSync sells best into: key => [label, needles].
     */
    public const INDUSTRIES = [
        'real_estate' => ['Real estate', ['real estate', 'realty', 'realtor', 'realtors', 'homes for sale', 'brokerage', 'mls', 'estates', 'home buyers', 'home sellers']],
        'mortgage' => ['Mortgage & lending', ['mortgage', 'mortgages', 'refinance', 'refinancing', 'home loan', 'home loans', 'loan officer']],
        'insurance' => ['Insurance', ['insurance', 'insurer', 'policyholders', 'insurance quote']],
        'home_services' => ['Home services', ['hvac', 'plumbing', 'plumber', 'plumbers', 'roofing', 'roofer', 'roofers', 'solar panels', 'electrician', 'electricians', 'pest control', 'landscaping', 'remodeling', 'contractor', 'contractors', 'free estimate', 'free estimates']],
        'legal' => ['Legal intake', ['law firm', 'attorney', 'attorneys', 'lawyer', 'lawyers', 'personal injury', 'free consultation']],
        'health' => ['Clinics & med spas', ['dental', 'dentist', 'dentistry', 'clinic', 'med spa', 'medspa', 'chiropractor', 'chiropractic', 'patients', 'book an appointment']],
        'auto' => ['Auto dealers', ['dealership', 'test drive', 'used cars', 'auto sales', 'pre-owned']],
        'property_management' => ['Property management', ['property management', 'property manager', 'tenants', 'leasing office']],
        'agency' => ['Marketing agency', ['marketing agency', 'lead generation agency', 'digital agency']],
    ];

    /**
     * The domain to look at for a company: a known website, else the most common
     * business email domain among its contacts.
     */
    public function domainFor(?string $website, iterable $emails = [], ?string $name = null): ?string
    {
        if ($host = $this->host($website)) {
            return $host;
        }

        $domains = collect($emails)
            ->map(fn ($email) => strtolower(trim(Str::after((string) $email, '@'))))
            ->filter(fn ($domain) => $this->usable($domain) && ! in_array($domain, self::FREE_MAIL))
            ->countBy()
            ->sortDesc();

        if ($domains->isNotEmpty()) {
            return $domains->keys()->first();
        }

        $name = strtolower(trim((string) $name));

        return preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$/', $name) && $this->usable($name) ? $name : null;
    }

    /**
     * The host of a URL or bare domain, without a leading www.
     */
    public function host(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        $host = strtolower((string) parse_url(str_contains($url, '://') ? $url : 'https://'.$url, PHP_URL_HOST));

        $host = preg_replace('/^www\./', '', $host);

        return $this->usable($host) ? $host : null;
    }

    /**
     * Whether a domain is a real, public-looking name.
     */
    protected function usable(?string $domain): bool
    {
        if (! $domain || ! preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$/', $domain) || filter_var($domain, FILTER_VALIDATE_IP)) {
            return false;
        }

        $tld = Str::afterLast($domain, '.');

        return ! in_array($tld, ['test', 'invalid', 'example', 'localhost', 'local', 'internal'])
            && ! in_array($domain, ['example.com', 'example.net', 'example.org']);
    }

    /**
     * Fetch the homepage and read its signals. Never throws.
     *
     * @return array{url: string|null, ok: bool, error: string|null, title: string|null, description: string|null, text: string, tools: array, industries: array, phone_links: int, forms: int, mentions_24_7: bool}
     */
    public function scan(?string $domain): array
    {
        $result = [
            'url' => null, 'ok' => false, 'error' => null, 'title' => null, 'description' => null, 'text' => '',
            'tools' => [], 'industries' => [], 'phone_links' => 0, 'forms' => 0, 'mentions_24_7' => false,
        ];

        if (! $domain) {
            $result['error'] = 'No website known.';

            return $result;
        }

        try {
            $html = $this->fetch('https://'.$domain, $result);
        } catch (Throwable $exception) {
            try {
                // Some small-business sites still only answer over plain HTTP.
                $html = $this->fetch('http://'.$domain, $result);
            } catch (Throwable) {
                $result['error'] = Str::limit($exception->getMessage(), 200);

                return $result;
            }
        }

        return array_merge($result, $this->read($html), ['ok' => true]);
    }

    /**
     * Read signals from page source.
     */
    public function read(string $html, int $minimumHits = 2): array
    {
        $source = strtolower($html);

        preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $title);
        preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)/i', $html, $description);

        $text = preg_replace('/<(script|style|noscript|svg)\b[^>]*>.*?<\/\1>/is', ' ', $html);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5);
        $text = trim(preg_replace('/\s+/u', ' ', $text));

        $haystack = $source.' '.strtolower($text);

        $tools = [];

        foreach (self::TOOLS as $key => [$label, $kind, $needles]) {
            foreach ($needles as $needle) {
                if (str_contains($haystack, $needle)) {
                    $tools[$key] = ['label' => $label, 'kind' => $kind];

                    break;
                }
            }
        }

        $industries = [];

        foreach (self::INDUSTRIES as $key => [$label, $needles]) {
            $hits = 0;

            foreach ($needles as $needle) {
                $hits += preg_match_all('/\b'.preg_quote($needle, '/').'\b/', $haystack);
            }

            if ($hits >= $minimumHits) {
                $industries[$key] = ['label' => $label, 'hits' => $hits];
            }
        }

        uasort($industries, fn ($a, $b) => $b['hits'] <=> $a['hits']);

        return [
            'title' => isset($title[1]) ? Str::limit(trim(html_entity_decode(strip_tags($title[1]))), 200) : null,
            'description' => isset($description[1]) ? Str::limit(trim(html_entity_decode($description[1])), 300) : null,
            'text' => Str::limit($text, 5000, ''),
            'tools' => $tools,
            'industries' => array_slice($industries, 0, 3, true),
            'phone_links' => substr_count($source, 'href="tel:') + substr_count($source, "href='tel:"),
            'forms' => substr_count($source, '<form'),
            'mentions_24_7' => (bool) preg_match('/24\s*\/\s*7|after[- ]hours|around the clock/', $haystack),
        ];
    }

    /**
     * GET a public URL, following up to three redirects, each checked.
     */
    protected function fetch(string $url, array &$result): string
    {
        for ($hop = 0; $hop < 4; $hop++) {
            $parts = parse_url($url);

            $host = strtolower($parts['host'] ?? '');

            if (! in_array($parts['scheme'] ?? '', ['http', 'https']) || ! $this->usable(preg_replace('/^www\./', '', $host))) {
                throw new \RuntimeException('Website address is not public.');
            }

            $ip = $this->publicAddress($host);

            $port = $parts['port'] ?? (($parts['scheme'] ?? 'https') === 'https' ? 443 : 80);

            $response = Http::withOptions([
                'allow_redirects' => false,
                'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]],
            ])
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; CRM-website-check/1.0)', 'Accept' => 'text/html,*/*;q=0.5'])
                ->timeout(10)
                ->connectTimeout(5)
                ->get($url);

            $result['url'] = $url;

            if ($response->redirect() && ($location = $response->header('Location'))) {
                $url = str_starts_with($location, '/') ? ($parts['scheme'] ?? 'https').'://'.$host.$location : $location;

                continue;
            }

            if (! $response->successful()) {
                throw new \RuntimeException('Website answered with HTTP '.$response->status().'.');
            }

            return Str::limit($response->body(), 600000, '');
        }

        throw new \RuntimeException('Website redirected too many times.');
    }

    /**
     * Resolve a host to a public IP address, or throw.
     */
    protected function publicAddress(string $host): string
    {
        if (static::$resolver) {
            $address = (string) (static::$resolver)($host);

            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new \RuntimeException('Website address is not public.');
            }

            return $address;
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        $addresses = array_values(array_filter(array_map(fn ($record) => $record['ip'] ?? $record['ipv6'] ?? null, $records)));

        if (empty($addresses)) {
            throw new \RuntimeException('Website could not be found.');
        }

        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new \RuntimeException('Website address is not public.');
            }
        }

        return str_contains($addresses[0], ':') ? '['.$addresses[0].']' : $addresses[0];
    }
}
