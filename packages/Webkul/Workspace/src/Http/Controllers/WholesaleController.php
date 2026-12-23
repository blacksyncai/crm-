<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Webkul\Workspace\RealEstate\PropertySearch;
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
        abort_unless(config('workspace.real_estate.enabled') && ($method === 'toggle' || Wholesaling::enabled()), 404);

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

    // ── Settings ─────────────────────────────────────────────────────────

    public function toggle()
    {
        $data = request()->validate(['on' => 'required|boolean']);
        Wholesaling::setEnabled((bool) $data['on'], $this->currentUser()->id);

        return back()->with('success', $data['on'] ? 'Wholesaling tools are on.' : 'Wholesaling tools are off.');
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
