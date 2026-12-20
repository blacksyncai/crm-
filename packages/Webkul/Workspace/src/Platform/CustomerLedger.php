<?php

namespace Webkul\Workspace\Platform;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Per-customer revenue figures: MRR entered by the team, or else the
 * customer's linked Stripe subscriptions, and cash collected from payments
 * logged by hand plus collected Stripe charges, net of refunds.
 */
class CustomerLedger
{
    public const LIFECYCLES = ['trial', 'onboarding', 'active', 'paused', 'payment_issue', 'at_risk', 'cancellation_requested', 'churned', 'archived'];

    public const TYPES = ['self_serve', 'managed', 'enterprise', 'pilot', 'trial', 'pay_as_you_go', 'custom'];

    /** Lifecycles whose MRR no longer counts. */
    public const INACTIVE = ['churned', 'archived'];

    public const AT_RISK = ['payment_issue', 'at_risk', 'cancellation_requested'];

    public const METHODS = ['bank_transfer', 'card', 'ach', 'wire', 'check', 'cash', 'paypal', 'stripe', 'other'];

    /** Customers joined with their company and revenue columns, filtered to owners the user can see. */
    public static function query(?array $ownerIds): Builder
    {
        return DB::table('workspace_customers as c')
            ->join('organizations as o', 'o.id', '=', 'c.organization_id')
            ->leftJoin('users as u', 'u.id', '=', 'o.user_id')
            ->when($ownerIds !== null, fn ($q) => $q->whereIn('o.user_id', $ownerIds))
            ->select('c.*', 'o.name', 'o.user_id as owner_id', 'u.name as owner_name')
            ->selectSub(fn ($q) => $q->from('workspace_subscriptions as s')->whereColumn('s.customer_id', 'c.id')->whereIn('s.status', ['active', 'past_due'])->selectRaw('sum(s.mrr_minor)'), 'stripe_mrr_minor')
            ->selectSub(fn ($q) => $q->from('workspace_subscriptions as s')->whereColumn('s.customer_id', 'c.id')->whereIn('s.status', ['active', 'past_due'])->whereNull('s.mrr_minor')->selectRaw('count(*)'), 'stripe_variable')
            ->selectSub(fn ($q) => $q->from('workspace_customer_payments as p')->whereColumn('p.customer_id', 'c.id')->selectRaw('coalesce(sum(p.amount_minor),0)'), 'manual_cash_minor')
            ->selectSub(fn ($q) => $q->from('workspace_receipts as r')->whereColumn('r.customer_id', 'c.id')->where('r.status', 'collected')->selectRaw('coalesce(sum(r.amount_minor - r.refunded_minor),0)'), 'stripe_cash_minor')
            ->selectSub(fn ($q) => $q->from('workspace_customer_payments as p')->whereColumn('p.customer_id', 'c.id')->selectRaw('max(p.paid_at)'), 'manual_last_paid')
            ->selectSub(fn ($q) => $q->from('workspace_receipts as r')->whereColumn('r.customer_id', 'c.id')->where('r.status', 'collected')->selectRaw('max(r.paid_at)'), 'stripe_last_paid');
    }

    /** SQL for the MRR that counts: the team's figure, else Stripe's. */
    public static function mrrSql(): string
    {
        return 'coalesce(c.mrr_minor, (select sum(s.mrr_minor) from workspace_subscriptions s where s.customer_id = c.id and s.status in (\'active\',\'past_due\')), 0)';
    }

    public static function cashSql(): string
    {
        return '((select coalesce(sum(p.amount_minor),0) from workspace_customer_payments p where p.customer_id = c.id) + (select coalesce(sum(r.amount_minor - r.refunded_minor),0) from workspace_receipts r where r.customer_id = c.id and r.status = \'collected\'))';
    }

    /** Adds the derived figures to one row from query(). */
    public static function present(object $row): object
    {
        $row->mrr_source = $row->mrr_minor !== null ? 'manual' : ($row->stripe_mrr_minor !== null ? 'stripe' : null);
        $row->effective_mrr_minor = $row->mrr_minor ?? ($row->stripe_mrr_minor !== null ? (int) $row->stripe_mrr_minor : null);
        $row->cash_minor = (int) $row->manual_cash_minor + (int) $row->stripe_cash_minor;
        $dates = array_filter([$row->manual_last_paid, $row->stripe_last_paid]);
        $row->last_paid = $dates ? Carbon::parse(max(array_map(fn ($d) => Carbon::parse($d)->toDateString(), $dates))) : null;
        $row->started = $row->started_at ? Carbon::parse($row->started_at) : null;
        $row->renews = $row->renews_at ? Carbon::parse($row->renews_at) : null;
        $row->months = $row->started ? max(1, (int) $row->started->diffInMonths(now()) + 1) : null;

        return $row;
    }

