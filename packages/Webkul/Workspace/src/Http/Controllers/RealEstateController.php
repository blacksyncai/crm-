<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Workspace\Ai\Mistral;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\Tools\Activities;
use Webkul\Workspace\Mcp\Tools\Companies;
use Webkul\Workspace\Mcp\Tools\Contacts;
use Webkul\Workspace\Mcp\Tools\Deals;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Platform\CampaignEnrollment;
use Webkul\Workspace\Platform\ContactIdentity;
use Webkul\Workspace\Platform\NativeClient;
use Webkul\Workspace\RealEstate\Geo;
use Webkul\Workspace\RealEstate\Land;
use Webkul\Workspace\RealEstate\OpportunityScore;
use Webkul\Workspace\RealEstate\Pipelines;
use Webkul\Workspace\RealEstate\PropertySearch;
use Webkul\Workspace\RealEstate\PropertyStore;
use Webkul\Workspace\RealEstate\Providers\CensusGeocoder;
use Webkul\Workspace\RealEstate\Providers\HomeHarvest;
use Webkul\Workspace\RealEstate\Providers\HudFairMarketRent;
use Webkul\Workspace\RealEstate\Providers\ProviderException;
use Webkul\Workspace\RealEstate\Providers\Registry;
use Webkul\Workspace\RealEstate\Providers\RentCast;
use Webkul\Workspace\RealEstate\SampleData;
use Webkul\Workspace\RealEstate\SkipTrace;
use Webkul\Workspace\RealEstate\Underwriting;
use Webkul\Workspace\RealEstate\Wholesaling;
use Webkul\Workspace\Tenancy\Tenancy;

/**
 * Real Estate workspace: map search, property profiles, lists, deal analysis and outreach drafts, all inside the CRM.
 * Every workspace has its own database, so ids from another workspace never resolve here.
 */
class RealEstateController extends Controller
{
    public const MAP_POINTS = 3000;

    public const PAGE = 50;

    /** The whole workspace is hidden (404) when REAL_ESTATE_ENABLED=false. */
    public function callAction($method, $parameters)
    {
        abort_unless(config('workspace.real_estate.enabled'), 404);

        return parent::callAction($method, $parameters);
    }

    // ── Pages ─────────────────────────────────────────────────────────────

    public function index()
    {
        return view('workspace::real-estate.explore', [
            'config' => [
                'routes' => $this->routes(), 'skipTrace' => SkipTrace::available(),
                'keys' => Registry::browserKeys(),
                'providers' => collect(Registry::status())->map(fn ($p) => Arr::only($p, ['key', 'name', 'configured', 'capabilities', 'used_this_month', 'monthly_limit', 'planned']))->values(),
                'lists' => $this->listRows(),
                'pipelines' => DB::table('lead_pipelines')->orderBy('name')->get(['id', 'name']),
                'hasSample' => DB::table('re_properties')->where('is_demo', true)->exists(),
                'hasReal' => DB::table('re_properties')->where('is_demo', false)->exists(),
                'center' => $this->center(),
                'can' => $this->can(),
                'types' => PropertySearch::TYPES,
                'listing' => PropertySearch::LISTING,
                'wholesaling' => Wholesaling::enabled() ? ['markers' => collect(Wholesaling::MARKERS)->map(fn ($m, $k) => ['key' => $k] + $m)->values(), 'stacked' => Wholesaling::STACKED, 'mark' => route('admin.workspace.real_estate.distress')] : null,
            ],
        ]);
    }

    public function analyze(int $id)
    {
        $property = $this->property($id);
        $versions = DB::table('re_deal_analyses')->where('property_id', $id)->orderByDesc('version')->get()
            ->map(fn ($v) => ['id' => $v->id, 'version' => $v->version, 'status' => $v->status, 'inputs' => json_decode($v->inputs, true), 'results' => json_decode($v->results, true),
                'notes' => $v->notes, 'created_at' => $v->created_at, 'approved_by' => $v->approved_by ? DB::table('users')->where('id', $v->approved_by)->value('name') : null,
                'by' => $v->user_id ? DB::table('users')->where('id', $v->user_id)->value('name') : null]);
        $latest = $versions->first();
        $defaults = $latest['inputs'] ?? [
            'purchase_price' => null, 'buyer_price' => null, 'arv' => $property->est_value, 'arv_low' => $property->est_value_low, 'arv_high' => $property->est_value_high,
            'repair_cost' => null, 'repair_contingency_pct' => 10, 'holding_months' => 4, 'holding_cost_monthly' => null, 'buy_closing_costs' => null, 'sell_cost_pct' => 8,
            'financing_costs' => null, 'wholesale_costs' => null, 'assignment_fee' => null, 'target_margin_pct' => 15,
        ];

        return view('workspace::real-estate.analyze', [
            'property' => $property, 'profile' => $this->profile($property), 'versions' => $versions, 'inputs' => $defaults, 'labels' => Underwriting::INPUTS,
            'results' => Underwriting::calculate($defaults), 'can' => $this->can(), 'routes' => $this->routes(),
        ]);
    }

    public function settings()
    {
        return view('workspace::real-estate.settings', ['providers' => Registry::status(), 'presets' => array_filter(Pipelines::PRESETS, fn ($p) => empty($p['wholesale']) || Wholesaling::enabled()),
            'wholesaling' => Wholesaling::enabled(), 'rotation' => Wholesaling::rotation(),
            'teammates' => DB::table('users')->where('status', 1)->orderBy('name')->get(['id', 'name']),
            'installed' => DB::table('lead_pipelines')->pluck('name')->map(fn ($n) => mb_strtolower($n))->all(),
            'usage' => DB::table('re_provider_usage')->where('created_at', '>=', now()->startOfMonth())->selectRaw('provider, status, SUM(units) as units, COUNT(*) as calls')->groupBy('provider', 'status')->get(),
            'sample' => DB::table('re_properties')->where('is_demo', true)->count()]);
    }

    // ── Search ────────────────────────────────────────────────────────────

    public function search()
    {
        $filters = PropertySearch::filters(request()->all());
        $count = PropertySearch::query($filters)->count();
        $points = [];
        $clusters = [];

        if (! empty($filters['bbox'])) {
            if ($count <= self::MAP_POINTS) {
                $points = PropertySearch::query($filters)->whereNotNull('p.lat')
                    ->get(['p.id', 'p.lat', 'p.lng', 'p.est_value', 'p.list_price', 'p.listing_status', 'p.saved_at', 'p.last_sale_date', 'p.last_sale_price', 'p.owner_occupied', 'p.owner_type', 'p.property_type', 'p.beds', 'p.sqft', 'p.year_built', 'p.listing_as_of', 'p.boundary'])
                    ->map(fn ($p) => $this->point($p))->all();
            } else {
                // Too many to draw one by one: a server-side grid, so the browser never receives a whole county.
                [$w, $s, $e, $n] = $filters['bbox'];
                $size = max(($e - $w), ($n - $s)) / 40;
                $clusters = PropertySearch::query($filters)->whereNotNull('p.lat')
                    ->selectRaw('FLOOR(p.lat / ?) as gy, FLOOR(p.lng / ?) as gx, COUNT(*) as n, AVG(p.lat) as lat, AVG(p.lng) as lng', [$size, $size])
                    ->groupBy('gy', 'gx')->limit(2000)->get()->map(fn ($c) => ['lat' => (float) $c->lat, 'lng' => (float) $c->lng, 'count' => (int) $c->n])->all();
            }
        }

        return response()->json(['count' => $count, 'points' => $points, 'clusters' => $clusters] + $this->rows($filters));
    }

    public function rowsPage()
    {
        return response()->json($this->rows(PropertySearch::filters(request()->all())));
    }

    public function area()
    {
        $data = request()->validate(['ring' => 'nullable|array', 'circle' => 'nullable|array', 'circle.lat' => 'required_with:circle|numeric|between:-90,90',
            'circle.lng' => 'required_with:circle|numeric|between:-180,180', 'circle.miles' => 'required_with:circle|numeric|min:0.01|max:25']);
        $ring = ! empty($data['circle']) ? Geo::circle((float) $data['circle']['lat'], (float) $data['circle']['lng'], (float) $data['circle']['miles']) : Geo::ring($data['ring'] ?? null);
        abort_unless($ring, 422, 'Draw an area with at least three points.');
        $filters = Arr::except(PropertySearch::filters(request()->input('filters', [])), ['bbox']);
        $ids = PropertySearch::inArea($filters, $ring);

        return response()->json(['count' => count($ids), 'ids' => $ids, 'truncated' => count($ids) >= 5000, 'ring' => $ring]);
    }

