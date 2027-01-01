<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Webkul\Workspace\Ai\AiException;
use Webkul\Workspace\Ai\Mistral;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\Tools\Companies;
use Webkul\Workspace\Mcp\Tools\Deals;
use Webkul\Workspace\RealEstate\BuyerFinder;
use Webkul\Workspace\RealEstate\Estates\WholesaleCommand;
use Webkul\Workspace\RealEstate\PropertySearch;
use Webkul\Workspace\RealEstate\PropertyStore;
use Webkul\Workspace\RealEstate\Providers\CensusGeocoder;
use Webkul\Workspace\RealEstate\Providers\HomeHarvest;
use Webkul\Workspace\RealEstate\Providers\ProviderException;
use Webkul\Workspace\RealEstate\Providers\Registry;
use Webkul\Workspace\RealEstate\Swarm;
use Webkul\Workspace\RealEstate\Wholesaling;
use Webkul\Workspace\Repositories\RecordRepository;

/**
 * Wholesaling in real estate workspaces: the deal board (contract terms, due-diligence countdown, matched buyers),
 * the cash buyer list and seller distress markers. Hidden (404) everywhere else. Nothing here sends a message:
 * a deal blast becomes Jarvis drafts that wait in the inbox for review.
 */
class WholesaleController extends Controller
{
    public function callAction($method, $parameters)
    {
        // The switch itself stays reachable so a real estate workspace can turn the tools on or off.
        abort_unless(config('workspace.real_estate.enabled'), 404);
        if ($method !== 'toggle' && ! Wholesaling::enabled()) {
            // A link to a wholesale page while the tools are off explains them instead of ending in a 404.
            abort_unless(request()->isMethod('GET') && ! request()->expectsJson(), 404);

            return response()->view('workspace::real-estate.wholesale-off');
        }

        return parent::callAction($method, $parameters);
    }

    // ── Deals ────────────────────────────────────────────────────────────

    public function deals()
    {
        $pipeline = Wholesaling::pipeline();
        $deals = Wholesaling::deals($this->authorizedUserIds());
        $stages = $pipeline ? DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $pipeline->id)->orderBy('sort_order')->get(['id', 'name', 'code']) : collect();
        $buyers = DB::table('re_buyers')->pluck('name', 'id');
        $board = $deals->map(function ($d) use ($buyers) {
            $stage = mb_strtolower($d->stage);
            $d->matches = $stage === 'dispositions' ? Wholesaling::matches($d) : collect();
            $d->buyer_name = $d->buyer_id ? ($buyers[$d->buyer_id] ?? null) : null;
            $d->under_contract = in_array($stage, ['under contract', 'dispositions', 'assigned'], true);

            return $d;
        });
        $fees = fn ($rows) => (int) $rows->sum(fn ($d) => (int) $d->assignment_fee);

