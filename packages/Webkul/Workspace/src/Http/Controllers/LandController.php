<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\Workspace\RealEstate\BuyerFinder;
use Webkul\Workspace\RealEstate\Counties\CountyLand;
use Webkul\Workspace\RealEstate\Counties\ForfeitureList;
use Webkul\Workspace\RealEstate\Land;
use Webkul\Workspace\RealEstate\PropertySearch;
use Webkul\Workspace\RealEstate\Providers\ProviderException;
use Webkul\Workspace\RealEstate\Wholesaling;

/**
 * Land on the wholesaling side: bring vacant lots in from the free county roll, price them per acre from sold land,
 * put a lot on the Wholesaling pipeline, export blind-offer letters, and find land buyers and neighbors.
 * Wholesaling gates every page (see WholesaleController). Nothing here mails, texts or calls anyone, or pays for data.
 */
class LandController extends WholesaleController
{
    /** Wayne County cities and townships with an assessment file. */
    public const CITIES = ['Detroit', 'Inkster', 'Highland Park', 'Hamtramck', 'River Rouge', 'Ecorse', 'Lincoln Park', 'Taylor', 'Romulus', 'Westland', 'Wayne',
        'Garden City', 'Dearborn', 'Dearborn Heights', 'Melvindale', 'Allen Park', 'Southgate', 'Wyandotte', 'Belleville', 'Flat Rock', 'Rockwood', 'Trenton',
        'Woodhaven', 'Gibraltar', 'Livonia', 'Northville', 'Plymouth', 'Grosse Pointe Park', 'Harper Woods', 'Canton Township', 'Redford Township', 'Brownstown Township',
        'Huron Township', 'Sumpter Township', 'Van Buren Township', 'Northville Township', 'Plymouth Township', 'Grosse Ile Township'];

    public function index()
    {
        $land = DB::table('re_properties')->where('is_demo', false)->where('property_type', 'Land');
        $count = fn ($marker) => (clone $land)->whereNotNull('distress->'.$marker)->count();
        $forfeited = Land::tagForfeited(false);

        return view('workspace::real-estate.land', [
            'counts' => ['land' => (clone $land)->count(), 'out_of_state' => $count('out_of_state'), 'delinquent' => $count('tax_delinquent'),
                'inherited' => (clone $land)->where(fn ($w) => $w->whereNotNull('distress->inherited')->orWhereNotNull('distress->probate'))->count(),
                'saved' => (clone $land)->whereNotNull('saved_at')->count()],
            'forfeited' => ['vacant' => $forfeited['tagged'], 'untagged' => DB::table('re_properties')->whereIn('id', $forfeited['ids'])->where(fn ($w) => $w->where('property_type', '!=', 'Land')->orWhereNull('property_type'))->count()],
            'counties' => CountyLand::COUNTIES,
            'countyLand' => DB::table('re_properties')->where('source', CountyLand::SOURCE)->where('is_demo', false)->where('property_type', 'Land')
                ->selectRaw('county, COUNT(*) as n')->groupBy('county')->pluck('n', 'county'),
            'cities' => self::CITIES, 'uses' => PropertySearch::LAND_USES, 'quick' => array_intersect_key(PropertySearch::QUICK, array_flip(PropertySearch::LAND_QUICK)),
            'lists' => DB::table('re_lists')->orderByDesc('created_at')->limit(30)->get(['id', 'name']),
            'imports' => DB::table('workspace_records')->where('kind', 're_land_import')->latest('id')->limit(6)->get(['title', 'data', 'created_at']),
            'pipeline' => Wholesaling::pipeline(), 'pct' => Land::OFFER_PCT,
            'canEdit' => bouncer()->hasPermission('workspace.real_estate.edit'),
            'canExport' => bouncer()->hasPermission('workspace.real_estate.export') && bouncer()->hasPermission('workspace.real_estate.owners'),
        ]);
    }

