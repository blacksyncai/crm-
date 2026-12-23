<?php

namespace Webkul\Workspace\Platform;

/**
 * What a lead's file knows about the business, grouped the way a rep reads it before a call. Values live in the
 * lead profile's data (qualification); only filled fields show on the lead.
 */
class LeadFacts
{
    public const GROUPS = [
        'business' => ['label' => 'Business', 'fields' => [
            'brokerage' => 'Company / brokerage', 'team_name' => 'Team name', 'subindustry' => 'Subindustry', 'years_in_business' => 'Years in business',
            'lifetime_transactions' => 'Track record', 'company_size' => 'Company size', 'team_size' => 'Team size', 'markets' => 'Markets / service areas',
            'city' => 'City', 'state' => 'State', 'country' => 'Country', 'website' => 'Company website',
        ]],
        'tools' => ['label' => 'Tools & leads', 'fields' => [
            'current_crm' => 'Current CRM', 'database_size' => 'Database size', 'lead_sources' => 'Lead sources', 'lead_tools' => 'Other tools',
            'team_roles' => 'Team roles (ISAs, assistants)', 'marketing' => 'Marketing spend', 'estimated_lead_volume' => 'Estimated lead volume',
        ]],
        'deal' => ['label' => 'Their needs', 'fields' => [
            'use_case' => 'What they want', 'pain_points' => 'Pain points', 'competitors' => 'Also looking at', 'decision_timeline' => 'Decision timeline',
            'pricing_discussed' => 'Pricing discussed', 'monthly_revenue_potential' => 'Monthly revenue potential',
        ]],
        'reach' => ['label' => 'Reaching them', 'fields' => [
            'decision_maker' => 'Decision-maker', 'decision_maker_role' => 'Decision-maker role', 'availability' => 'Best times',
            'timezone' => 'Time zone', 'direct_phone' => 'Direct phone', 'office_phone' => 'Office phone',
        ]],
    ];

    /** Long-text fields get a textarea in the form. */
    public const LONG = ['markets', 'lead_sources', 'lead_tools', 'team_roles', 'marketing', 'use_case', 'pain_points', 'competitors', 'pricing_discussed', 'lifetime_transactions', 'availability'];

    public static function rules(): array
    {
        $rules = [];
        foreach (self::GROUPS as $group) {
            foreach (array_keys($group['fields']) as $field) {
                $rules[$field] = 'nullable|string|max:'.(in_array($field, self::LONG, true) ? 4000 : 255);
            }
        }

        return array_merge($rules, ['website' => 'nullable|url|max:2000', 'team_size' => 'nullable|integer|min:0|max:1000000', 'timezone' => 'nullable|timezone',
            'estimated_lead_volume' => 'nullable|integer|min:0', 'monthly_revenue_potential' => 'nullable|numeric|min:0']);
    }

    /** Filled groups only: [['label' => ..., 'items' => [label => value]]]. */
    public static function filled(?array $data): array
    {
        $out = [];
        foreach (self::GROUPS as $key => $group) {
            $items = [];
            foreach ($group['fields'] as $field => $label) {
                $value = $data[$field] ?? null;
                if ($value !== null && $value !== '') {
                    $items[$label] = $field === 'monthly_revenue_potential' ? '$'.number_format((float) $value) : (string) $value;
                }
            }
            if ($items) {
                $out[$key] = ['label' => $group['label'], 'items' => $items];
            }
        }

        return $out;
    }
}
