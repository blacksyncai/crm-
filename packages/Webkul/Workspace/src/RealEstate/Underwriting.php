<?php

namespace Webkul\Workspace\RealEstate;

/**
 * Deal math from editable assumptions. Deterministic: the same inputs give the same results here and in the browser
 * (resources/js/real-estate/underwriting.ts mirrors this file). Every figure is a projection, never a fact.
 */
class Underwriting
{
    /** Inputs, in whole dollars, months or percent. Missing values stay null and are reported, never assumed. */
    public const INPUTS = [
        'purchase_price' => 'Proposed purchase price',
        'buyer_price' => 'Proposed buyer price',
        'arv' => 'After-repair value (point estimate)',
        'arv_low' => 'After-repair value, low',
        'arv_high' => 'After-repair value, high',
        'repair_cost' => 'Repair estimate',
        'repair_contingency_pct' => 'Repair contingency %',
        'holding_months' => 'Holding period (months)',
        'holding_cost_monthly' => 'Holding cost per month',
        'buy_closing_costs' => 'Buyer closing costs',
        'sell_cost_pct' => 'Resale costs % of ARV',
        'financing_costs' => 'Financing costs',
        'wholesale_costs' => 'Your costs (title, marketing, other)',
        'assignment_fee' => 'Target assignment fee',
        'target_margin_pct' => 'Buyer target margin % of ARV',
    ];

    public static function clean(array $input): array
    {
        $out = [];
        foreach (array_keys(self::INPUTS) as $key) {
            $value = $input[$key] ?? null;
            $value = is_string($value) ? str_replace([',', '$', '%', ' '], '', $value) : $value;
            $out[$key] = $value === null || $value === '' || ! is_numeric($value) ? null : round((float) $value, 2);
        }

        return $out;
    }

    public static function calculate(array $input): array
    {
        $i = self::clean($input);
        $n = fn ($key) => $i[$key] ?? 0.0;
        $missing = [];
        foreach (['purchase_price', 'buyer_price', 'arv', 'repair_cost'] as $key) {
            if ($i[$key] === null) {
                $missing[] = $key;
            }
        }

        $gross = $i['purchase_price'] !== null && $i['buyer_price'] !== null ? $i['buyer_price'] - $i['purchase_price'] : null;
        $net = $gross === null ? null : $gross - $n('wholesale_costs');

        $buyerCosts = function (?float $arv, float $repairFactor = 1.0) use ($n) {
            $repairs = $n('repair_cost') * $repairFactor * (1 + $n('repair_contingency_pct') / 100);
            $holding = $n('holding_months') * $n('holding_cost_monthly');
            $selling = $arv === null ? 0 : $arv * $n('sell_cost_pct') / 100;

            return ['repairs' => $repairs, 'holding' => $holding, 'selling' => $selling, 'closing' => $n('buy_closing_costs'), 'financing' => $n('financing_costs'),
                'total' => $repairs + $holding + $selling + $n('buy_closing_costs') + $n('financing_costs')];
        };

        $arv = $i['arv'];
        $costs = $buyerCosts($arv);
        $buyerProfit = $arv !== null && $i['buyer_price'] !== null ? $arv - $i['buyer_price'] - $costs['total'] : null;
        $breakEven = $arv !== null ? $arv - $costs['total'] : null;
        $atTarget = $arv !== null ? $arv * (1 - $n('target_margin_pct') / 100) - $costs['total'] : null;
        $maxPurchase = $atTarget !== null ? $atTarget - $n('assignment_fee') - $n('wholesale_costs') : null;

        $sensitivity = [];
        if ($arv !== null && $i['buyer_price'] !== null) {
            foreach ([-10, -5, 0, 5, 10] as $arvStep) {
                $row = ['arv_change_pct' => $arvStep, 'arv' => self::money($arv * (1 + $arvStep / 100)), 'profit' => []];
                foreach ([-20, 0, 20] as $repairStep) {
                    $a = $arv * (1 + $arvStep / 100);
                    $row['profit'][(string) $repairStep] = self::money($a - $i['buyer_price'] - $buyerCosts($a, 1 + $repairStep / 100)['total']);
                }
                $sensitivity[] = $row;
            }
        }

        $range = [];
        foreach (['arv_low', 'arv_high'] as $key) {
            if ($i[$key] !== null && $i['buyer_price'] !== null) {
                $range[$key] = self::money($i[$key] - $i['buyer_price'] - $buyerCosts($i[$key])['total']);
            }
        }

        $warnings = [];
        if ($gross !== null && $gross < 0) {
            $warnings[] = 'The buyer price is below the purchase price.';
        }
        if ($buyerProfit !== null && $buyerProfit < 0) {
            $warnings[] = 'At these assumptions the end buyer loses money.';
        }
        if ($i['arv_low'] !== null && $i['arv_high'] !== null && $i['arv_low'] > $i['arv_high']) {
            $warnings[] = 'The low ARV is above the high ARV.';
        }

        return [
            'inputs' => $i,
            'missing' => $missing,
            'gross_spread' => self::money($gross),
            'net_spread' => self::money($net),
            'buyer_costs' => array_map(fn ($v) => self::money($v), $costs),
            'buyer_profit' => self::money($buyerProfit),
            'buyer_margin_pct' => $buyerProfit !== null && $arv ? round($buyerProfit / $arv * 100, 1) : null,
            'buyer_profit_range' => $range,
            'max_buyer_price_break_even' => self::money($breakEven),
            'max_buyer_price_at_target' => self::money($atTarget),
            'max_purchase_price' => self::money($maxPurchase),
            'sensitivity' => $sensitivity,
            'warnings' => $warnings,
            'label' => 'Projection from your assumptions. Not an appraisal, offer or guarantee.',
        ];
    }

    protected static function money(?float $value): ?int
    {
        return $value === null ? null : (int) round($value);
    }
}