    /** Bring one city's vacant parcels in from the free county roll. User-started; no paid lookups. */
    public function import()
    {
        $data = request()->validate(['city' => 'required|string|max:60', 'limit' => 'nullable|integer|min:1|max:2000', 'zips' => 'nullable|string|max:120',
            'min_acres' => 'nullable|numeric|min:0|max:10000', 'out_of_state' => 'nullable|boolean', 'company' => 'nullable|boolean']);
        @set_time_limit(900);
        try {
            $report = Land::importCity($data['city'], (int) ($data['limit'] ?? 500), true, [
                'zips' => preg_split('/[\s,]+/', (string) ($data['zips'] ?? ''), -1, PREG_SPLIT_NO_EMPTY),
                'min_acres' => $data['min_acres'] ?? null, 'out_of_state' => ! empty($data['out_of_state']), 'company' => ! empty($data['company']),
            ]);
        } catch (ProviderException $e) {
            return back()->with('error', $e->getMessage());
        }
        DB::table('workspace_records')->insert(['kind' => 're_land_import', 'title' => 'Vacant land from '.$data['city'], 'status' => 'done', 'user_id' => $this->currentUser()->id,
            'data' => json_encode($report + ['filters' => array_filter($data)]), 'created_at' => now(), 'updated_at' => now()]);

        return redirect()->route('admin.workspace.real_estate.land')->with('success', $report['found']
            ? "{$report['found']} vacant parcels from {$data['city']}: {$report['created']} new, {$report['refreshed']} refreshed, {$report['mapped']} placed on the map."
            : "No vacant parcels in {$data['city']} matched.");
    }