        return view('workspace::real-estate.wholesale', [
            'pipeline' => $pipeline, 'stages' => $stages, 'deals' => $board,
            'command' => rescue(fn () => WholesaleCommand::summary($this->authorizedUserIds()), null),
            'totals' => [
                'open' => $board->whereNotIn('stage_code', ['won', 'lost'])->count(),
                'pending_fees' => $fees($board->filter(fn ($d) => in_array(mb_strtolower($d->stage), ['under contract', 'dispositions', 'assigned'], true))),
                'closed_fees' => $fees($board->where('stage_code', 'won')),
                'urgent' => $board->filter(fn ($d) => $d->countdown && ! $d->countdown['ended'] && $d->countdown['urgent'] && $d->stage_code !== 'won')->count(),
            ],
            'buyerCount' => DB::table('re_buyers')->where('active', true)->count(),
            'statuses' => Wholesaling::BUYER_STATUSES,
            'canEdit' => bouncer()->hasPermission('workspace.real_estate.edit'),
            'canSettings' => bouncer()->hasPermission('workspace.real_estate.settings'),
        ]);
    }

    public function saveTerms(int $id)
    {
        $deal = $this->deal($id);
        $data = request()->validate([
            'contract_price' => 'nullable|numeric|min:0|max:1000000000',
            'assignment_fee' => 'nullable|numeric|min:0|max:100000000',
            'contract_signed_at' => 'nullable|date',
            'due_diligence_hours' => 'nullable|integer|min:1|max:2160',
            'title_company' => 'nullable|string|max:150',
            'closing_date' => 'nullable|date',
            'notes' => 'nullable|string|max:5000',
        ]);
        DB::table('re_deal_terms')->updateOrInsert(['opportunity_id' => $deal->id], [
            'contract_price' => isset($data['contract_price']) ? (int) round($data['contract_price']) : null,
            'assignment_fee' => isset($data['assignment_fee']) ? (int) round($data['assignment_fee']) : null,
            'contract_signed_at' => $data['contract_signed_at'] ?? null,
            'due_diligence_hours' => $data['due_diligence_hours'] ?? 48,
            'title_company' => $data['title_company'] ?? null,
            'closing_date' => $data['closing_date'] ?? null,
            'notes' => $data['notes'] ?? null,
            'updated_at' => now(),
        ]);
        DB::table('re_deal_terms')->where('opportunity_id', $deal->id)->whereNull('created_at')->update(['created_at' => now()]);

        return back()->with('success', 'Contract terms saved for '.$deal->title.'.');
    }

    public function buyerStatus(int $id, int $buyer)
    {
        $deal = $this->deal($id);
        $data = request()->validate(['status' => ['required', Rule::in(array_keys(Wholesaling::BUYER_STATUSES))], 'score' => 'nullable|integer|min:0|max:100']);
        Wholesaling::setBuyerStatus($deal->id, $buyer, $data['status'], $data['score'] ?? null);

        return back()->with('success', 'Buyer updated.');
    }

    /** Deal blast: one Jarvis draft per chosen buyer with an email. Drafts wait in the inbox; nothing is sent. */
    public function blast(int $id)
    {
        $deal = $this->deal($id);
        $data = request()->validate(['buyer_ids' => 'required|array|min:1|max:50', 'buyer_ids.*' => 'integer']);
        $deal = Wholesaling::deals($this->authorizedUserIds())->firstWhere('id', $deal->id) ?? abort(404);
        $scores = Wholesaling::matches($deal, 200)->mapWithKeys(fn ($m) => [$m['buyer']->id => $m['score']]);
        $user = $this->currentUser();
        $made = 0;
        $skipped = [];
        foreach (DB::table('re_buyers')->whereIn('id', $data['buyer_ids'])->get() as $buyer) {
            if (! $buyer->email || ! filter_var($buyer->email, FILTER_VALIDATE_EMAIL)) {
                $skipped[] = $buyer->name;

                continue;
            }
            $email = Wholesaling::blastEmail($deal, $buyer, $user->name);
            app(RecordRepository::class)->getModel()->newQuery()->create([
                'kind' => 'jarvis_draft', 'organization_id' => $deal->organization_id, 'user_id' => $user->id, 'status' => 'pending',
                'title' => Str::limit($email['subject'], 250, ''),
                'data' => $email + ['lead' => $deal->title, 'lead_url' => route('admin.workspace.real_estate.wholesale'), 'instruction' => 'Deal blast to a matched cash buyer'],
            ]);
            Wholesaling::setBuyerStatus($deal->id, $buyer->id, 'drafted', $scores[$buyer->id] ?? null);
            $made++;
        }
        $message = $made ? "{$made} deal blast draft".($made === 1 ? '' : 's').' ready to review in Inbox › Jarvis drafts. Nothing was sent.' : 'No drafts made.';
        if ($skipped) {
            $message .= ' No email on file for '.implode(', ', $skipped).'.';
        }

        return back()->with($made ? 'success' : 'error', $message);
    }

    // ── Buyers ───────────────────────────────────────────────────────────

    public function buyers()
    {
        $buyers = DB::table('re_buyers')->orderByDesc('active')->orderByDesc('reliability')->orderBy('name')->get()->map(function ($b) {
            foreach (['zips', 'states', 'property_types'] as $key) {
                $b->{$key} = json_decode((string) $b->{$key}, true) ?: [];
            }

            return $b;
        });

        return view('workspace::real-estate.buyers', ['buyers' => $buyers, 'types' => PropertySearch::TYPES, 'funding' => Wholesaling::FUNDING,
            'canEdit' => bouncer()->hasPermission('workspace.real_estate.edit')]);
    }

    /** Investor buyers found in a ZIP's purchase records. Shows the last scan for free; scanning again is one RentCast request. */
    public function findBuyers()
    {
        $zip = preg_replace('/\D/', '', (string) request('zip'));
        $scan = null;
        if (strlen($zip) === 5) {
            $row = DB::table('workspace_records')->where('external_key', 're_buyer_scan:'.$zip)->first();
            $scan = $row ? json_decode((string) $row->data, true) + ['updated_at' => $row->updated_at] : null;
        }
        $saved = DB::table('re_buyers')->pluck('name')->flip();
        $recent = DB::table('workspace_records')->where('kind', 're_buyer_scan')->latest('updated_at')->limit(8)->get(['title', 'external_key', 'updated_at']);

        return view('workspace::real-estate.find-buyers', ['zip' => $zip, 'scan' => $scan, 'saved' => $saved, 'recent' => $recent,
            'rentcast' => Registry::configured('rentcast'), 'used' => Registry::usedThisMonth('rentcast'), 'limit' => Registry::monthlyLimit('rentcast'),
            'canEdit' => bouncer()->hasPermission('workspace.real_estate.edit')]);
    }

    public function scanBuyers()
    {
        $zip = request()->validate(['zip' => 'required|digits:5'])['zip'];
        try {
            $result = app(BuyerFinder::class)->scan($zip, (bool) request('fresh'));
        } catch (ProviderException $e) {
            return redirect()->route('admin.workspace.real_estate.buyers.find', ['zip' => $zip])->with('error', $e->getMessage());
        }

        return redirect()->route('admin.workspace.real_estate.buyers.find', ['zip' => $zip])
            ->with('success', count($result['buyers']).' investor buyers found in '.$result['sales'].' recent sales in '.$zip.'.');
    }

    public function saveFoundBuyers()
    {
        $data = request()->validate(['zip' => 'required|digits:5', 'keys' => 'required|array|min:1', 'keys.*' => 'string|size:32']);
        $scan = json_decode((string) DB::table('workspace_records')->where('external_key', 're_buyer_scan:'.$data['zip'])->value('data'), true) ?: [];
        $chosen = collect($scan['buyers'] ?? [])->whereIn('key', $data['keys'])->all();
        $n = app(BuyerFinder::class)->save($chosen, $this->currentUser()->id);

        return back()->with('success', $n.' buyer'.($n === 1 ? '' : 's').' added to your cash buyer list.');
    }

    /** Import a buyer list (a PropStream, Excel or Google Sheets export saved as CSV). Columns are matched by their headers. */
    public function importBuyers()
    {
        request()->validate(['file' => 'required|file|mimes:csv,txt|max:5120']);
        $rows = array_map('str_getcsv', preg_split('/\r\n|\r|\n/', trim((string) file_get_contents(request()->file('file')->getRealPath()))));
        $head = array_map(fn ($h) => Str::slug(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h), '_'), array_shift($rows) ?: []);
        $col = function (array $names) use ($head) {
            foreach ($names as $n) {
                if (($i = array_search($n, $head, true)) !== false) {
                    return $i;
                }
            }

            return null;
        };
        $map = ['name' => $col(['name', 'buyer', 'buyer_name', 'full_name', 'owner_name', 'owner_1_name', 'contact', 'contact_name']), 'first' => $col(['first_name', 'owner_1_first_name']),
            'last' => $col(['last_name', 'owner_1_last_name']), 'company' => $col(['company', 'company_name', 'entity', 'llc']), 'email' => $col(['email', 'email_address', 'email_1']),
            'phone' => $col(['phone', 'phone_number', 'mobile', 'cell', 'phone_1']), 'zips' => $col(['zips', 'zip_codes', 'zip', 'zip_code', 'buy_zips', 'areas']),
            'states' => $col(['states', 'state']), 'types' => $col(['property_types', 'property_type', 'types']), 'min' => $col(['price_min', 'min_price', 'minimum']),
            'max' => $col(['price_max', 'max_price', 'maximum', 'budget']), 'notes' => $col(['notes', 'note', 'comments'])];
        abort_if($map['name'] === null && $map['first'] === null && $map['company'] === null && $map['email'] === null, 422, 'The file needs a name, company or email column.');
        $cell = fn ($r, $k) => $map[$k] === null ? null : (trim((string) ($r[$map[$k]] ?? '')) ?: null);
        $money = fn ($v) => $v === null ? null : ((int) preg_replace('/\D/', '', $v) ?: null);
        $list = fn ($v) => $v === null ? [] : array_values(array_filter(array_map('trim', preg_split('/[,;|\/]+/', $v))));
        $added = $skipped = 0;
        foreach (array_slice($rows, 0, 5000) as $r) {
            $name = $cell($r, 'name') ?: trim($cell($r, 'first').' '.$cell($r, 'last')) ?: $cell($r, 'company') ?: $cell($r, 'email');
            $email = filter_var($cell($r, 'email'), FILTER_VALIDATE_EMAIL) ?: null;
            if (! $name || DB::table('re_buyers')->where('name', Str::limit($name, 150, ''))->orWhere(fn ($q) => $email ? $q->where('email', $email) : $q->whereRaw('0=1'))->exists()) {
                $skipped++;

                continue;
            }
            DB::table('re_buyers')->insert(['name' => Str::limit($name, 150, ''), 'company' => Str::limit((string) $cell($r, 'company'), 150, '') ?: null, 'email' => $email,
                'phone' => Str::limit((string) $cell($r, 'phone'), 50, '') ?: null, 'zips' => json_encode(array_values(array_filter($list($cell($r, 'zips')), fn ($z) => preg_match('/^\d{5}$/', $z)))),
                'states' => json_encode(array_map('strtoupper', array_filter($list($cell($r, 'states')), fn ($s) => strlen($s) === 2))), 'property_types' => json_encode($list($cell($r, 'types'))),
                'price_min' => $money($cell($r, 'min')), 'price_max' => $money($cell($r, 'max')), 'funding' => 'either', 'reliability' => 100, 'closed_count' => 0, 'backed_out_count' => 0,
                'notes' => $cell($r, 'notes'), 'active' => true, 'user_id' => $this->currentUser()->id, 'created_at' => now(), 'updated_at' => now()]);
            $added++;
        }

        return back()->with('success', "Imported {$added} buyer".($added === 1 ? '' : 's').($skipped ? ", skipped {$skipped} (already on the list or no name)" : '').'.');
    }

    public function storeBuyer()
    {
        DB::table('re_buyers')->insert($this->buyerData() + ['user_id' => $this->currentUser()->id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'Buyer added.');
    }

    public function updateBuyer(int $buyer)
    {
        DB::table('re_buyers')->where('id', $buyer)->exists() || abort(404);
        DB::table('re_buyers')->where('id', $buyer)->update($this->buyerData(true) + ['updated_at' => now()]);

        return back()->with('success', 'Buyer saved.');
    }

    // ── Distress markers ─────────────────────────────────────────────────

    public function mark()
    {
        $data = request()->validate(['ids' => 'required|array|min:1|max:5000', 'ids.*' => 'integer', 'marker' => ['required', Rule::in(array_keys(Wholesaling::MARKERS))], 'on' => 'required|boolean']);
        $changed = Wholesaling::mark($data['ids'], $data['marker'], (bool) $data['on']);

        return response()->json(['changed' => $changed]);
    }

    // ── Field Scout (driving for dollars) ────────────────────────────────

    // ── Swarm analysis: many listings at once, each with a quick wholesale read ──

    public function swarm()
    {
        return view('workspace::real-estate.swarm', ['config' => [
            'routes' => ['run' => route('admin.workspace.real_estate.swarm.run'), 'comps' => route('admin.workspace.real_estate.swarm.comps'), 'repairs' => route('admin.workspace.real_estate.swarm.repairs'),
                'save' => route('admin.workspace.real_estate.swarm.save')],
            'pipelines' => bouncer()->hasPermission('workspace.edit') ? DB::table('lead_pipelines')->orderByRaw('LOWER(name) = ? DESC', [mb_strtolower(Wholesaling::PIPELINE)])
                ->orderByDesc('is_default')->orderBy('name')->get(['id', 'name'])->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->all() : [],
            'rehab' => Swarm::REHAB, 'rehabCap' => Swarm::REHAB_CAP, 'pct' => Swarm::OFFER_PCT, 'canSave' => bouncer()->hasPermission('workspace.real_estate.edit'), 'ai' => app(Mistral::class)->configured(),
            'place' => DB::table('re_properties')->whereNotNull('city')->where('is_demo', false)->orderByDesc('id')->value(DB::raw("CONCAT(city, ', ', state)")),
        ]]);
    }

    /** One batch: for sale (on market) or off market (expired, withdrawn) plus foreclosures, read as deals. Saves nothing. */
    public function swarmRun(HomeHarvest $harvest)
    {
        $data = request()->validate(['location' => 'required|string|min:2|max:120', 'market' => 'required|in:on,off', 'batch' => 'required|in:for_sale,stale,foreclosure,expired',
            'limit' => 'required|integer|min:1|max:250']);
        if (! $harvest->configured()) {
            return response()->json(['message' => 'Realtor.com listings are not installed on this server.'], 409);
        }
        try {
            $records = $harvest->area($data['location'], $data['batch'], $data['batch'] === 'expired' ? 365 : 120, (int) $data['limit']);
        } catch (ProviderException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }
        // Houses only: land, lots and mobile homes skew the numbers (a lot has no size to repair).
        $deals = collect($records)->filter(fn ($r) => $r['address_line'] && $r['lat'] !== null && ! preg_match('/land|lot|mobile|farm/i', (string) $r['property_type']))
            ->map(fn ($r) => Swarm::deal($r + ['foreclosure' => $data['batch'] === 'foreclosure'], $data['market']))->values()->all();
        Swarm::remember($deals);

        return response()->json(['deals' => $deals, 'count' => count($deals)]);
    }

    /** Sold homes near one deal, with an ARV from the median price per square foot. Free. */
    public function swarmComps(HomeHarvest $harvest)
    {
        $deal = Swarm::find((string) request()->validate(['key' => 'required|string|size:16'])['key']);
        abort_unless($deal, 404, 'Run the swarm again: this property is no longer in memory.');
        $radius = (float) request()->input('radius', 1);
        try {
            $comps = $harvest->comps($deal['full'], max(0.25, min(3, $radius)), 180, 24);
        } catch (ProviderException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }
        $rows = collect($comps)->reject(fn ($c) => strtolower($c['address_line']) === strtolower($deal['address']))
            ->map(fn ($c) => ['address' => $c['address_line'], 'city' => $c['city'], 'zip' => $c['zip'], 'lat' => $c['lat'] !== null ? (float) $c['lat'] : null, 'lng' => $c['lng'] !== null ? (float) $c['lng'] : null,
                'beds' => $c['beds'], 'baths' => $c['baths'], 'sqft' => $c['sqft'], 'sold_price' => $c['sold_price'], 'sold_date' => $c['sold_date'], 'photo' => $c['photos'][0] ?? null,
                'miles' => Swarm::miles($deal['lat'], $deal['lng'], $c['lat'] !== null ? (float) $c['lat'] : null, $c['lng'] !== null ? (float) $c['lng'] : null),
                'per_sqft' => $c['sqft'] ? (int) round($c['sold_price'] / $c['sqft']) : null])
            ->sortBy(fn ($c) => abs(($c['sqft'] ?? 0) - ($deal['sqft'] ?? 0)) + ($c['miles'] ?? 1) * 400)->take(12)->values()->all();

        return response()->json(['comps' => $rows, 'arv' => Swarm::arvFromComps($deal['sqft'], array_slice($rows, 0, 6)), 'radius' => $radius]);
    }

    /** AI repair list from the listing photos (a few cents of AI at most, cached for a week). */
    public function swarmRepairs(Mistral $ai)
    {
        $deal = Swarm::find((string) request()->validate(['key' => 'required|string|size:16'])['key']);
        abort_unless($deal, 404, 'Run the swarm again: this property is no longer in memory.');
        if (! $ai->configured()) {
            return response()->json(['message' => 'The AI model is not set up for this workspace.'], 409);
        }
        try {
            return response()->json(Swarm::repairs($deal, $ai));
        } catch (AiException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** Keep one property: it joins Explore and the deal analyzer with its photos and the numbers chosen here. */
    public function swarmSave()
    {
        abort_unless(bouncer()->hasPermission('workspace.real_estate.edit'), 403, 'You need Real Estate edit access to save properties.');
        $data = request()->validate(['key' => 'required|string|size:16', 'arv' => 'nullable|integer|min:0|max:100000000', 'rehab' => 'nullable|integer|min:0|max:10000000', 'pct' => 'nullable|integer|min:30|max:100',
            'pipeline_id' => 'nullable|integer|exists:lead_pipelines,id', 'offer' => 'nullable|integer|min:0|max:100000000']);
        $deal = Swarm::find($data['key']);
        abort_unless($deal, 404, 'Run the swarm again: this property is no longer in memory.');
        $store = app(PropertyStore::class);
        $id = $store->upsert('homeharvest', ['provider_id' => null, 'address_line' => $deal['address'], 'unit' => null, 'city' => $deal['city'], 'state' => $deal['state'], 'zip' => $deal['zip'],
            'county' => null, 'fips' => null, 'lat' => $deal['lat'], 'lng' => $deal['lng'], 'property_type' => null, 'beds' => $deal['beds'], 'baths' => $deal['baths'], 'sqft' => $deal['sqft'],
            'lot_sqft' => null, 'year_built' => $deal['year_built'], 'last_sale_date' => $deal['last_sale_date'], 'last_sale_price' => $deal['last_sale_price'], 'assessed_value' => null, 'events' => []]);
        if ($deal['arv']) {
            $store->valuation($id, 'homeharvest', ['value' => (int) ($data['arv'] ?? $deal['arv'])]);
        }
        if ($deal['status']) {
            $store->listing($id, 'homeharvest', ['status' => $deal['status'], 'price' => $deal['price'], 'listed_at' => null, 'days_on_market' => $deal['days_on_market'], 'url' => $deal['url'], 'events' => []]);
        }
        $row = DB::table('re_properties')->where('id', $id)->first(['fields']);
        $fields = json_decode((string) ($row->fields ?? '[]'), true) ?: [];
        $fields['swarm'] = ['photos' => array_slice($deal['photos'], 0, 16), 'description' => $deal['description'], 'signals' => $deal['signals'],
            'arv' => $data['arv'] ?? $deal['arv'], 'rehab' => $data['rehab'] ?? $deal['rehab'], 'pct' => $data['pct'] ?? Swarm::OFFER_PCT, 'saved_at' => now()->toIso8601String()];
        DB::table('re_properties')->where('id', $id)->update(['fields' => json_encode($fields), 'updated_at' => now()]);
        $out = ['id' => $id, 'message' => 'Saved. It is on the Explore map and in the deal analyzer.', 'analyze' => route('admin.workspace.real_estate.analyze', $id)];

        if (! empty($data['pipeline_id'])) {
            $out = $this->swarmToPipeline($id, $deal, (int) $data['pipeline_id'], $data['offer'] ?? null) + $out;
        }

        return response()->json($out);
    }

    /**
     * Put a Swarm property on a pipeline: a company named for the address, an owner contact to fill in,
     * and a deal in the pipeline's first stage. A property already on a pipeline keeps its deal.
     */
    protected function swarmToPipeline(int $propertyId, array $deal, int $pipelineId, ?int $offer): array
    {
        abort_unless(bouncer()->hasPermission('workspace.edit'), 403, 'You need edit access to add deals to a pipeline.');
        $property = DB::table('re_properties')->find($propertyId);
        $pipeline = DB::table('lead_pipelines')->find($pipelineId);
        $lead = $property->opportunity_id ? DB::table('leads')->find($property->opportunity_id) : null;

        if (! $lead) {
            $name = trim($deal['address'].', '.implode(' ', array_filter([$deal['city'] ? $deal['city'].',' : null, $deal['state'], $deal['zip']])), ' ,');
            $context = new Context(auth()->guard('user')->user(), ['read', 'write'], null, 'Swarm analysis');
            $opportunity = ['title' => $name, 'pipeline_id' => $pipelineId, 'value' => (int) ($offer ?? 0), 'tags' => ['Swarm']];
            $result = app(Companies::class)->create(['name' => $name, 'address' => $name, 'tags' => ['Swarm'],
                'contact' => ['name' => 'Owner of '.$deal['address'], 'job_title' => 'Property owner (not looked up yet)'],
                'opportunity' => $opportunity], $context);

            if (! empty($result['duplicate'])) {
                // The address is already a company: add the deal to it instead of a second company.
                $dealResult = app(Deals::class)->create($opportunity + ['company_id' => $result['id']], $context, false);
                $result = ['id' => $result['id'], 'contact_id' => DB::table('persons')->where('organization_id', $result['id'])->orderBy('id')->value('id'), 'opportunity_id' => $dealResult['id'] ?? null];
            }
            DB::table('re_properties')->where('id', $propertyId)->update(['organization_id' => $result['id'], 'person_id' => $result['contact_id'] ?? null,
                'opportunity_id' => $result['opportunity_id'] ?? null, 'saved_at' => now(), 'updated_at' => now()]);
            $lead = DB::table('leads')->find($result['opportunity_id'] ?? 0);
            $added = true;
        }
        abort_unless($lead, 422, 'The deal could not be created.');
        $onPipeline = DB::table('lead_pipelines')->where('id', $lead->lead_pipeline_id)->value('name');
        $organizationId = DB::table('persons')->where('id', $lead->person_id)->value('organization_id');

        return ['deal_id' => $lead->id, 'pipeline' => $onPipeline,
            'message' => ! empty($added) ? 'Added to '.$pipeline->name.'.' : 'Already on '.$onPipeline.'.',
            'deal_url' => $organizationId ? route('admin.workspace.leads.view', [$organizationId, 'opportunity' => $lead->id]) : route('admin.leads.view', $lead->id),
            'board_url' => route('admin.workspace.opportunities.index', ['pipeline' => $lead->lead_pipeline_id])];
    }

    public function scout()
    {
        $recent = DB::table('workspace_records as r')->where('r.kind', 're_scout')->latest('r.id')->limit(25)->get()->map(function ($r) {
            $data = json_decode((string) $r->data, true) ?: [];
            $p = DB::table('re_properties')->find($data['property_id'] ?? 0);

            return (object) ['at' => $r->created_at, 'notes' => $data['notes'] ?? null, 'markers' => $data['markers'] ?? [], 'by' => DB::table('users')->where('id', $r->user_id)->value('name'),
                'property' => $p, 'owner' => $p?->user_id ? DB::table('users')->where('id', $p->user_id)->value('name') : null];
        });

        return view('workspace::real-estate.scout', ['recent' => $recent, 'markers' => Wholesaling::MARKERS, 'canEdit' => bouncer()->hasPermission('workspace.real_estate.edit')]);
    }

    public function storeScout()
    {
        $data = request()->validate([
            'address' => 'required|string|min:5|max:255',
            'notes' => 'nullable|string|max:2000',
            'markers' => 'nullable|array',
            'markers.*' => [Rule::in(array_keys(Wholesaling::MARKERS))],
        ]);
        $address = trim(preg_replace('/\s+/', ' ', $data['address']));
        $match = rescue(fn () => app(CensusGeocoder::class)->lookup($address), null, false);
        $record = $match ?: $this->parseAddress($address);
        $record['provider_id'] = 'scout:'.md5(mb_strtoupper($record['address_line'].' '.($record['zip'] ?? $record['city'] ?? '')));
        $id = app(PropertyStore::class)->upsert('scout', $record);

        $list = DB::table('re_lists')->where('name', 'Field Scout')->value('id')
            ?? DB::table('re_lists')->insertGetId(['name' => 'Field Scout', 'user_id' => $this->currentUser()->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('re_list_members')->insertOrIgnore(['list_id' => $list, 'property_id' => $id, 'added_by' => $this->currentUser()->id, 'created_at' => now()]);
        foreach ($data['markers'] ?? [] as $marker) {
            Wholesaling::mark([$id], $marker, true);
        }
        Wholesaling::recompute([$id]);
        $owner = DB::table('re_properties')->where('id', $id)->value('saved_at') ? null : Wholesaling::nextOwner();
        $owner && DB::table('re_properties')->where('id', $id)->update(['user_id' => $owner]);
        DB::table('workspace_records')->insert(['kind' => 're_scout', 'user_id' => $this->currentUser()->id, 'title' => Str::limit($address, 250, ''), 'status' => 'new',
            'data' => json_encode(['property_id' => $id, 'notes' => $data['notes'] ?? null, 'markers' => array_values($data['markers'] ?? []), 'located' => (bool) $match]), 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', ($match ? 'Saved and found on the map: ' : 'Saved (address not found on the map, check it later): ').$address);
    }

    protected function parseAddress(string $address): array
    {
        $parts = array_map('trim', explode(',', $address));
        preg_match('/\b([A-Z]{2})\s*(\d{5})?\s*$/i', $address, $m);

        return ['address_line' => $parts[0], 'city' => count($parts) > 2 ? $parts[1] : null, 'state' => isset($m[1]) ? strtoupper($m[1]) : null, 'zip' => $m[2] ?? null];
    }

    // ── Settings ─────────────────────────────────────────────────────────

    public function toggle()
    {
        $data = request()->validate(['on' => 'required|boolean']);
        Wholesaling::setEnabled((bool) $data['on'], $this->currentUser()->id);

        if ($data['on'] && str_contains((string) url()->previous(), '/real-estate/wholesale')) {
            return redirect()->route('admin.workspace.real_estate.wholesale')->with('success', 'Wholesaling tools are on.');
        }

        return back()->with('success', $data['on'] ? 'Wholesaling tools are on.' : 'Wholesaling tools are off.');
    }

    public function rotation()
    {
        $data = request()->validate(['user_ids' => 'nullable|array', 'user_ids.*' => 'integer']);
        $ids = DB::table('users')->whereIn('id', $data['user_ids'] ?? [])->where('status', 1)->pluck('id')->all();
        Wholesaling::setRotation($ids, $this->currentUser()->id);

        return back()->with('success', $ids ? 'New seller leads now rotate between '.count($ids).' teammate'.(count($ids) === 1 ? '' : 's').'.' : 'Rotation is off: whoever adds a seller lead owns it.');
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    protected function deal(int $id): object
    {
        $pipeline = Wholesaling::pipeline() ?? abort(404);
        $deal = DB::table('leads')->where('id', $id)->where('lead_pipeline_id', $pipeline->id)->first() ?? abort(404);
        $this->ensureOwnerVisible($deal->user_id);

        return $deal;
    }

    protected function buyerData(bool $update = false): array
    {
        $data = request()->validate([
            'name' => 'required|string|max:150',
            'company' => 'nullable|string|max:150',
            'email' => 'nullable|email|max:191',
            'phone' => 'nullable|string|max:50',
            'zips' => 'nullable|string|max:2000',
            'states' => 'nullable|string|max:500',
            'property_types' => 'nullable|array',
            'property_types.*' => [Rule::in(PropertySearch::TYPES)],
            'price_min' => 'nullable|numeric|min:0|max:1000000000',
            'price_max' => 'nullable|numeric|min:0|max:1000000000|gte:price_min',
            'funding' => ['required', Rule::in(array_keys(Wholesaling::FUNDING))],
            'notes' => 'nullable|string|max:5000',
            'active' => $update ? 'nullable|boolean' : 'nullable',
        ]);
        $split = fn (?string $s, string $pattern) => array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $s)), fn ($v) => preg_match($pattern, $v))));

        return [
            'name' => trim($data['name']), 'company' => $data['company'] ?? null, 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null,
            'zips' => json_encode($split($data['zips'] ?? '', '/^\d{5}$/')),
            'states' => json_encode(array_map('strtoupper', $split($data['states'] ?? '', '/^[A-Za-z]{2}$/'))),
            'property_types' => json_encode(array_values($data['property_types'] ?? [])),
            'price_min' => isset($data['price_min']) ? (int) round($data['price_min']) : null,
            'price_max' => isset($data['price_max']) ? (int) round($data['price_max']) : null,
            'funding' => $data['funding'], 'notes' => $data['notes'] ?? null,
        ] + ($update ? ['active' => (bool) ($data['active'] ?? false)] : []);
    }
}
