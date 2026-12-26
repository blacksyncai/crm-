<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\Workspace\RealEstate\BuyerFinder;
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