    // ── Property ──────────────────────────────────────────────────────────

    public function show(int $id)
    {
        return response()->json($this->profile($this->property($id)));
    }

    public function lookup()
    {
        $data = request()->validate(['address' => 'required|string|min:5|max:200', 'confirm' => 'nullable|boolean', 'free' => 'nullable|boolean']);
        // Free first: Realtor.com through HomeHarvest gives value, facts and listing status at no cost.
        $harvest = app(HomeHarvest::class);
        if ($harvest->configured() && empty($data['confirm'])) {
            abort_unless($this->can()['edit'], 403, 'You need Real Estate edit access to add properties.');
            try {
                $record = $harvest->lookup($data['address']);
            } catch (ProviderException) {
                $record = null;
            }
            if ($record && $record['address_line'] && $record['lat'] !== null) {
                $id = $this->storeHarvested($record);

                return response()->json(['id' => $id, 'property' => $this->profile($this->property($id)), 'notice' => 'Found on Realtor.com: value estimate, facts and listing status. Owner of record needs RentCast.']);
            }
        }
        $provider = app(RentCast::class);
        // Without RentCast, or when asked, place the address with the free Census geocoder.
        if (! $provider->configured() || ! empty($data['free'])) {
            return $this->placeWithCensus($data['address'], $provider->configured() ? null : 'Placed with the free US Census lookup: address and county only. Connect RentCast for owner, value and sale history.');
        }
        if (empty($data['confirm'])) {
            return response()->json($this->costPreview(1, 'Looks up this address in RentCast') + ['free_option' => 'Or place it on the map for free with the US Census lookup (address and county only).']);
        }
        try {
            $record = $provider->lookup($data['address']);
        } catch (ProviderException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }
        if (! $record || ! $record['address_line']) {
            return $this->placeWithCensus($data['address'], 'RentCast has no record for that address, so it was placed with the free US Census lookup (address and county only).');
        }
        $id = app(PropertyStore::class)->upsert('rentcast', $record);

        return response()->json(['id' => $id, 'property' => $this->profile($this->property($id))]);
    }

    /** Saves one HomeHarvest record with its estimate and listing; returns the property id. */
    protected function storeHarvested(array $record): int
    {
        $store = app(PropertyStore::class);
        $id = $store->upsert('homeharvest', $record);
        if ($record['estimate']) {
            $store->valuation($id, 'homeharvest', ['value' => $record['estimate']]);
        }
        if ($record['listing']['status']) {
            $store->listing($id, 'homeharvest', $record['listing']);
        }

        return $id;
    }

    /** Pulls listings for a city, ZIP or address from Realtor.com onto the map. Free. */
    public function importListings(HomeHarvest $harvest)
    {
        abort_unless($this->can()['edit'], 403, 'You need Real Estate edit access to add properties.');
        $data = request()->validate(['location' => 'required|string|min:2|max:120', 'type' => 'required|in:'.implode(',', array_keys(HomeHarvest::TYPES)),
            'days' => 'nullable|integer|min:1|max:365', 'limit' => 'nullable|integer|min:1|max:200']);
        if (! $harvest->configured()) {
            return response()->json(['message' => 'Realtor.com listings are not installed on this server.'], 409);
        }
        try {
            $records = $harvest->area($data['location'], $data['type'], (int) ($data['days'] ?? 30), (int) ($data['limit'] ?? 100));
        } catch (ProviderException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }
        $ids = [];
        foreach ($records as $record) {
            if ($record['address_line'] && $record['lat'] !== null) {
                $ids[] = $this->storeHarvested($record);
            }
        }

        $ids = array_values(array_unique($ids));
        if ($data['type'] === 'foreclosure' && $ids && Wholesaling::enabled()) {
            Wholesaling::mark($ids, 'foreclosure', true);
        }
        $first = $ids ? DB::table('re_properties')->whereIn('id', $ids)->whereNotNull('lat')->first(['lat', 'lng']) : null;
        $noun = match ($data['type']) {
            'foreclosure' => 'foreclosure', 'stale' => 'stale (90+ days)', 'expired' => 'expired or withdrawn', default => strtolower(HomeHarvest::TYPES[$data['type']])
        };

        return response()->json(['count' => count($ids), 'ids' => $ids, 'label' => HomeHarvest::TYPES[$data['type']], 'center' => $first ? [(float) $first->lng, (float) $first->lat] : null,
            'message' => count($ids) ? count($ids).' '.$noun.' listing'.(count($ids) === 1 ? '' : 's').' added from Realtor.com.' : 'No '.$noun.' listings found there.']);
    }

    protected function placeWithCensus(string $address, ?string $note)
    {
        abort_unless($this->can()['edit'], 403, 'You need Real Estate edit access to add properties.');
        try {
            $record = app(CensusGeocoder::class)->lookup($address);
        } catch (ProviderException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }
        if (! $record || ! $record['address_line']) {
            return response()->json(['message' => 'No match for that address. Include the street number, city and state or ZIP.'], 404);
        }
        $id = app(PropertyStore::class)->upsert('census', $record);

        return response()->json(['id' => $id, 'property' => $this->profile($this->property($id)), 'notice' => $note]);
    }

    /** HUD Fair Market Rent for the property's area, by bedroom count. */
    public function rentBenchmark(int $id, HudFairMarketRent $hud)
    {
        $p = $this->property($id);
        if (! $hud->configured()) {
            return response()->json(['configured' => false, 'message' => 'Add a free HUD token in Settings → Property data to see the area rent benchmark.']);
        }
        $fips = $p->fips;
        if (! $fips && $p->lat !== null && ! $p->is_demo) {
            try {
                $county = app(CensusGeocoder::class)->county((float) $p->lat, (float) $p->lng);
            } catch (ProviderException) {
                $county = null;
            }
            if ($county) {
                $fips = $county['fips'];
                DB::table('re_properties')->where('id', $id)->update(array_filter(['fips' => $fips, 'county' => $p->county ? null : $county['name']]));
            }
        }
        if (! $fips || $p->is_demo) {
            return response()->json(['configured' => true, 'benchmark' => null, 'message' => $p->is_demo ? 'Sample properties have no rent benchmark.' : 'County unknown for this property.']);
        }
        try {
            $fmr = $hud->forArea($fips, $p->zip);
        } catch (ProviderException $e) {
            return response()->json(['configured' => true, 'benchmark' => null, 'message' => $e->getMessage()], $e->status === 401 ? 200 : $e->status);
        }
        if (! $fmr) {
            return response()->json(['configured' => true, 'benchmark' => null, 'message' => 'HUD has no Fair Market Rent for this area.']);
        }
        $beds = $p->beds !== null ? max(0, min(4, (int) round((float) $p->beds))) : null;

        return response()->json(['configured' => true, 'benchmark' => $fmr + ['beds' => $beds, 'for_beds' => $beds !== null ? ($fmr['rents'][$beds] ?? null) : null,
            'note' => 'HUD Fair Market Rent, FY'.$fmr['year'].($fmr['zip'] ? ', ZIP '.$fmr['zip'] : '').': a government benchmark for '.($fmr['area'] ?: 'this area').', not this property\'s rent.']]);
    }

    public function refresh(int $id)
    {
        $property = $this->property($id);
        abort_if($property->is_demo, 422, 'Sample properties are not looked up with a provider.');
        $address = trim($property->address_line.($property->unit ? ' '.$property->unit : '').', '.$property->city.', '.$property->state.' '.$property->zip);
        // Free first: Realtor.com through HomeHarvest. RentCast (paid) only when that finds nothing.
        $harvest = app(HomeHarvest::class);
        if ($harvest->configured() && ! request()->boolean('confirm')) {
            try {
                $record = $harvest->lookup($address);
            } catch (ProviderException $e) {
                $record = null;
                $harvestError = $e->getMessage();
            }
            if ($record && $record['address_line'] && strcasecmp(preg_replace('/\W/', '', $record['address_line']), preg_replace('/\W/', '', (string) $property->address_line)) === 0) {
                $saved = $this->storeHarvested($record);

                return response()->json(['property' => $this->profile($this->property($saved)), 'errors' => []]);
            }
            if (! app(RentCast::class)->configured()) {
                return response()->json(['property' => $this->profile($property), 'errors' => [$harvestError ?? 'Realtor.com has no record for this address.']]);
            }
        }
        $provider = app(RentCast::class);
        abort_unless($provider->configured(), 409, 'No property data source is connected.');
        if (! request()->boolean('confirm')) {
            return response()->json($this->costPreview(3, 'Gets a value estimate with comparables, a rent estimate and listing status'));
        }
        $store = app(PropertyStore::class);
        $full = ['full_address' => trim($property->address_line.($property->unit ? ' '.$property->unit : '').', '.$property->city.', '.$property->state.' '.$property->zip)];
        $errors = [];
        foreach (['valuation', 'rent', 'listing'] as $part) {
            try {
                match ($part) {
                    'valuation' => ($v = $provider->valuation($full)) ? $store->valuation($id, 'rentcast', $v) : null,
                    'rent' => $store->rent($id, 'rentcast', $provider->rent($full)),
                    'listing' => ($l = $provider->listing($full)) ? $store->listing($id, 'rentcast', $l) : null,
                };
            } catch (ProviderException $e) {
                $errors[] = ucfirst($part).': '.$e->getMessage();
                if ($e->status === 429) {
                    break;
                }
            }
        }

        return response()->json(['property' => $this->profile($this->property($id)), 'errors' => $errors]);
    }

