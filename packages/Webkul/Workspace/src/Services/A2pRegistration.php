<?php

namespace Webkul\Workspace\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * A2P 10DLC registration on the workspace's own Twilio account: business profile, brand, messaging
 * service and campaign, in Twilio's order. Each Twilio id is kept as it is made, so a step that fails
 * can be fixed and submitted again without making duplicates (or paying twice). Twilio bills the
 * client's account for the brand and campaign; nothing is submitted until a person confirms that.
 */
class A2pRegistration
{
    public const CUSTOMER_PROFILE_POLICY = 'RNdfbf3fae0e1107f8aded0e7cead80bf5';

    public const TRUST_PRODUCT_POLICY = 'RNb0d4771c2c98518d916a3d4cd70a8f8b';

    public const BUSINESS_TYPES = ['Sole Proprietorship', 'Partnership', 'Limited Liability Corporation', 'Co-operative', 'Non-profit Corporation', 'Corporation'];

    public const INDUSTRIES = ['REAL_ESTATE' => 'Real estate', 'PROFESSIONAL_SERVICES' => 'Professional services', 'CONSTRUCTION' => 'Construction', 'FINANCIAL' => 'Financial', 'INSURANCE' => 'Insurance',
        'HEALTHCARE' => 'Healthcare', 'LEGAL' => 'Legal', 'RETAIL' => 'Retail', 'TECHNOLOGY' => 'Technology', 'AUTOMOTIVE' => 'Automotive', 'EDUCATION' => 'Education', 'HOSPITALITY' => 'Hospitality',
        'FOOD_AND_BEVERAGE' => 'Food and beverage', 'MEDIA' => 'Media', 'ONLINE' => 'Online', 'TRANSPORTATION' => 'Transportation', 'CONSUMER' => 'Consumer', 'MANUFACTURING' => 'Manufacturing'];

    public const POSITIONS = ['Director', 'GM', 'VP', 'CEO', 'CFO', 'General Counsel', 'Other'];

    public const USECASES = ['LOW_VOLUME' => 'Low volume mixed (under 6,000 texts a month)', 'MIXED' => 'Mixed: follow-ups, reminders and offers', 'CUSTOMER_CARE' => 'Customer care: replies and follow-ups',
        'ACCOUNT_NOTIFICATION' => 'Notifications: appointments and updates', 'MARKETING' => 'Marketing: offers and promotions'];

    /** Fields a person fills in. Everything else on the record is what Twilio answered. */
    public const FIELDS = ['business_name', 'business_type', 'ein', 'industry', 'website', 'company_type', 'stock_exchange', 'stock_ticker',
        'street', 'street2', 'city', 'region', 'postal_code', 'rep_first', 'rep_last', 'rep_email', 'rep_phone', 'rep_title', 'rep_position',
        'brand_type', 'usecase', 'description', 'message_flow', 'sample_1', 'sample_2', 'sample_3', 'has_links', 'has_phone', 'privacy_url', 'terms_url', 'existing_profile'];

    public function __construct(protected Twilio $twilio) {}

    public function record(): array
    {
        $row = DB::table('workspace_records')->where('kind', 'a2p_registration')->first();
        $data = $row ? (json_decode((string) $row->data, true) ?: []) : [];

        return ['id' => $row?->id, 'status' => $row?->status ?? 'draft', 'form' => $data['form'] ?? [], 'sids' => $data['sids'] ?? [], 'states' => $data['states'] ?? [],
            'error' => $data['error'] ?? null, 'log' => $data['log'] ?? [], 'submitted_at' => $data['submitted_at'] ?? null, 'checked_at' => $data['checked_at'] ?? null];
    }

    public function saveForm(array $form, ?int $userId): array
    {
        $record = $this->record();
        $record['form'] = array_intersect_key($form, array_flip(self::FIELDS)) + $record['form'];

        return $this->store($record, $userId);
    }

    protected function store(array $record, ?int $userId = null): array
    {
        $values = ['status' => $record['status'], 'title' => 'Text messaging registration (A2P 10DLC)', 'updated_at' => now(),
            'data' => json_encode(array_intersect_key($record, array_flip(['form', 'sids', 'states', 'error', 'log', 'submitted_at', 'checked_at'])))];
        if ($record['id']) {
            DB::table('workspace_records')->where('id', $record['id'])->update($values);
        } else {
            $record['id'] = DB::table('workspace_records')->insertGetId($values + ['kind' => 'a2p_registration', 'user_id' => $userId, 'created_at' => now()]);
        }

        return $record;
    }