    /** Totals across the customers the user can see, in one currency. */
    public static function summary(?array $ownerIds, string $currency): array
    {
        $rows = self::query($ownerIds)->get()->map(fn ($r) => self::present($r));
        $inCurrency = $rows->where('currency', $currency);
        $live = $inCurrency->reject(fn ($r) => in_array($r->lifecycle, self::INACTIVE));
        $paying = $live->filter(fn ($r) => ($r->effective_mrr_minor ?? 0) > 0);
        $mrr = $paying->sum('effective_mrr_minor');
        $monthStart = now()->startOfMonth()->toDateString();
        $thisMonth = DB::table('workspace_customer_payments as p')->join('workspace_customers as c', 'c.id', '=', 'p.customer_id')->join('organizations as o', 'o.id', '=', 'c.organization_id')
            ->when($ownerIds !== null, fn ($q) => $q->whereIn('o.user_id', $ownerIds))->where('p.currency', $currency)->where('p.paid_at', '>=', $monthStart)->sum('p.amount_minor')
            + DB::table('workspace_receipts as r')->join('workspace_customers as c', 'c.id', '=', 'r.customer_id')->join('organizations as o', 'o.id', '=', 'c.organization_id')
                ->when($ownerIds !== null, fn ($q) => $q->whereIn('o.user_id', $ownerIds))->where('r.currency', $currency)->where('r.status', 'collected')->where('r.paid_at', '>=', $monthStart)->sum(DB::raw('r.amount_minor - r.refunded_minor'));

        return [
            'currency' => $currency,
            'customers' => $rows->count(),
            'live' => $rows->reject(fn ($r) => in_array($r->lifecycle, self::INACTIVE))->count(),
            'paying' => $paying->count(),
            'mrr' => $mrr / 100,
            'arr' => $mrr * 12 / 100,
            'arpa' => $paying->count() ? $mrr / $paying->count() / 100 : null,
            'cash_month' => $thisMonth / 100,
            'cash_total' => $inCurrency->sum('cash_minor') / 100,
            'at_risk' => $rows->whereIn('lifecycle', self::AT_RISK)->count(),
            'at_risk_mrr' => $live->whereIn('lifecycle', self::AT_RISK)->sum('effective_mrr_minor') / 100,
            'renewing' => $live->filter(fn ($r) => $r->renews && $r->renews->between(now()->startOfDay(), now()->addDays(30)))->count(),
            'no_mrr' => $live->filter(fn ($r) => $r->effective_mrr_minor === null)->count(),
            'other_currencies' => $rows->pluck('currency')->unique()->reject(fn ($c) => $c === $currency)->values()->all(),
            'by_lifecycle' => $rows->countBy('lifecycle')->all(),
            'top' => $paying->sortByDesc('effective_mrr_minor')->take(5)->values(),
            'trend' => self::cashByMonth($ownerIds, $currency, 6),
        ];
    }

    /** Cash collected per calendar month, oldest first. */
    public static function cashByMonth(?array $ownerIds, string $currency, int $months, ?int $customerId = null): Collection
    {
        $from = now()->startOfMonth()->subMonths($months - 1);
        $manual = DB::table('workspace_customer_payments as p')->join('workspace_customers as c', 'c.id', '=', 'p.customer_id')->join('organizations as o', 'o.id', '=', 'c.organization_id')
            ->when($ownerIds !== null, fn ($q) => $q->whereIn('o.user_id', $ownerIds))->when($customerId, fn ($q) => $q->where('c.id', $customerId))
            ->where('p.currency', $currency)->where('p.paid_at', '>=', $from->toDateString())->get(['p.paid_at as at', 'p.amount_minor as amount']);
        $stripe = DB::table('workspace_receipts as r')->join('workspace_customers as c', 'c.id', '=', 'r.customer_id')->join('organizations as o', 'o.id', '=', 'c.organization_id')
            ->when($ownerIds !== null, fn ($q) => $q->whereIn('o.user_id', $ownerIds))->when($customerId, fn ($q) => $q->where('c.id', $customerId))
            ->where('r.currency', $currency)->where('r.status', 'collected')->where('r.paid_at', '>=', $from)->get(['r.paid_at as at', DB::raw('r.amount_minor - r.refunded_minor as amount')]);
        $sums = $manual->concat($stripe)->groupBy(fn ($r) => Carbon::parse($r->at)->format('Y-m'))->map(fn ($g) => $g->sum('amount') / 100);

        return collect(range(0, $months - 1))->map(function ($i) use ($from, $sums) {
            $m = $from->copy()->addMonths($i);

            return ['month' => $m->format('M'), 'key' => $m->format('Y-m'), 'amount' => (float) ($sums[$m->format('Y-m')] ?? 0)];
        });
    }

    /** "1,234.50" or "$1,234" style input to minor units; null for blank. */
    public static function toMinor($value): ?int
    {
        if ($value === null) {
            return null;
        }
        $clean = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', trim((string) $value)));
        if ($clean === '' || $clean === '-' || ! is_numeric($clean)) {
            return null;
        }

        return (int) round(((float) $clean) * 100);
    }

    public static function money(?int $minor, string $currency = 'USD', bool $cents = false): string
    {
        if ($minor === null) {
            return '—';
        }
        $symbol = ['USD' => '$', 'CAD' => 'CA$', 'AUD' => 'A$', 'EUR' => '€', 'GBP' => '£'][$currency] ?? '';
        $text = number_format($minor / 100, $cents || $minor % 100 ? 2 : 0);

        return $symbol ? $symbol.$text : $text.' '.$currency;
    }
}