    public function correct(int $id)
    {
        $this->property($id);
        $data = request()->validate(['field' => 'required|string', 'value' => 'nullable']);
        if (in_array($data['field'], ['owner_names', 'owner_mailing', 'owner_type', 'owner_occupied'], true)) {
            abort_unless($this->can()['owners'], 403, 'You cannot edit owner details.');
        }
        app(PropertyStore::class)->correct($id, $data['field'], $data['value']);

        return response()->json($this->profile($this->property($id)));
    }

    public function toggleComp(int $id, int $comp)
    {
        $this->property($id);
        $row = DB::table('re_property_comps')->where('property_id', $id)->where('id', $comp)->first() ?? abort(404);
        DB::table('re_property_comps')->where('id', $row->id)->update(['excluded' => ! $row->excluded, 'updated_at' => now()]);

        return response()->json($this->comps($id));
    }

    /** Save to the CRM: a lead (company) named by the address, the owner as a contact and, optionally, an opportunity. */
    public function saveToCrm(int $id)
    {
        $property = $this->property($id);
        $data = request()->validate([
            'contact.name' => 'required|string|max:255', 'contact.phone' => 'nullable|string|max:40', 'contact.email' => 'nullable|email|max:255',
            'deal' => 'nullable|boolean', 'deal_title' => 'nullable|string|max:255', 'pipeline_id' => 'nullable|integer', 'value' => 'nullable|numeric|min:0',
        ]);
        $c = $this->context();
        $name = $this->fullAddress($property);
        $result = DB::transaction(function () use ($property, $data, $c, $name) {
            $companyId = $property->organization_id;
            if (! $companyId || ! DB::table('organizations')->where('id', $companyId)->exists()) {
                $company = app(Companies::class)->create(['name' => $name, 'address' => $name], $c);
                $companyId = $company['id'];
            }
            $contact = array_filter(['name' => $data['contact']['name'], 'phone' => $data['contact']['phone'] ?? null, 'email' => $data['contact']['email'] ?? null]);
            $person = $property->person_id && DB::table('persons')->where('id', $property->person_id)->exists() ? ['id' => $property->person_id]
                : app(Contacts::class)->create($contact + ['company_id' => $companyId], $c, false);
            abort_if(empty($person['id']), 403, $person['message'] ?? 'The contact could not be saved.');
            $dealId = $property->opportunity_id;
            if (! empty($data['deal']) && ! $dealId) {
                $deal = app(Deals::class)->create(['title' => ($data['deal_title'] ?? null) ?: $name, 'contact_id' => $person['id'], 'company_id' => $companyId,
                    'pipeline_id' => $data['pipeline_id'] ?? null, 'value' => $data['value'] ?? ($property->est_value ?: 0)], $c, false);
                $dealId = $deal['id'];
            }
            DB::table('re_properties')->where('id', $property->id)->update(['organization_id' => $companyId, 'person_id' => $person['id'], 'opportunity_id' => $dealId,
                'saved_at' => $property->saved_at ?? now(), 'updated_at' => now()]);
            if (! $property->saved_at) {
                // Wholesaling: a new seller lead goes to the next teammate in the rotation, when one is set.
                Wholesaling::distribute($property->id, $companyId, $person['id'], $dealId);
            }

            return ['company_id' => $companyId, 'person_id' => $person['id'], 'opportunity_id' => $dealId];
        });

        return response()->json($result + ['property' => $this->profile($this->property($id))]);
    }

    /** Owner phones and emails: free data first; a paid DataSkip pull only with paid=1 and the passcode. */
    public function skipTrace(int $id, SkipTrace $skip)
    {
        abort_unless($this->can()['owners'], 403, 'You do not have access to owner data.');
        $property = $this->property($id);
        $free = $skip->free($property);
        if (! request()->boolean('paid')) {
            return response()->json(['result' => $free, 'paid_available' => SkipTrace::available()]);
        }
        abort_unless($this->can()['edit'], 403);
        abort_if($property->is_demo, 422, 'Sample properties are not skip traced.');
        abort_unless(SkipTrace::available(), 422, 'Paid skip tracing is not set up for this workspace.');
        $this->checkPasscode();
        try {
            $result = $skip->paid($property, auth()->guard('user')->id());
        } catch (\RuntimeException $e) {
            abort(502, $e->getMessage());
        }
        if ($result['found'] && $property->person_id) {
            $skip->attach((int) $property->person_id, $result);
        }

        return response()->json(['result' => $result, 'paid_available' => true]);
    }