    /**
     * Starting text for the campaign, written from the business's own details, so the client edits
     * rather than starts from a blank box. Plain templates in the words carriers look for.
     */
    public static function draft(array $f): array
    {
        $name = trim((string) ($f['business_name'] ?? '')) ?: 'our company';
        $site = rtrim((string) ($f['website'] ?? ''), '/') ?: 'our website';
        $realEstate = ($f['industry'] ?? '') === 'REAL_ESTATE';
        $about = $realEstate ? 'homeowners who asked us for a cash offer on their property' : 'customers and leads who asked us to contact them';

        return [
            'description' => "{$name} sends text messages to {$about}. Messages include replies to their questions, appointment and call reminders, and follow-ups about their request. Contacts opt in on our website form or by texting us first, and can reply STOP at any time.",
            'message_flow' => "Contacts opt in on the form at {$site}, where they enter their phone number and tick an unchecked box that says: \"I agree to receive text messages from {$name} about my request. Msg & data rates may apply. Message frequency varies. Reply STOP to opt out, HELP for help.\" The box is optional and not needed to submit the form. Contacts who text our number first also opt in. Our privacy policy states that mobile numbers and opt-in data are never shared or sold to third parties for marketing.",
            'sample_1' => $realEstate ? "Hi {first_name}, this is {$name}. Thanks for reaching out about your property. When is a good time for a quick call about your cash offer? Reply STOP to opt out." : "Hi {first_name}, this is {$name}. Thanks for reaching out. When is a good time for a quick call? Reply STOP to opt out.",
            'sample_2' => "{$name}: reminder of your call with {rep_name} tomorrow at {time}. Reply YES to confirm or text a better time. Reply STOP to opt out.",
            'sample_3' => $realEstate ? "{$name}: your offer for {address} is ready. Want me to walk you through it? Reply here or call {phone}. Msg & data rates may apply. Reply STOP to opt out." : "{$name}: following up on your request. Reply here with any questions. Msg & data rates may apply. Reply STOP to opt out.",
        ];
    }