    /** Vacant parcels from a Michigan county's free parcel layer (Lake, Muskegon, Ottawa…). User-started; no paid lookups. */
    public function countyImport()
    {
        $data = request()->validate(['county' => 'required|string|in:'.implode(',', array_keys(CountyLand::COUNTIES)), 'limit' => 'nullable|integer|min:1|max:2000',
            'min_acres' => 'nullable|numeric|min:0|max:10000', 'out_of_state' => 'nullable|boolean', 'company' => 'nullable|boolean', 'terms_ok' => 'nullable|boolean']);
        @set_time_limit(900);
        $county = CountyLand::county($data['county']);
        try {
            $report = CountyLand::import($data['county'], ['limit' => (int) ($data['limit'] ?? 500)] + $data);
        } catch (ProviderException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $this->logImport('Vacant land from '.$county['name'].' County', $report, $data, $county);

        return redirect()->route('admin.workspace.real_estate.land')->with('success', $report['found']
            ? "{$report['found']} vacant parcels from {$county['name']} County: {$report['created']} new, {$report['refreshed']} refreshed, {$report['out_of_state']} with out-of-state owners."
            : "No vacant parcels in {$county['name']} County matched.");
    }

    /** A county's foreclosure or forfeiture list (PDF or CSV), joined to its parcel layer by parcel number. */
    public function countyList()
    {
        $data = request()->validate(['county' => 'required|string|in:'.implode(',', array_keys(CountyLand::COUNTIES)), 'file' => 'required|file|max:20480|mimes:pdf,csv,txt',
            'list_name' => 'nullable|string|max:120', 'pay_by' => 'nullable|date', 'land_only' => 'nullable|boolean', 'terms_ok' => 'nullable|boolean']);
        @set_time_limit(900);
        $county = CountyLand::county($data['county']);
        try {
            $list = ForfeitureList::fromUpload(request()->file('file'));
            throw_unless($list, ProviderException::class, 'No parcel numbers were found in that file. A scanned list needs typing up, or ask the treasurer for a CSV.', 422);
            $report = CountyLand::importList($data['county'], $list, ['list_name' => $data['list_name'] ?? null, 'pay_by' => $data['pay_by'] ?? null,
                'land_only' => ! empty($data['land_only']), 'terms_ok' => ! empty($data['terms_ok'])]);
        } catch (ProviderException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $this->logImport(($data['list_name'] ?? null) ?: $county['name'].' County foreclosure list', $report, array_diff_key($data, ['file' => 1]) + ['file' => request()->file('file')->getClientOriginalName()], $county);
        $land = $report['by_use'];
        unset($land['built']);

        return redirect()->route('admin.workspace.real_estate.land')->with('success', "{$report['listed']} parcels on the list, {$report['matched']} found on the county layer: "
            .array_sum($land).' vacant land, '.($report['by_use']['built'] ?? 0).' with buildings'.($report['skipped_built'] ? " ({$report['skipped_built']} built parcels skipped)" : '')
            .'. All marked tax delinquent.'.($report['unmatched'] ? ' '.count($report['unmatched']).' not found on the layer.' : ''));
    }

    /** Parcels from a CSV, for a county that posts no parcel layer. */
    public function upload()
    {
        $data = request()->validate(['county_name' => 'required|string|max:60', 'file' => 'required|file|max:20480|mimes:csv,txt', 'land_only' => 'nullable|boolean']);
        @set_time_limit(900);
        try {
            $report = CountyLand::importCsv($data['county_name'], (string) file_get_contents(request()->file('file')->getRealPath()), ['land_only' => ! empty($data['land_only'])]);
        } catch (ProviderException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $this->logImport('Parcels uploaded for '.$data['county_name'], $report, ['county_name' => $data['county_name'], 'file' => request()->file('file')->getClientOriginalName()]);
        $land = $report['by_use'];
        unset($land['built']);

        return redirect()->route('admin.workspace.real_estate.land')->with('success', "{$report['found']} parcels from the upload: ".array_sum($land)." vacant land, {$report['created']} new, {$report['mapped']} on the map.");
    }

    /** Keep a record of each import, with who confirmed the county's terms and when. */
    protected function logImport(string $title, array $report, array $filters, ?array $county = null): void
    {
        $terms = $county && $county['terms'] !== 'open' ? ['terms' => $county['terms'], 'terms_confirmed_by' => $this->currentUser()->id, 'terms_confirmed_at' => now()->toIso8601String()] : [];
        DB::table('workspace_records')->insert(['kind' => 're_land_import', 'title' => $title, 'status' => 'done', 'user_id' => $this->currentUser()->id,
            'data' => json_encode($report + ['filters' => array_filter($filters)] + $terms), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Label the vacant parcels on the forfeited list as land. Deals and contacts stay where they are. */
    public function tagForfeited()
    {
        $report = Land::tagForfeited(true);

        return back()->with('success', "{$report['tagged']} of {$report['checked']} forfeited-list parcels are vacant lots and are now labeled land.");
    }

    /** Sold land nearby in the same acreage band: $/acre, market value and the opening offer at the chosen percent. */
    public function price(int $id)
    {
        $data = request()->validate(['pct' => 'nullable|integer|min:1|max:100', 'radius' => 'nullable|numeric|min:0.5|max:25', 'days' => 'nullable|integer|min:90|max:1095']);
        $property = DB::table('re_properties')->find($id) ?? abort(404);
        try {
            $result = Land::comps($property, (float) ($data['radius'] ?? 5), (int) ($data['days'] ?? 730), (int) ($data['pct'] ?? Land::OFFER_PCT));
        } catch (ProviderException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getCode() ?: 503);
        }
        if (bouncer()->hasPermission('workspace.real_estate.edit')) {
            Land::remember($id, ['market_value' => $result['market_value'], 'per_acre' => $result['per_acre'], 'offer' => $result['offer'], 'offer_pct' => $result['pct'],
                'priced_on' => now()->toDateString(), 'priced_from' => $result['from']]);
        }

        return response()->json($result);
    }

    /** The lot on the Wholesaling pipeline: company, owner contact and a deal tagged land, valued at the offer. */
    public function pipeline(int $id)
    {
        abort_unless(bouncer()->hasPermission('workspace.real_estate.edit'), 403, 'You need edit access to add deals.');
        $offer = request()->validate(['offer' => 'nullable|integer|min:0|max:100000000'])['offer'] ?? null;
        DB::table('re_properties')->where('id', $id)->exists() || abort(404);
        try {
            $result = DB::transaction(fn () => Land::toPipeline($id, $offer ?? (Land::facts(DB::table('re_properties')->find($id))['offer'] ?? null), $this->currentUser()));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $lead = DB::table('leads')->find($result['deal_id']);
        Land::tagDeal($lead->id);
        $company = DB::table('persons')->where('id', $lead->person_id)->value('organization_id');

        return response()->json($result + ['deal_url' => $company ? route('admin.workspace.leads.view', [$company, 'opportunity' => $lead->id]) : route('admin.leads.view', $lead->id),
            'board_url' => route('admin.workspace.opportunities.index', ['pipeline' => $lead->lead_pipeline_id])]);
    }

    /** Owners of the lots next door on the county roll. */
    public function neighbors(int $id)
    {
        abort_unless(bouncer()->hasPermission('workspace.real_estate.owners'), 403, 'You need access to owner names.');
        $property = DB::table('re_properties')->find($id) ?? abort(404);
        try {
            return response()->json(['neighbors' => Land::adjacentOwners($property)]);
        } catch (ProviderException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }
    }

    /** Who bought vacant land in a ZIP lately, from the county roll (free). */
    public function buyers()
    {
        $data = request()->validate(['city' => 'required|string|max:60', 'zip' => 'required|digits:5', 'months' => 'nullable|integer|min:3|max:60']);
        @set_time_limit(300);
        try {
            $buyers = Land::recentBuyers($data['city'], $data['zip'], (int) ($data['months'] ?? 24));
        } catch (ProviderException $e) {
            return redirect()->route('admin.workspace.real_estate.land')->with('error', $e->getMessage());
        }

        return view('workspace::real-estate.land-buyers', $data + ['buyers' => $buyers, 'saved' => DB::table('re_buyers')->pluck('name')->flip(),
            'months' => (int) ($data['months'] ?? 24), 'canEdit' => bouncer()->hasPermission('workspace.real_estate.edit')]);
    }

    public function saveBuyers()
    {
        $data = request()->validate(['city' => 'required|string|max:60', 'zip' => 'required|digits:5', 'months' => 'nullable|integer|min:3|max:60',
            'keys' => 'required|array|min:1', 'keys.*' => 'string|size:32']);
        $chosen = collect(Land::recentBuyers($data['city'], $data['zip'], (int) ($data['months'] ?? 24)))->whereIn('key', $data['keys'])
            ->map(fn ($b) => $b + ['purchases' => array_map(fn ($p) => $p + ['price' => $p['price'] ?? 0], $b['purchases'])])->all();
        $n = app(BuyerFinder::class)->save($chosen, $this->currentUser()->id);

        return back()->with('success', $n.' land buyer'.($n === 1 ? '' : 's').' added to your cash buyer list.');
    }

    /** A blind-offer letter mail merge for a list: owner, mailing address, the lot and the offer amount. Nothing is mailed. */
    public function letters(int $list): StreamedResponse
    {
        abort_unless(bouncer()->hasPermission('workspace.real_estate.export') && bouncer()->hasPermission('workspace.real_estate.owners'), 403);
        $row = DB::table('re_lists')->find($list) ?? abort(404);
        $pct = (int) (request()->validate(['pct' => 'nullable|integer|min:1|max:100'])['pct'] ?? Land::OFFER_PCT);
        $ids = DB::table('re_list_members')->where('list_id', $list)->pluck('property_id')->all();
        $rows = Land::letterRows($ids, $pct);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $rows ? array_keys($rows[0]) : ['owner_name', 'mail_address', 'mail_city', 'mail_state', 'mail_zip', 'property_address', 'offer_amount']);
            foreach ($rows as $line) {
                // Neutralise spreadsheet formulas.
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $line));
            }
            fclose($out);
        }, 'land-offer-letters-'.preg_replace('/[^a-z0-9]+/i', '-', $row->name).'.csv', ['Content-Type' => 'text/csv']);
    }
}