    /** The skip-trace passcode, with a lockout after 5 wrong tries in 10 minutes. */
    protected function checkPasscode(): void
    {
        $key = 'skip-passcode:'.auth()->guard('user')->id();
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429, 'Too many wrong passcodes. Try again in 10 minutes.');
        if (! SkipTrace::passcodeOk(request('passcode'))) {
            RateLimiter::hit($key, 600);
            abort(423, 'That passcode is not right.');
        }
        RateLimiter::clear($key);
    }

    /**
     * ARV and a suggested offer. ARV is the comps' value when 3+ comparables are kept, else the estimated value.
     * Max offer is the 70% rule (ARV x 70%, before repairs); the opening offer starts 10% under that.
     */
    protected function offer(object $p, array $comps): ?array
    {
        $fromComps = ($comps['count'] ?? 0) >= 3 && ! empty($comps['implied_value']);
        $arv = (int) ($fromComps ? $comps['implied_value'] : ($p->est_value ?: $p->list_price ?: 0));
        if ($arv <= 0) {
            return null;
        }
        $max = (int) (round($arv * 0.70 / 1000) * 1000);

        return ['arv' => $arv, 'arv_basis' => $fromComps ? 'From '.$comps['count'].' comparable sales' : 'From the estimated value (add comps for a firmer number)',
            'max_offer' => $max, 'opening_offer' => (int) (round($max * 0.9 / 1000) * 1000),
            'note' => 'Max offer = 70% of ARV, before repairs. Take your repair estimate off the max offer, or run the full analysis.'];
    }

    /** One tap: save everything a quick list or distress filter finds as a named list. */
    public function quickList()
    {
        abort_unless($this->can()['edit'], 403);
        $data = request()->validate(['filters' => 'required|array']);
        $filters = Arr::except(PropertySearch::filters($data['filters']), ['bbox']);
        abort_unless(! empty($filters['distress']) || ! empty($filters['quick']), 422, 'Pick a quick list first.');
        $ids = PropertySearch::query($filters)->limit(5000)->pluck('p.id')->all();
        abort_if(! $ids, 422, 'Nothing matches this list yet.');
        $name = (! empty($filters['distress']) ? Wholesaling::MARKERS[$filters['distress']]['label'] : PropertySearch::QUICK[$filters['quick']]).' · '.now()->format('M j');
        $id = DB::table('re_lists')->insertGetId(['name' => $name, 'filters' => json_encode($filters), 'user_id' => auth()->guard('user')->id(), 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['id' => $id, 'name' => $name, 'added' => $this->addMembers($id, $ids), 'lists' => $this->listRows()]);
    }

    /** The internal BlackSync account this CRM sends call lists to (BlackSync workspace only). */
    protected function blacksync(): ?Connection
    {
        if (app(Tenancy::class)->current()) {
            return null;
        }

        return Connection::query()->where('kind', 'native')->orderBy('id')->get()
            ->first(fn ($c) => ($c->data['account_type'] ?? '') === 'internal' && ! in_array($c->status, ['disconnected', 'auth_expired']) && ($c->data['enabled'] ?? true) === true);
    }

    /** Paused or draft outbound BlackSync campaigns a list can go into. */
    public function campaigns(NativeClient $client)
    {
        abort_unless($this->can()['owners'], 403);
        $connection = $this->blacksync();
        if (! $connection) {
            return response()->json(['connected' => false, 'campaigns' => []]);
        }
        try {
            $result = $client->call($connection, 'list_campaigns', []);
        } catch (\Throwable $e) {
            abort(502, 'BlackSync didn\'t answer. Try again in a minute.');
        }
        $rows = collect($result['campaigns'] ?? (array_is_list($result) ? $result : []))
            ->filter(fn ($c) => is_array($c) && in_array($c['status'] ?? '', ['draft', 'paused'], true) && ($c['direction'] ?? 'outbound') === 'outbound')
            ->map(fn ($c) => ['id' => (string) $c['id'], 'name' => (string) ($c['name'] ?? 'Campaign'), 'status' => $c['status']])->values();

        return response()->json(['connected' => true, 'campaigns' => $rows]);
    }

    /**
     * Send a list's owners into a paused BlackSync campaign. Owners whose skip trace found a callable number become CRM
     * contacts first; Do Not Call numbers are never the number dialed. Preview first (nothing written), then confirm.
     * The campaign stays paused: nothing here starts calling.
     */
    public function listToCampaign(int $list, SkipTrace $skip, CampaignEnrollment $enrollment)
    {
        abort_unless($this->can()['owners'] && $this->can()['edit'], 403);
        abort_unless(DB::table('re_lists')->where('id', $list)->exists(), 404);
        $data = request()->validate(['campaign_id' => 'required|string|max:64', 'confirmed' => 'nullable|boolean']);
        $connection = $this->blacksync() ?? abort(422, 'Connect the BlackSync account in Settings first.');
        try {
            $campaign = $enrollment->campaign($connection, $data['campaign_id']);
        } catch (\Throwable $e) {
            abort(422, $e->getMessage());
        }
        $properties = DB::table('re_properties as p')->join('re_list_members as m', 'm.property_id', '=', 'p.id')->where('m.list_id', $list)->where('p.is_demo', false)->limit(200)->get(['p.*']);
        $plan = ['ready' => [], 'new_contact' => [], 'no_number' => 0];
        foreach ($properties as $p) {
            if ($p->person_id && DB::table('persons')->where('id', $p->person_id)->exists()) {
                $plan['ready'][] = $p;

                continue;
            }
            $found = $skip->free($p);
            $callable = collect($found['phones'] ?? [])->first(fn ($ph) => ! $ph['dnc']);
            $callable ? $plan['new_contact'][] = [$p, $found, $callable] : $plan['no_number']++;
        }
        $summary = ['campaign' => $campaign['name'] ?? 'Campaign', 'properties' => $properties->count(), 'in_crm' => count($plan['ready']),
            'new_contacts' => count($plan['new_contact']), 'no_number' => $plan['no_number'], 'max' => 50];
        if (! request()->boolean('confirmed')) {
            return response()->json(['preview' => $summary]);
        }
        $c = $this->context();
        $people = collect($plan['ready'])->pluck('person_id');
        foreach ($plan['new_contact'] as [$p, $found, $callable]) {
            if ($people->count() >= 50) {
                break;
            }
            $name = $found['owner_name'] ?: (json_decode((string) $p->owner_names, true)[0] ?? 'Owner of '.$p->address_line);
            $companyId = $p->organization_id && DB::table('organizations')->where('id', $p->organization_id)->exists() ? $p->organization_id
                : app(Companies::class)->create(['name' => $this->fullAddress($p), 'address' => $this->fullAddress($p)], $c)['id'];
            $person = app(Contacts::class)->create(array_filter(['name' => $name, 'phone' => $callable['number'], 'email' => $found['emails'][0] ?? null, 'company_id' => $companyId]), $c, false);
            if (empty($person['id'])) {
                continue;
            }
            $skip->attach((int) $person['id'], $found);
            DB::table('re_properties')->where('id', $p->id)->update(['organization_id' => $companyId, 'person_id' => $person['id'], 'saved_at' => $p->saved_at ?? now(), 'updated_at' => now()]);
            $people->push($person['id']);
        }
        $added = 0;
        $skipped = [];
        foreach (app(PersonRepository::class)->getModel()->newQuery()->with('organization')->whereIn('id', $people->unique()->take(50))->get() as $person) {
            try {
                $row = $enrollment->enroll($connection, $person, $data['campaign_id'], auth()->guard('user')->id());
            } catch (\Throwable $e) {
                $row = ['eligible' => false, 'reason' => 'BlackSync didn\'t confirm; check the campaign before trying again'];
            }
            $row['eligible'] ? $added++ : $skipped[$row['reason'] ?? 'Skipped'] = ($skipped[$row['reason'] ?? 'Skipped'] ?? 0) + 1;
        }

        return response()->json(['added' => $added, 'skipped' => $skipped, 'summary' => $summary, 'note' => 'The campaign stays paused. Start it in BlackSync when you\'re ready.']);
    }

    /** Skip trace every property on a list that has no free owner data yet. Needs the passcode. */
    public function skipTraceList(int $list, SkipTrace $skip)
    {
        abort_unless($this->can()['owners'] && $this->can()['edit'], 403);
        abort_unless(DB::table('re_lists')->where('id', $list)->exists(), 404);
        abort_unless(SkipTrace::available(), 422, 'Paid skip tracing is not set up for this workspace.');
        $this->checkPasscode();
        $ids = DB::table('re_list_members')->where('list_id', $list)->pluck('property_id')->all();
        abort_if(count($ids) > 1000, 422, 'Skip trace up to 1,000 properties at a time.');
        try {
            $out = $skip->bulk($ids, auth()->guard('user')->id());
        } catch (\RuntimeException $e) {
            abort(502, $e->getMessage());
        }
        foreach (DB::table('re_properties')->whereIn('id', $ids)->whereNotNull('person_id')->get(['id', 'person_id']) as $p) {
            $row = DB::table('re_skip_traces')->where('property_id', $p->id)->where('found', true)->latest('id')->first();
            if ($row && $row->created_at >= now()->subMinutes(10)) {
                $skip->attach((int) $p->person_id, ['phones' => json_decode($row->phones, true) ?: [], 'emails' => json_decode($row->emails, true) ?: []]);
            }
        }

        return response()->json($out);
    }

    public function task(int $id)
    {
        $property = $this->property($id);
        $data = request()->validate(['title' => 'required|string|max:255', 'due_at' => 'nullable|date', 'notes' => 'nullable|string|max:2000']);
        abort_unless($property->organization_id, 422, 'Save the property to the CRM first, so the task has a lead to belong to.');
        $task = app(Activities::class)->createTask(['title' => $data['title'], 'due_at' => $data['due_at'] ?? null, 'notes' => trim(($data['notes'] ?? '')."\n\nProperty: ".$this->fullAddress($property)),
            'company_id' => $property->organization_id, 'contact_id' => $property->person_id, 'opportunity_id' => $property->opportunity_id], $this->context());

        return response()->json(['task_id' => $task['id']]);
    }

    /** Records that a contact agreed to be called, with where and when. Outreach drafts only include contacts with a record. */
    public function consent(int $id)
    {
        $property = $this->property($id);
        abort_unless($property->person_id, 422, 'Save the owner as a contact first.');
        $data = request()->validate(['source' => 'required|string|max:255', 'obtained_at' => 'required|date|before_or_equal:now', 'scope' => 'required|in:calls,calls_ai_voice', 'revoke' => 'nullable|boolean']);
        $key = 'call_consent:'.$property->person_id;
        if (! empty($data['revoke'])) {
            DB::table('workspace_records')->where('external_key', $key)->update(['status' => 'revoked', 'updated_at' => now()]);
        } else {
            DB::table('workspace_records')->updateOrInsert(['external_key' => $key], ['kind' => 'call_consent', 'organization_id' => $property->organization_id, 'user_id' => auth()->guard('user')->id(),
                'title' => 'Call consent', 'status' => 'active', 'data' => json_encode(['person_id' => $property->person_id, 'source' => $data['source'], 'scope' => $data['scope'], 'obtained_at' => $data['obtained_at']]),
                'created_at' => now(), 'updated_at' => now()]);
        }

        return response()->json($this->profile($this->property($id)));
    }

    /** Evidence-backed summary. Uses the AI model when configured; every reason must cite a field it was given. */
    public function summary(int $id)
    {
        $property = $this->property($id);
        $profile = $this->profile($property);
        $facts = collect($profile['facts'])->filter(fn ($f) => $f['value'] !== null && ! in_array($f['key'], ['owner_names', 'owner_mailing'], true))
            ->mapWithKeys(fn ($f) => [$f['key'] => ['label' => $f['label'], 'value' => $f['value'], 'kind' => $f['kind'], 'source' => $f['source']]])->all();
        $score = $profile['score'];
        $fallback = ['reasons' => array_map(fn ($r) => ['text' => $r['text'], 'evidence' => [$r['field']]], array_filter($score['reasons'], fn ($r) => $r['points'] > 0)),
            'unknowns' => $score['unknowns'], 'next_step' => $property->organization_id ? 'Review the deal analysis and log the next follow-up task.' : 'Save the property to the CRM and confirm the owner\'s contact details.',
            'generated_by' => 'rules'];
        $mistral = app(Mistral::class);
        if (! $mistral->configured()) {
            return response()->json($fallback);
        }
        try {
            $out = $mistral->json([
                ['role' => 'system', 'content' => 'You summarise a US property for a real estate investor. Use only the JSON facts given. Never invent numbers, owners, motives or circumstances. Never mention or infer race, religion, national origin, sex, familial status, disability, age, finances or hardship of people. Return JSON: {"reasons":[{"text":"...","evidence":["fact_key"]}],"unknowns":["..."],"next_step":"...","outreach_draft":"neutral two-sentence opener mentioning only the property address"}. Every reason must list fact keys from the input as evidence. Estimated values must be called estimates.'],
                ['role' => 'user', 'content' => json_encode(['address' => $profile['address'], 'facts' => $facts, 'score_reasons' => $score['reasons']])],
            ], ['max_tokens' => 700]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json($fallback + ['note' => 'The AI summary is unavailable right now; showing the rule-based summary.']);
        }
        $reasons = array_values(array_filter(array_map(fn ($r) => ['text' => mb_substr((string) ($r['text'] ?? ''), 0, 300), 'evidence' => array_values(array_intersect((array) ($r['evidence'] ?? []), array_keys($facts)))], (array) ($out['reasons'] ?? [])),
            fn ($r) => $r['text'] !== '' && $r['evidence']));

        return response()->json(['reasons' => $reasons, 'unknowns' => array_slice(array_map('strval', (array) ($out['unknowns'] ?? [])), 0, 8), 'next_step' => mb_substr((string) ($out['next_step'] ?? ''), 0, 300),
            'outreach_draft' => mb_substr((string) ($out['outreach_draft'] ?? ''), 0, 600), 'generated_by' => 'ai', 'dropped' => count((array) ($out['reasons'] ?? [])) - count($reasons)]);
    }

    // ── Deal analysis ─────────────────────────────────────────────────────

    public function calculate()
    {
        return response()->json(Underwriting::calculate((array) request()->input('inputs', [])));
    }

    public function saveAnalysis(int $id)
    {
        $property = $this->property($id);
        $data = request()->validate(['inputs' => 'required|array', 'notes' => 'nullable|string|max:5000', 'checklist' => 'nullable|array|max:20', 'checklist.*' => 'string|max:120']);
        $results = Underwriting::calculate($data['inputs']) + ['checklist' => array_values($data['checklist'] ?? [])];
        $version = DB::transaction(function () use ($id, $property, $data, $results) {
            $next = (int) DB::table('re_deal_analyses')->where('property_id', $id)->lockForUpdate()->max('version') + 1;
            DB::table('re_deal_analyses')->insert(['property_id' => $id, 'opportunity_id' => $property->opportunity_id, 'version' => $next, 'inputs' => json_encode($results['inputs']),
                'results' => json_encode(Arr::except($results, ['inputs'])), 'status' => 'draft', 'notes' => $data['notes'] ?? null, 'user_id' => auth()->guard('user')->id(), 'created_at' => now(), 'updated_at' => now()]);

            return $next;
        });

        return response()->json(['version' => $version, 'results' => $results]);
    }

    /** Status changes are a manual record only: nothing here sends an offer, signs a contract or moves money. */
    public function analysisStatus(int $id, int $analysis)
    {
        $this->property($id);
        $data = request()->validate(['status' => 'required|in:draft,approved,offer_sent,accepted,declined']);
        $row = DB::table('re_deal_analyses')->where('property_id', $id)->where('id', $analysis)->first() ?? abort(404);
        if ($data['status'] === 'approved') {
            abort_unless(bouncer()->hasPermission('workspace.real_estate.approve'), 403, 'You cannot approve deal analyses.');
        }
        if (in_array($data['status'], ['offer_sent', 'accepted'], true)) {
            abort_unless($row->approved_by, 422, 'Approve this analysis before recording an offer.');
        }
        DB::table('re_deal_analyses')->where('id', $row->id)->update(['status' => $data['status'], 'updated_at' => now()]
            + ($data['status'] === 'approved' ? ['approved_by' => auth()->guard('user')->id()] : []));

        return response()->json(['ok' => true]);
    }

    // ── Lists ─────────────────────────────────────────────────────────────

    public function lists()
    {
        return response()->json($this->listRows());
    }

    public function storeList()
    {
        $data = request()->validate(['name' => 'required|string|max:120', 'ids' => 'nullable|array|max:5000', 'ids.*' => 'integer', 'filters' => 'nullable|array']);
        $id = DB::table('re_lists')->insertGetId(['name' => trim($data['name']), 'filters' => json_encode($data['filters'] ?? null), 'user_id' => auth()->guard('user')->id(), 'created_at' => now(), 'updated_at' => now()]);
        $added = $this->addMembers($id, $data['ids'] ?? []);

        return response()->json(['id' => $id, 'added' => $added, 'lists' => $this->listRows()]);
    }

    public function addToList(int $list)
    {
        DB::table('re_lists')->where('id', $list)->exists() || abort(404);
        $data = request()->validate(['ids' => 'required|array|max:5000', 'ids.*' => 'integer']);

        return response()->json(['added' => $this->addMembers($list, $data['ids']), 'lists' => $this->listRows()]);
    }

    public function removeFromList(int $list)
    {
        $data = request()->validate(['ids' => 'required|array|max:5000', 'ids.*' => 'integer']);
        $removed = DB::table('re_list_members')->where('list_id', $list)->whereIn('property_id', $data['ids'])->delete();
        Wholesaling::recompute($data['ids']);

        return response()->json(['removed' => $removed, 'lists' => $this->listRows()]);
    }

    public function deleteList(int $list)
    {
        $members = DB::table('re_list_members')->where('list_id', $list)->pluck('property_id');
        DB::table('re_lists')->where('id', $list)->delete();
        Wholesaling::recompute($members);

        return response()->json(['lists' => $this->listRows()]);
    }

    /** CSV of a list. Sample properties are left out; owner columns only for people allowed to see owners. */
    public function exportList(int $list): StreamedResponse
    {
        $row = DB::table('re_lists')->find($list) ?? abort(404);
        $owners = $this->can()['owners'];
        $columns = ['address', 'unit', 'city', 'state', 'zip', 'county', 'apn', 'property_type', 'beds', 'baths', 'sqft', 'year_built', 'last_sale_date', 'last_sale_price', 'est_value (estimate)', 'listing_status', 'source'];
        if ($owners) {
            array_push($columns, 'owner_names', 'owner_type');
        }

        return response()->streamDownload(function () use ($list, $owners, $columns) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $columns);
            DB::table('re_properties as p')->join('re_list_members as m', 'm.property_id', '=', 'p.id')->where('m.list_id', $list)->where('p.is_demo', false)->orderBy('p.id')->select('p.*')
                ->chunk(500, function ($rows) use ($out, $owners) {
                    foreach ($rows as $p) {
                        $line = [$p->address_line, $p->unit, $p->city, $p->state, $p->zip, $p->county, $p->apn, $p->property_type, $p->beds, $p->baths, $p->sqft, $p->year_built, $p->last_sale_date, $p->last_sale_price, $p->est_value, $p->listing_status, $p->source];
                        if ($owners) {
                            array_push($line, implode('; ', json_decode($p->owner_names ?? '[]', true) ?: []), $p->owner_type);
                        }
                        // Neutralise spreadsheet formulas.
                        fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $line));
                    }
                });
            fclose($out);
        }, 'property-list-'.preg_replace('/[^a-z0-9]+/i', '-', $row->name).'.csv', ['Content-Type' => 'text/csv']);
    }

    // ── Outreach drafts ───────────────────────────────────────────────────

    /**
     * Who a call campaign could include. People are left out for sample data, no saved contact, no phone,
     * do-not-call or opt-out, or no recorded consent for calls (and for AI voice when the campaign uses AI voice).
     */
    public function outreachPreview()
    {
        $data = request()->validate(['list_id' => 'nullable|integer', 'ids' => 'nullable|array|max:5000', 'ids.*' => 'integer', 'ai_voice' => 'nullable|boolean']);
        $ids = ! empty($data['list_id']) ? DB::table('re_list_members')->where('list_id', $data['list_id'])->pluck('property_id')->all() : ($data['ids'] ?? []);
        abort_if(! $ids, 422, 'Choose a list or select properties first.');
        $aiVoice = (bool) ($data['ai_voice'] ?? true);
        $properties = DB::table('re_properties')->whereIn('id', $ids)->get();
        $personIds = $properties->pluck('person_id')->filter()->unique();
        $persons = DB::table('persons')->whereIn('id', $personIds)->get()->keyBy('id');
        $consents = DB::table('workspace_records')->where('kind', 'call_consent')->where('status', 'active')->whereIn('external_key', $personIds->map(fn ($p) => 'call_consent:'.$p))->get()
            ->mapWithKeys(fn ($r) => [json_decode($r->data, true)['person_id'] ?? 0 => json_decode($r->data, true)]);
        $suppressed = DB::table('workspace_suppressions')->where('kind', 'phone')->pluck('value')->flip();
        $included = [];
        $excluded = [];
        $seen = [];

        foreach ($properties as $p) {
            $person = $p->person_id ? $persons->get($p->person_id) : null;
            $phones = $person ? array_values(array_filter(array_map(fn ($n) => ContactIdentity::phone($n['value'] ?? ''), json_decode($person->contact_numbers ?? '[]', true) ?: []))) : [];
            $reason = match (true) {
                (bool) $p->is_demo => 'Sample data',
                ! $person => 'Not saved as a CRM contact',
                ! $phones => 'No phone number',
                (bool) array_filter($phones, fn ($ph) => isset($suppressed[$ph])) => 'Do not call / opted out',
                ! isset($consents[$person->id]) => 'No recorded consent',
                $aiVoice && ($consents[$person->id]['scope'] ?? '') !== 'calls_ai_voice' => 'Consent does not cover AI voice calls',
                isset($seen[$phones[0]]) => 'Duplicate phone',
                default => null,
            };
            $row = ['property_id' => $p->id, 'address' => $this->fullAddress($p), 'contact' => $person?->name] + (($w = Wholesaling::callWindow($p->state)) ? ['local_time' => $w['local'], 'zone' => $w['zone'], 'callable_now' => $w['open']] : []);
            if ($reason) {
                $excluded[] = $row + ['reason' => $reason];
            } else {
                $seen[$phones[0]] = true;
                $included[] = $row + ['person_id' => $person->id, 'phone' => '•••'.substr($phones[0], -4)];
            }
        }

        return response()->json(['included' => $included, 'excluded' => $excluded, 'reasons' => collect($excluded)->countBy('reason'),
            'calling_hours' => ['start' => Wholesaling::CALL_START, 'end' => Wholesaling::CALL_END, 'outside_now' => collect($included)->where('callable_now', false)->count(),
                'unknown_zone' => collect($included)->whereNull('zone')->count()],
            'variables' => ['contact_name', 'property_address', 'city', 'campaign_type'],
            'note' => 'This only builds a draft. Calls start in BlackSync AI after someone with permission reviews the draft, the calling hours and your outreach policy.']);
    }

    public function outreachDraft()
    {
        $data = request()->validate(['name' => 'required|string|max:120', 'list_id' => 'nullable|integer', 'ids' => 'nullable|array|max:5000', 'campaign_type' => 'required|in:acquisition,listing,follow_up', 'ai_voice' => 'nullable|boolean']);
        $preview = $this->outreachPreview()->getData(true);
        $id = DB::table('workspace_records')->insertGetId(['kind' => 're_outreach_draft', 'user_id' => auth()->guard('user')->id(), 'title' => trim($data['name']), 'status' => 'draft',
            'data' => json_encode(['campaign_type' => $data['campaign_type'], 'ai_voice' => (bool) ($data['ai_voice'] ?? true), 'list_id' => $data['list_id'] ?? null,
                'person_ids' => array_column($preview['included'], 'person_id'), 'excluded' => $preview['reasons'],
                // Calls may only be placed 8 AM to 9 PM in each contact's own time zone.
                'calling_hours' => ['start' => Wholesaling::CALL_START, 'end' => Wholesaling::CALL_END, 'zones' => collect($preview['included'])->mapWithKeys(fn ($r) => [$r['person_id'] => $r['zone'] ?? null])->all()]]),
            'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['id' => $id, 'status' => 'draft', 'included' => count($preview['included']), 'excluded' => count($preview['excluded'])]);
    }

    // ── Settings ──────────────────────────────────────────────────────────

    public function saveProvider(string $provider)
    {
        abort_unless(isset(Registry::PROVIDERS[$provider]) && empty(Registry::PROVIDERS[$provider]['planned']) && empty(Registry::PROVIDERS[$provider]['keyless']), 404);
        $data = request()->validate(['api_key' => 'nullable|string|min:8|max:255', 'monthly_limit' => 'nullable|integer|min:0|max:100000']);
        $connection = Registry::connection($provider);
        $credentials = $connection?->credentials ?? [];
        if (! empty($data['api_key'])) {
            $credentials['api_key'] = trim($data['api_key']);
        }
        abort_if(empty($credentials['api_key']) && ! array_key_exists('monthly_limit', $data), 422, 'Enter a key.');
        $payload = ['credentials' => $credentials, 'status' => 'connected', 'data' => array_filter(['monthly_limit' => $data['monthly_limit'] ?? ($connection?->data['monthly_limit'] ?? null)], fn ($v) => $v !== null)];
        if ($connection) {
            $connection->update($payload);
        } else {
            Connection::query()->create($payload + ['kind' => Registry::KIND, 'provider' => $provider, 'user_id' => auth()->guard('user')->id()]);
        }

        return back()->with('success', Registry::PROVIDERS[$provider]['name'].' saved.');
    }

    public function removeProvider(string $provider)
    {
        Registry::connection($provider)?->delete();

        return back()->with('success', 'Key removed.');
    }

    public function installPipeline(string $preset)
    {
        abort_if(! empty(Pipelines::PRESETS[$preset]['wholesale']) && ! Wholesaling::enabled(), 404);
        $pipeline = app(Pipelines::class)->install($preset);

        return back()->with('success', "Pipeline “{$pipeline->name}” is ready.");
    }

    public function loadSample()
    {
        $count = app(SampleData::class)->load();

        return request()->expectsJson() ? response()->json(['loaded' => $count]) : back()->with('success', $count ? "Loaded {$count} sample properties." : 'Sample data is already loaded.');
    }

    public function removeSample()
    {
        $count = app(SampleData::class)->remove();

        return back()->with('success', "Removed {$count} sample properties.");
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    protected function property(int $id): object
    {
        return DB::table('re_properties')->find($id) ?? abort(404, 'Property not found.');
    }

    protected function can(): array
    {
        $b = bouncer();

        return ['edit' => $b->hasPermission('workspace.real_estate.edit'), 'owners' => $b->hasPermission('workspace.real_estate.owners'),
            'approve' => $b->hasPermission('workspace.real_estate.approve'), 'export' => $b->hasPermission('workspace.real_estate.export'), 'settings' => $b->hasPermission('workspace.real_estate.settings')];
    }

    protected function context(): Context
    {
        return new Context(auth()->guard('user')->user(), ['read', 'write'], null, 'Real Estate');
    }

    protected function costPreview(int $requests, string $what): array
    {
        return ['needs_confirmation' => true, 'requests' => $requests, 'what' => $what, 'provider' => 'RentCast',
            'used_this_month' => Registry::usedThisMonth('rentcast'), 'monthly_limit' => Registry::monthlyLimit('rentcast'),
            'message' => "{$what}. Uses {$requests} RentCast request".($requests > 1 ? 's' : '').' ('.Registry::usedThisMonth('rentcast').' of '.Registry::monthlyLimit('rentcast').' used this month). Cost depends on your RentCast plan.'];
    }

    protected function fullAddress(object $p): string
    {
        return trim($p->address_line.($p->unit ? ' '.$p->unit : '').', '.implode(' ', array_filter([$p->city ? $p->city.',' : null, $p->state, $p->zip])), ' ,');
    }

    protected function center(): array
    {
        // Opened from Land tools: start on the lots brought in most recently.
        if (request('land') && ($lot = DB::table('re_properties')->where('property_type', 'Land')->where('is_demo', false)->whereNotNull('lat')->latest('id')->first(['lat', 'lng']))) {
            return ['lat' => (float) $lot->lat, 'lng' => (float) $lot->lng, 'zoom' => 13];
        }
        $row = DB::table('re_properties')->whereNotNull('lat')->where('is_demo', false)->selectRaw('AVG(lat) as lat, AVG(lng) as lng')->first();
        if ($row && $row->lat) {
            return ['lat' => (float) $row->lat, 'lng' => (float) $row->lng, 'zoom' => 14];
        }

        return ['lat' => 39.5, 'lng' => -98.35, 'zoom' => 3.6];
    }

    /** What the map gets: no owner names, mailing addresses or contacts. */
    protected function point(object $p): array
    {
        $score = OpportunityScore::score($p);

        return ['id' => $p->id, 'lat' => (float) $p->lat, 'lng' => (float) $p->lng, 'value' => $p->list_price ?: $p->est_value, 'listing' => $p->listing_status,
            'saved' => (bool) $p->saved_at, 'score' => $score['score'], 'band' => $score['band'], 'years_held' => $p->last_sale_date ? (int) Carbon::parse($p->last_sale_date)->diffInYears(now()) : null,
            'boundary' => $p->boundary ? json_decode($p->boundary, true) : null];
    }

    protected function rows(array $filters): array
    {
        $sort = in_array(request('sort'), ['value', 'last_sale', 'address', 'score', 'motivation'], true) ? request('sort') : 'address';
        $offset = max(0, (int) base64_decode((string) request('cursor', ''), true));
        $q = PropertySearch::query($filters);
        match ($sort) {
            'value' => $q->orderByRaw('COALESCE(p.list_price, p.est_value) IS NULL, COALESCE(p.list_price, p.est_value) DESC'),
            'last_sale' => $q->orderByRaw('p.last_sale_date IS NULL, p.last_sale_date ASC'),
            'motivation' => $q->orderByDesc('p.motivation')->orderByDesc('p.list_count'),
            default => $q->orderBy('p.address_line'),
        };
        $rows = $q->orderBy('p.id')->offset($offset)->limit(self::PAGE + 1)->get(['p.*']);
        $more = $rows->count() > self::PAGE;

        return ['rows' => $rows->take(self::PAGE)->map(fn ($p) => [
            'id' => $p->id, 'address' => $this->fullAddress($p), 'type' => $p->property_type, 'beds' => $p->beds !== null ? (float) $p->beds : null, 'baths' => $p->baths !== null ? (float) $p->baths : null,
            'sqft' => $p->sqft, 'value' => $p->list_price ?: $p->est_value, 'value_kind' => $p->list_price ? 'asking' : ($p->est_value ? 'estimate' : null),
            'last_sale_date' => $p->last_sale_date, 'last_sale_price' => $p->last_sale_price, 'listing' => $p->listing_status, 'saved' => (bool) $p->saved_at,
            'sample' => (bool) $p->is_demo, 'lat' => $p->lat !== null ? (float) $p->lat : null, 'lng' => $p->lng !== null ? (float) $p->lng : null,
            'motivation' => (int) ($p->motivation ?? 0), 'list_count' => (int) ($p->list_count ?? 0),
            'acres' => $p->property_type === 'Land' ? Land::acres($p->lot_sqft) : null, 'land_use' => $p->property_type === 'Land' ? (Land::facts($p)['use'] ?? null) : null,
        ] + Arr::only(OpportunityScore::score($p), ['score', 'band']))->values(), 'next_cursor' => $more ? base64_encode((string) ($offset + self::PAGE)) : null];
    }

    protected function listRows(): array
    {
        return DB::table('re_lists as l')->leftJoin('re_list_members as m', 'm.list_id', '=', 'l.id')->leftJoin('re_properties as p', 'p.id', '=', 'm.property_id')
            ->groupBy('l.id', 'l.name', 'l.created_at')->orderByDesc('l.created_at')
            ->get(['l.id', 'l.name', DB::raw('COUNT(m.property_id) as members'), DB::raw('SUM(CASE WHEN p.is_demo = 1 THEN 1 ELSE 0 END) as sample')])
            ->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'members' => (int) $l->members, 'sample' => (int) $l->sample])->all();
    }

    protected function addMembers(int $list, array $ids): int
    {
        $ids = DB::table('re_properties')->whereIn('id', array_unique(array_map('intval', $ids)))->pluck('id');
        $existing = DB::table('re_list_members')->where('list_id', $list)->whereIn('property_id', $ids)->pluck('property_id')->flip();
        $rows = $ids->reject(fn ($id) => isset($existing[$id]))->map(fn ($id) => ['list_id' => $list, 'property_id' => $id, 'added_by' => auth()->guard('user')->id(), 'created_at' => now()])->values();
        foreach ($rows->chunk(500) as $chunk) {
            DB::table('re_list_members')->insert($chunk->all());
        }
        Wholesaling::recompute($rows->pluck('property_id'));

        return $rows->count();
    }

    protected function comps(int $id): array
    {
        $property = $this->property($id);
        $comps = DB::table('re_property_comps')->where('property_id', $id)->orderBy('distance_mi')->get()->map(fn ($c) => [
            'id' => $c->id, 'basis' => $c->basis, 'address' => $c->address, 'lat' => $c->lat !== null ? (float) $c->lat : null, 'lng' => $c->lng !== null ? (float) $c->lng : null,
            'beds' => $c->beds !== null ? (float) $c->beds : null, 'baths' => $c->baths !== null ? (float) $c->baths : null, 'sqft' => $c->sqft, 'price' => $c->price,
            'ppsf' => $c->price && $c->sqft ? (int) round($c->price / $c->sqft) : null, 'date' => $c->event_date, 'distance_mi' => $c->distance_mi !== null ? (float) $c->distance_mi : null,
            'status' => $c->status, 'excluded' => (bool) $c->excluded, 'source' => $c->source,
        ]);
        $used = $comps->where('excluded', false)->whereNotNull('ppsf');
        $ppsf = $used->pluck('ppsf')->sort()->values();
        $median = $ppsf->count() ? ($ppsf->count() % 2 ? $ppsf[intdiv($ppsf->count(), 2)] : (int) round(($ppsf[$ppsf->count() / 2 - 1] + $ppsf[$ppsf->count() / 2]) / 2)) : null;
        $dates = $used->pluck('date')->filter()->sort()->values();

        return ['items' => $comps->values(), 'summary' => [
            'count' => $used->count(), 'median_ppsf' => $median, 'implied_value' => $median && $property->sqft ? $median * $property->sqft : null,
            'from' => $dates->first(), 'to' => $dates->last(), 'basis' => $used->pluck('basis')->unique()->values(),
            'method' => 'Median price per square foot of the comparables you kept, times this property\'s square footage. An indication, not an appraisal.',
        ]];
    }

    public function profile(object $p): array
    {
        $fields = json_decode($p->fields ?? '[]', true) ?: [];
        $owners = $this->can()['owners'];
        $labels = [
            'property_type' => 'Type', 'beds' => 'Beds', 'baths' => 'Baths', 'sqft' => 'Living area (sq ft)', 'lot_sqft' => 'Lot (sq ft)', 'year_built' => 'Year built', 'apn' => 'APN',
            'county' => 'County', 'last_sale_date' => 'Last recorded sale', 'last_sale_price' => 'Last recorded sale price', 'assessed_value' => 'Assessed value', 'assessed_year' => 'Assessment year',
            'est_value' => 'Estimated value', 'est_value_low' => 'Estimate, low', 'est_value_high' => 'Estimate, high', 'rent_estimate' => 'Estimated monthly rent',
            'listing_status' => 'Listing status', 'list_price' => 'Asking price', 'listed_at' => 'Listed on',
            'owner_names' => 'Owner of record', 'owner_type' => 'Owner type', 'owner_occupied' => 'Owner occupied', 'owner_mailing' => 'Owner mailing address',
        ];
        $facts = [];
        foreach ($labels as $key => $label) {
            if (str_starts_with($key, 'owner_') && ! $owners) {
                continue;
            }
            $value = in_array($key, PropertyStore::JSON, true) ? json_decode($p->{$key} ?? 'null', true) : $p->{$key};
            $meta = $fields[$key] ?? [];
            $facts[] = ['key' => $key, 'label' => $label, 'value' => $value === '' ? null : $value,
                'kind' => $value === null ? 'missing' : ($meta['kind'] ?? (in_array($key, PropertyStore::ESTIMATES, true) ? 'estimated' : 'observed')),
                'source' => $meta['source'] ?? ($value === null ? null : $p->source), 'as_of' => $meta['as_of'] ?? null, 'conflicts' => $meta['conflicts'] ?? []];
        }

        $events = DB::table('re_property_events')->where('property_id', $p->id)->orderByDesc('event_date')->get()->map(fn ($e) => [
            'date' => $e->event_date, 'kind' => $e->kind, 'price' => $e->price, 'arms_length' => $e->arms_length === null ? null : (bool) $e->arms_length, 'source' => $e->source,
            'document_ref' => $e->document_ref, 'data' => json_decode($e->data ?? '[]', true),
        ]);
        $sales = $events->where('kind', 'sale');
        $consent = $p->person_id ? DB::table('workspace_records')->where('external_key', 'call_consent:'.$p->person_id)->first() : null;

        return [
            'id' => $p->id, 'address' => $this->fullAddress($p), 'address_line' => $p->address_line, 'unit' => $p->unit, 'city' => $p->city, 'state' => $p->state, 'zip' => $p->zip,
            'lat' => $p->lat !== null ? (float) $p->lat : null, 'lng' => $p->lng !== null ? (float) $p->lng : null, 'boundary' => $p->boundary ? json_decode($p->boundary, true) : null,
            'sample' => (bool) $p->is_demo, 'source' => $p->source, 'refreshed_at' => $p->refreshed_at, 'facts' => $facts,
            'history' => ['events' => $events->values(), 'recorded_sales' => $sales->count(), 'arms_length_sales' => $sales->where('arms_length', true)->count(),
                'transfers' => $events->where('kind', 'transfer')->count(),
                'years_owned' => $p->last_sale_date ? (int) Carbon::parse($p->last_sale_date)->diffInYears(now()) : null,
                'note' => 'Sales are recorded sale events with a reported price. Transfers without a price are not counted as sales. Reported loan amounts are original principal, not current balance.'],
            'equity' => ['value' => null, 'note' => 'Unknown: no loan balance data is connected. The value change since the last sale is not equity.'],
            'score' => OpportunityScore::score($p),
            'motivation' => Wholesaling::enabled() ? Wholesaling::motivation(json_decode((string) ($p->distress ?? ''), true) ?: [], (int) ($p->list_count ?? 0)) : null,
            'comps' => $comps = $this->comps($p->id),
            'offer' => $this->offer($p, $comps['summary']),
            'crm' => ['saved' => (bool) $p->saved_at, 'company_id' => $p->organization_id, 'person_id' => $p->person_id, 'opportunity_id' => $p->opportunity_id,
                'company_url' => $p->organization_id ? route('admin.workspace.leads.view', $p->organization_id) : null,
                'opportunity_url' => $p->opportunity_id ? route('admin.leads.view', $p->opportunity_id) : null,
                'contact' => $p->person_id ? DB::table('persons')->where('id', $p->person_id)->value('name') : null,
                'consent' => $consent ? ['status' => $consent->status] + Arr::only(json_decode($consent->data, true) ?: [], ['source', 'scope', 'obtained_at']) : null],
            'lists' => DB::table('re_list_members as m')->join('re_lists as l', 'l.id', '=', 'm.list_id')->where('m.property_id', $p->id)->get(['l.id', 'l.name']),
            'analyses' => DB::table('re_deal_analyses')->where('property_id', $p->id)->orderByDesc('version')->limit(5)->get(['id', 'version', 'status', 'created_at']),
            'land' => Land::isLand($p) ? $this->landProfile($p, $events) : null,
            'can' => $this->can(), 'county_search' => $p->county && $p->state ? 'https://www.google.com/search?q='.urlencode($p->county.' County '.$p->state.' assessor parcel search') : null,
        ];
    }

    /** Land facts for the inspector: acres, use, frontage, values, owner state, years owned, delinquency and the last price. */
    protected function landProfile(object $p, $events): array
    {
        $facts = Land::facts($p);
        $mailing = json_decode((string) $p->owner_mailing, true) ?: [];

        return [
            'use' => $facts['use'] ?? null, 'acres' => $facts['acres'] ?? Land::acres($p->lot_sqft), 'frontage_ft' => $facts['frontage_ft'] ?? null,
            'land_value' => $facts['land_value'] ?? null, 'sev' => $facts['sev'] ?? null, 'floor' => ! empty($facts['sev']) ? $facts['sev'] * 2 : null,
            'out_of_state' => $facts['out_of_state'] ?? Land::outOfState($mailing, $p->state), 'owner_state' => $this->can()['owners'] ? ($mailing['state'] ?? null) : null,
            'years_owned' => Land::yearsOwned($p->last_sale_date), 'delinquent' => $facts['delinquent'] ?? null,
            'company_owner' => $p->owner_type === 'organization', 'absentee' => $p->owner_occupied === 0 || $p->owner_occupied === false,
            'priced' => isset($facts['market_value']) ? array_intersect_key($facts, array_flip(['market_value', 'per_acre', 'offer', 'offer_pct', 'priced_on', 'priced_from'])) : null,
            'pct' => (int) ($facts['offer_pct'] ?? Land::OFFER_PCT),
            'wholesaling' => Wholesaling::enabled(),
            'routes' => Wholesaling::enabled() ? ['price' => route('admin.workspace.real_estate.land.price', $p->id), 'pipeline' => route('admin.workspace.real_estate.land.pipeline', $p->id),
                'neighbors' => route('admin.workspace.real_estate.land.neighbors', $p->id)] : null,
        ];
    }

    protected function routes(): array
    {
        return [
            'search' => route('admin.workspace.real_estate.search'), 'rows' => route('admin.workspace.real_estate.rows'), 'area' => route('admin.workspace.real_estate.area'),
            'show' => route('admin.workspace.real_estate.show', '__ID__'), 'rent_benchmark' => route('admin.workspace.real_estate.rent_benchmark', '__ID__'), 'lookup' => route('admin.workspace.real_estate.lookup'), 'listings' => route('admin.workspace.real_estate.listings'), 'refresh' => route('admin.workspace.real_estate.refresh', '__ID__'),
            'correct' => route('admin.workspace.real_estate.correct', '__ID__'), 'save' => route('admin.workspace.real_estate.save', '__ID__'), 'task' => route('admin.workspace.real_estate.task', '__ID__'),
            'consent' => route('admin.workspace.real_estate.consent', '__ID__'), 'skip' => route('admin.workspace.real_estate.skip', '__ID__'), 'skipList' => route('admin.workspace.real_estate.lists.skip', '__LIST__'), 'quickList' => route('admin.workspace.real_estate.lists.quick'), 'campaigns' => route('admin.workspace.real_estate.campaigns'), 'listCampaign' => route('admin.workspace.real_estate.lists.campaign', '__LIST__'), 'summary' => route('admin.workspace.real_estate.summary', '__ID__'),
            'comp' => route('admin.workspace.real_estate.comp', ['__ID__', '__COMP__']), 'analyze' => route('admin.workspace.real_estate.analyze', '__ID__'),
            'calculate' => route('admin.workspace.real_estate.calculate'), 'saveAnalysis' => route('admin.workspace.real_estate.analysis.store', '__ID__'),
            'analysisStatus' => route('admin.workspace.real_estate.analysis.status', ['__ID__', '__ANALYSIS__']),
            'lists' => route('admin.workspace.real_estate.lists.index'), 'listStore' => route('admin.workspace.real_estate.lists.store'),
            'listAdd' => route('admin.workspace.real_estate.lists.add', '__LIST__'), 'listRemove' => route('admin.workspace.real_estate.lists.remove', '__LIST__'),
            'listDelete' => route('admin.workspace.real_estate.lists.delete', '__LIST__'), 'listExport' => route('admin.workspace.real_estate.lists.export', '__LIST__'),
            'outreachPreview' => route('admin.workspace.real_estate.outreach.preview'), 'outreachDraft' => route('admin.workspace.real_estate.outreach.draft'),
            'sample' => route('admin.workspace.real_estate.sample.load'), 'settings' => route('admin.workspace.real_estate.settings'),
        ];
    }
}