    /**
     * The usual reasons carriers reject a registration, checked before anything is sent to Twilio.
     *
     * @return array<int, array{field: string, level: string, message: string}> level is "fix" (blocks submit) or "tip"
     */
    public function preflight(array $f, bool $fetch = true): array
    {
        $out = [];
        $fix = function (string $field, string $message) use (&$out) {
            $out[] = ['field' => $field, 'level' => 'fix', 'message' => $message];
        };
        $tip = function (string $field, string $message) use (&$out) {
            $out[] = ['field' => $field, 'level' => 'tip', 'message' => $message];
        };
        $useExisting = ! empty($f['existing_profile']);
        if (! $useExisting) {
            foreach (['business_name' => 'legal business name', 'street' => 'street address', 'city' => 'city', 'region' => 'state', 'postal_code' => 'ZIP code',
                'rep_first' => "representative's first name", 'rep_last' => "representative's last name", 'rep_title' => "representative's title"] as $k => $label) {
                if (trim((string) ($f[$k] ?? '')) === '') {
                    $fix($k, 'Add the '.$label.'.');
                }
            }
            if (! in_array($f['business_type'] ?? null, self::BUSINESS_TYPES, true)) {
                $fix('business_type', 'Pick the business type.');
            }
            if (($f['business_type'] ?? null) === 'Sole Proprietorship') {
                $tip('business_type', 'Sole proprietors without an EIN register a different, smaller brand type in Twilio (one number, about 1,000 texts a day). If you have an EIN, use your registered business type instead.');
            }
            if (! preg_match('/^\d{2}-?\d{7}$/', (string) ($f['ein'] ?? ''))) {
                $fix('ein', 'The EIN is 9 digits, like 12-3456789. It must match the legal name on your IRS letter exactly.');
            }
            if (! array_key_exists($f['industry'] ?? '', self::INDUSTRIES)) {
                $fix('industry', 'Pick an industry.');
            }
            if (! preg_match('/^\+1\d{10}$/', (string) ($f['rep_phone'] ?? ''))) {
                $fix('rep_phone', "The representative's phone must be a US number like +13135551234.");
            }
            if (! filter_var($f['rep_email'] ?? '', FILTER_VALIDATE_EMAIL)) {
                $fix('rep_email', "Add the representative's email.");
            } elseif (preg_match('/@(gmail|yahoo|hotmail|outlook|aol|icloud)\./i', (string) $f['rep_email'])) {
                $tip('rep_email', 'Carriers trust an email on your own domain (you@yourcompany.com) more than a free one. Twilio may email this address to verify the brand.');
            }
            if (! in_array($f['rep_position'] ?? null, self::POSITIONS, true)) {
                $fix('rep_position', "Pick the representative's position.");
            }
            if (($f['company_type'] ?? 'private') === 'public' && (trim((string) ($f['stock_ticker'] ?? '')) === '' || trim((string) ($f['stock_exchange'] ?? '')) === '')) {
                $fix('stock_ticker', 'A public company needs its stock exchange and ticker.');
            }
        }
        $site = (string) ($f['website'] ?? '');
        if (! preg_match('~^https://[^\s/]+\.[a-z]{2,}~i', $site)) {
            $fix('website', 'Add your website, starting with https://. Carriers check that it is live and matches the business name.');
        }
        if (! array_key_exists($f['usecase'] ?? '', self::USECASES)) {
            $fix('usecase', 'Pick what the texts are for.');
        }
        if (mb_strlen(trim((string) ($f['description'] ?? ''))) < 40) {
            $fix('description', 'Describe who gets the texts and why, in at least a full sentence. "Draft it for me" writes one.');
        }
        $flow = (string) ($f['message_flow'] ?? '');
        if (mb_strlen($flow) < 40) {
            $fix('message_flow', 'Explain exactly how people agree to get texts (the form, the checkbox wording, or that they text you first).');
        } else {
            if (! preg_match('/stop/i', $flow)) {
                $fix('message_flow', 'Say in the opt-in how to stop: "Reply STOP to opt out".');
            }
            if (! preg_match('/rates may apply/i', $flow)) {
                $tip('message_flow', 'Add "Msg & data rates may apply" to the opt-in wording. Reviewers look for it.');
            }
            if (! preg_match('/(not|never) (be )?(shared|sold)|third part/i', $flow)) {
                $tip('message_flow', 'Mention that phone numbers are never shared or sold to third parties. The most common rejection is missing this.');
            }
        }
        $samples = array_values(array_filter([(string) ($f['sample_1'] ?? ''), (string) ($f['sample_2'] ?? ''), (string) ($f['sample_3'] ?? '')], fn ($s) => trim($s) !== ''));
        if (count($samples) < 2) {
            $fix('sample_1', 'Add at least two sample messages, written the way you will really send them.');
        }
        $brand = mb_strtolower(trim((string) ($f['business_name'] ?? '')));
        $brandWord = $brand !== '' ? preg_replace('/\b(llc|inc|corp|co|ltd)\.?$/i', '', $brand) : '';
        foreach ($samples as $i => $s) {
            if (mb_strlen($s) < 20 || mb_strlen($s) > 1024) {
                $fix('sample_'.($i + 1), 'Each sample should be 20 to 1,024 characters.');
            }
            if ($brandWord && ! str_contains(mb_strtolower($s), trim($brandWord))) {
                $tip('sample_'.($i + 1), 'Name your business in every sample (reviewers check who is texting).');
            }
        }
        if ($samples && ! collect($samples)->contains(fn ($s) => preg_match('/stop/i', $s))) {
            $fix('sample_1', 'At least one sample should include "Reply STOP to opt out".');
        }
        $links = collect($samples)->contains(fn ($s) => preg_match('~https?://|www\.~i', $s));
        if ($links && empty($f['has_links'])) {
            $fix('has_links', 'A sample has a link, so tick "Messages will include links".');
        }
        if (collect($samples)->contains(fn ($s) => preg_match('~bit\.ly|tinyurl|t\.co/|goo\.gl~i', $s))) {
            $fix('sample_1', 'Carriers block public link shorteners (bit.ly, tinyurl). Use full links on your own domain.');
        }
        foreach (['privacy_url' => 'privacy policy', 'terms_url' => 'terms'] as $k => $label) {
            if (! preg_match('~^https://~i', (string) ($f[$k] ?? ''))) {
                $fix($k, 'Add the link to your '.$label.' page (https://). Twilio rejects campaigns without it.');
            }
        }
        // A quick look at the public pages, the way a reviewer would. Free; only the client's own site.
        if ($fetch && ! array_filter($out, fn ($o) => in_array($o['field'], ['website', 'privacy_url'], true) && $o['level'] === 'fix')) {
            $page = $this->page($site);
            if ($page === null) {
                $fix('website', 'Your website did not load. Carriers reject brands whose site is down or under construction.');
            } elseif ($brandWord && ! str_contains(mb_strtolower($page), trim($brandWord))) {
                $tip('website', 'Your business name does not appear on your homepage. Reviewers check that the site belongs to the brand.');
            }
            $privacy = $this->page((string) $f['privacy_url']);
            if ($privacy === null) {
                $fix('privacy_url', 'Your privacy policy page did not load.');
            } elseif (! preg_match('/(sms|text messag|mobile)/i', $privacy)) {
                $tip('privacy_url', 'Your privacy policy does not mention text messages. Add a line like: "Mobile information will not be shared with third parties for marketing purposes. Text messaging opt-in data will not be shared."');
            }
        }

        return $out;
    }

    protected function page(string $url): ?string
    {
        if (! preg_match('~^https://[^\s]+$~i', $url)) {
            return null;
        }
        try {
            $r = Http::timeout(8)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; registration check)'])->get($url);
        } catch (\Throwable) {
            return null;
        }

        return $r->successful() ? mb_substr(strip_tags((string) $r->body()), 0, 200000) : null;
    }

    /** Business profiles already approved in the client's Twilio account (made in the Twilio Console). */
    public function existingProfiles(): array
    {
        $r = $this->twilio->http('https://trusthub.twilio.com/v1/')->get('CustomerProfiles', ['PageSize' => 50]);
        if (! $r->successful()) {
            return [];
        }

        return collect($r->json('results') ?? [])->map(fn ($p) => ['sid' => $p['sid'], 'name' => $p['friendly_name'], 'status' => $p['status']])
            ->filter(fn ($p) => in_array($p['status'], ['twilio-approved', 'pending-review', 'in-review'], true))->values()->all();
    }

    /**
     * Run every step not yet done, in order. Safe to call again after a failure: done steps are skipped.
     * The campaign waits until the brand is approved (refresh() submits it then).
     */
    public function submit(?int $userId): array
    {
        $r = $this->record();
        $problems = array_filter($this->preflight($r['form'], false), fn ($p) => $p['level'] === 'fix');
        if ($problems) {
            throw ValidationException::withMessages(['a2p' => reset($problems)['message']]);
        }
        $r['error'] = null;
        $r['submitted_at'] ??= now()->toIso8601String();
        $r['status'] = 'submitting';
        $r = $this->store($r, $userId);
        try {
            $this->steps($r);
            $r['status'] = 'in_review';
        } catch (ValidationException $e) {
            $r['error'] = collect($e->errors())->flatten()->first();
            $r['status'] = 'needs_attention';
        }

        return $this->store($r);
    }

    protected function steps(array &$r): void
    {
        $f = $r['form'];
        $s = &$r['sids'];
        $hub = fn () => $this->twilio->http('https://trusthub.twilio.com/v1/');
        $msg = fn () => $this->twilio->http('https://messaging.twilio.com/v1/');
        $account = $this->twilio->settings()['account_sid'];
        $email = $f['rep_email'] ?? '';
        $save = function (string $step, string $sid) use (&$r, &$s) {
            $s[$step] = $sid;
            $r['log'][] = ['at' => now()->toIso8601String(), 'step' => $step, 'sid' => $sid];
            $this->store($r);
        };
        $run = function (string $label, callable $call) {
            try {
                return $this->twilio->guard($call());
            } catch (ValidationException $e) {
                throw ValidationException::withMessages(['a2p' => $label.': '.collect($e->errors())->flatten()->first()]);
            }
        };

        if (! empty($f['existing_profile'])) {
            $s['profile'] ??= $f['existing_profile'];
        }
        if (empty($s['profile'])) {
            $save('profile', $run('Business profile', fn () => $hub()->post('CustomerProfiles', ['PolicySid' => self::CUSTOMER_PROFILE_POLICY, 'FriendlyName' => mb_substr($f['business_name'], 0, 60), 'Email' => $email]))->json('sid'));
        }
        if (empty($s['business']) && empty($f['existing_profile'])) {
            $attributes = ['business_name' => $f['business_name'], 'business_type' => $f['business_type'], 'business_registration_identifier' => 'EIN',
                'business_registration_number' => preg_replace('/\D/', '', $f['ein']), 'business_identity' => 'direct_customer', 'business_industry' => $f['industry'],
                'business_regions_of_operation' => 'USA_AND_CANADA', 'website_url' => $f['website']];
            $it = $run('Business details', fn () => $hub()->post('EndUsers', ['Type' => 'customer_profile_business_information', 'FriendlyName' => 'Business details', 'Attributes' => json_encode($attributes)]))->json('sid');
            $run('Business details', fn () => $hub()->post("CustomerProfiles/{$s['profile']}/EntityAssignments", ['ObjectSid' => $it]));
            $save('business', $it);
        }
        if (empty($s['rep']) && empty($f['existing_profile'])) {
            $attributes = ['first_name' => $f['rep_first'], 'last_name' => $f['rep_last'], 'email' => $email, 'phone_number' => $f['rep_phone'], 'business_title' => $f['rep_title'], 'job_position' => $f['rep_position']];
            $it = $run('Authorized representative', fn () => $hub()->post('EndUsers', ['Type' => 'authorized_representative_1', 'FriendlyName' => 'Authorized representative', 'Attributes' => json_encode($attributes)]))->json('sid');
            $run('Authorized representative', fn () => $hub()->post("CustomerProfiles/{$s['profile']}/EntityAssignments", ['ObjectSid' => $it]));
            $save('rep', $it);
        }
        if (empty($s['address']) && empty($f['existing_profile'])) {
            $ad = $run('Business address', fn () => $this->twilio->http()->post("Accounts/{$account}/Addresses.json", array_filter(['FriendlyName' => 'Business address', 'CustomerName' => $f['business_name'], 'Street' => $f['street'],
                'StreetSecondary' => $f['street2'] ?? null, 'City' => $f['city'], 'Region' => $f['region'], 'PostalCode' => $f['postal_code'], 'IsoCountry' => 'US'])))->json('sid');
            $rd = $run('Business address', fn () => $hub()->post('SupportingDocuments', ['FriendlyName' => 'Business address', 'Type' => 'customer_profile_address', 'Attributes' => json_encode(['address_sids' => $ad])]))->json('sid');
            $run('Business address', fn () => $hub()->post("CustomerProfiles/{$s['profile']}/EntityAssignments", ['ObjectSid' => $rd]));
            $save('address', $rd);
        }
        if (empty($s['profile_submitted']) && empty($f['existing_profile'])) {
            $check = $run('Business profile check', fn () => $hub()->post("CustomerProfiles/{$s['profile']}/Evaluations", ['PolicySid' => self::CUSTOMER_PROFILE_POLICY]));
            if ($check->json('status') === 'noncompliant') {
                throw ValidationException::withMessages(['a2p' => 'Twilio says the business profile is incomplete: '.$this->evaluationProblem($check->json())]);
            }
            $run('Business profile submit', fn () => $hub()->post("CustomerProfiles/{$s['profile']}", ['Status' => 'pending-review']));
            $save('profile_submitted', 'yes');
        }
        if (empty($s['trust'])) {
            $save('trust', $run('Messaging profile', fn () => $hub()->post('TrustProducts', ['PolicySid' => self::TRUST_PRODUCT_POLICY, 'FriendlyName' => mb_substr(($f['business_name'] ?? 'Business').' messaging', 0, 60), 'Email' => $email]))->json('sid'));
        }
        if (empty($s['trust_info'])) {
            $type = in_array($f['company_type'] ?? 'private', ['private', 'public', 'non-profit', 'government'], true) ? ($f['company_type'] ?? 'private') : 'private';
            $attributes = ['company_type' => $type] + ($type === 'public' ? ['stock_exchange' => $f['stock_exchange'], 'stock_ticker' => $f['stock_ticker']] : []) + ($email ? ['brand_contact_email' => $email] : []);
            $it = $run('Messaging profile', fn () => $hub()->post('EndUsers', ['Type' => 'us_a2p_messaging_profile_information', 'FriendlyName' => 'Messaging profile', 'Attributes' => json_encode($attributes)]))->json('sid');
            $run('Messaging profile', fn () => $hub()->post("TrustProducts/{$s['trust']}/EntityAssignments", ['ObjectSid' => $it]));
            $run('Messaging profile', fn () => $hub()->post("TrustProducts/{$s['trust']}/EntityAssignments", ['ObjectSid' => $s['profile']]));
            $save('trust_info', $it);
        }
        if (empty($s['trust_submitted'])) {
            $check = $run('Messaging profile check', fn () => $hub()->post("TrustProducts/{$s['trust']}/Evaluations", ['PolicySid' => self::TRUST_PRODUCT_POLICY]));
            if ($check->json('status') === 'noncompliant') {
                throw ValidationException::withMessages(['a2p' => 'Twilio says the messaging profile is incomplete: '.$this->evaluationProblem($check->json())]);
            }
            $run('Messaging profile submit', fn () => $hub()->post("TrustProducts/{$s['trust']}", ['Status' => 'pending-review']));
            $save('trust_submitted', 'yes');
        }
        if (empty($s['brand'])) {
            // This is the step Twilio charges for (the one-time brand fee).
            $payload = ['CustomerProfileBundleSid' => $s['profile'], 'A2PProfileBundleSid' => $s['trust']] + (($f['brand_type'] ?? 'low_volume') === 'low_volume' ? ['SkipAutomaticSecVet' => 'true'] : []);
            $save('brand', $run('Brand registration', fn () => $msg()->post('a2p/BrandRegistrations', $payload))->json('sid'));
        }
        if (empty($s['service'])) {
            $save('service', $run('Messaging service', fn () => $msg()->post('Services', ['FriendlyName' => mb_substr(($f['business_name'] ?? 'CRM').' texting', 0, 60), 'InboundRequestUrl' => $this->twilio->inboundUrl(), 'InboundMethod' => 'POST']))->json('sid'));
        }
        if (empty($s['service_number']) && ($number = $this->twilio->owns((string) ($this->twilio->settings()['from_number'] ?? '')))) {
            $run('Phone number', fn () => $msg()->post("Services/{$s['service']}/PhoneNumbers", ['PhoneNumberSid' => $number['sid']]));
            $save('service_number', $number['sid']);
        }
        $this->campaignIfReady($r);
    }

    /** The campaign can only be filed once the brand is approved. */
    protected function campaignIfReady(array &$r): void
    {
        $s = &$r['sids'];
        $f = $r['form'];
        if (! empty($s['campaign']) || empty($s['brand']) || ($r['states']['brand'] ?? null) !== 'APPROVED' || empty($s['service'])) {
            return;
        }
        $samples = array_values(array_filter([$f['sample_1'] ?? '', $f['sample_2'] ?? '', $f['sample_3'] ?? ''], fn ($x) => trim($x) !== ''));
        $body = http_build_query(['BrandRegistrationSid' => $s['brand'], 'Description' => $f['description'], 'MessageFlow' => $f['message_flow'], 'UsAppToPersonUsecase' => $f['usecase'],
            'HasEmbeddedLinks' => ! empty($f['has_links']) ? 'true' : 'false', 'HasEmbeddedPhone' => ! empty($f['has_phone']) ? 'true' : 'false',
            'PrivacyPolicyUrl' => $f['privacy_url'], 'TermsAndConditionsUrl' => $f['terms_url']]);
        // Twilio reads repeated MessageSamples fields, one per sample.
        foreach ($samples as $sample) {
            $body .= '&MessageSamples='.rawurlencode($sample);
        }
        $response = $this->twilio->http('https://messaging.twilio.com/v1/')->withHeaders(['X-Twilio-Api-Version' => 'v1.2'])
            ->withBody($body, 'application/x-www-form-urlencoded')->post("Services/{$s['service']}/Compliance/Usa2p");
        try {
            $this->twilio->guard($response);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['a2p' => 'Campaign: '.collect($e->errors())->flatten()->first()]);
        }
        $s['campaign'] = (string) $response->json('sid');
        $r['states']['campaign'] = (string) ($response->json('campaign_status') ?? 'PENDING');
        $r['log'][] = ['at' => now()->toIso8601String(), 'step' => 'campaign', 'sid' => $s['campaign']];
    }

    protected function evaluationProblem(?array $json): string
    {
        $failed = collect($json['results'] ?? [])->where('passed', false)->pluck('friendly_name')->filter()->take(3)->implode(', ');

        return $failed ?: 'check every field and try again.';
    }

    /** Read every status from Twilio and move on to the campaign once the brand is approved. Free. */
    public function refresh(): array
    {
        $r = $this->record();
        $s = $r['sids'];
        if (! $r['id'] || ! $this->twilio->configured() || empty($s['profile'])) {
            return $r;
        }
        $hub = $this->twilio->http('https://trusthub.twilio.com/v1/');
        $msg = $this->twilio->http('https://messaging.twilio.com/v1/');
        $read = fn ($resp, $key) => $resp->successful() ? (string) $resp->json($key) : null;
        $r['states']['profile'] = $read($hub->get("CustomerProfiles/{$s['profile']}"), 'status') ?? ($r['states']['profile'] ?? null);
        if (! empty($s['trust'])) {
            $r['states']['trust'] = $read($hub->get("TrustProducts/{$s['trust']}"), 'status') ?? ($r['states']['trust'] ?? null);
        }
        if (! empty($s['brand'])) {
            $brand = $msg->get("a2p/BrandRegistrations/{$s['brand']}");
            if ($brand->successful()) {
                $r['states']['brand'] = (string) $brand->json('status');
                $r['states']['brand_reason'] = $brand->json('failure_reason') ? mb_substr((string) $brand->json('failure_reason'), 0, 400) : null;
            }
        }
        if (! empty($s['campaign']) && ! empty($s['service'])) {
            $campaign = $msg->get("Services/{$s['service']}/Compliance/Usa2p/{$s['campaign']}");
            if ($campaign->successful()) {
                $r['states']['campaign'] = (string) $campaign->json('campaign_status');
                $errors = collect($campaign->json('errors') ?? [])->pluck('description')->filter()->take(3)->implode(' ');
                $r['states']['campaign_reason'] = $errors ?: null;
            }
        }
        try {
            $this->campaignIfReady($r);
        } catch (ValidationException $e) {
            $r['error'] = collect($e->errors())->flatten()->first();
        }
        $r['status'] = $this->overall($r);
        $r['checked_at'] = now()->toIso8601String();
        // Approved: texts now go through the registered messaging service.
        if ($r['status'] === 'approved' && ! empty($s['service'])) {
            app(Connections::class)->saveSettings('twilio', ['messaging_service_sid' => $s['service']]);
        }

        return $this->store($r);
    }

    public function overall(array $r): string
    {
        $st = $r['states'];
        if (in_array($st['brand'] ?? null, ['FAILED', 'SUSPENDED'], true) || in_array($st['campaign'] ?? null, ['FAILED'], true) || in_array($st['profile'] ?? null, ['twilio-rejected'], true) || in_array($st['trust'] ?? null, ['twilio-rejected'], true)) {
            return 'rejected';
        }
        if (in_array($st['campaign'] ?? null, ['VERIFIED', 'APPROVED'], true)) {
            return 'approved';
        }
        if ($r['error']) {
            return 'needs_attention';
        }

        return empty($r['sids']) ? 'draft' : 'in_review';
    }

    /** Plain-English steps for the tracker: label, state (done, waiting, failed, todo), detail. */
    public function timeline(array $r): array
    {
        $st = $r['states'];
        $s = $r['sids'];
        $profile = $st['profile'] ?? (! empty($s['profile_submitted']) || ! empty($r['form']['existing_profile']) ? 'pending-review' : null);
        $map = fn (?string $v, array $done, array $failed) => $v === null ? 'todo' : (in_array($v, $done, true) ? 'done' : (in_array($v, $failed, true) ? 'failed' : 'waiting'));

        return [
            ['label' => 'Business profile', 'state' => $map($profile, ['twilio-approved'], ['twilio-rejected']), 'detail' => 'Twilio checks your legal name, EIN and address. Usually 1 to 3 days.'],
            ['label' => 'Messaging profile', 'state' => $map($st['trust'] ?? (! empty($s['trust_submitted']) ? 'pending-review' : null), ['twilio-approved'], ['twilio-rejected']), 'detail' => 'Links your business to texting.'],
            ['label' => 'Brand', 'state' => $map($st['brand'] ?? (! empty($s['brand']) ? 'PENDING' : null), ['APPROVED'], ['FAILED', 'SUSPENDED']), 'detail' => $st['brand_reason'] ?? 'The Campaign Registry verifies the brand. A few minutes to 7 business days.'],
            ['label' => 'Campaign', 'state' => $map($st['campaign'] ?? null, ['VERIFIED', 'APPROVED'], ['FAILED']), 'detail' => $st['campaign_reason'] ?? 'Filed automatically once the brand is approved. Carriers review it in 1 to 5 business days.'],
        ];
    }
}
