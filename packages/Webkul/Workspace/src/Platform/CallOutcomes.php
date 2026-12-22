<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Models\Communication;

/**
 * What happened on a call. One fixed list used everywhere: set automatically from the phone network
 * (no answer, busy, failed), by the AI from the transcript, or picked by a person. A person's choice
 * always wins over the AI and the network.
 */
class CallOutcomes
{
    public const GROUPS = ['not_reached' => 'Not reached', 'conversation' => 'Talked', 'positive' => 'Good outcome', 'negative' => 'Not a fit', 'stop' => 'Stop calling'];

    /** code => [label, group, tone] */
    public const OUTCOMES = [
        'no_answer' => ['No answer', 'not_reached', 'muted'],
        'voicemail_left' => ['Left voicemail', 'not_reached', 'muted'],
        'voicemail_no_message' => ['Voicemail, no message', 'not_reached', 'muted'],
        'busy' => ['Busy', 'not_reached', 'muted'],
        'gatekeeper' => ['Gatekeeper / front desk', 'not_reached', 'muted'],
        'wrong_number' => ['Wrong number', 'not_reached', 'warn'],
        'disconnected' => ['Number not in service', 'not_reached', 'warn'],
        'call_failed' => ['Call failed', 'not_reached', 'warn'],
        'missed' => ['Missed inbound call', 'not_reached', 'warn'],
        'connected' => ['Connected', 'conversation', 'info'],
        'callback_requested' => ['Call back later', 'conversation', 'info'],
        'follow_up' => ['Follow-up needed', 'conversation', 'info'],
        'sent_info' => ['Asked for info / sent info', 'conversation', 'info'],
        'not_decision_maker' => ['Not the decision maker', 'conversation', 'info'],
        'interested' => ['Interested', 'positive', 'good'],
        'meeting_booked' => ['Meeting booked', 'positive', 'good'],
        'qualified' => ['Qualified', 'positive', 'good'],
        'closed_won' => ['Closed / agreed to buy', 'positive', 'good'],
        'too_busy' => ['Too busy right now', 'negative', 'muted'],
        'not_interested' => ['Not interested', 'negative', 'bad'],
        'already_has_solution' => ['Already has a provider', 'negative', 'bad'],
        'price_objection' => ['Price objection', 'negative', 'bad'],
        'not_a_fit' => ['Not a fit', 'negative', 'bad'],
        'hung_up' => ['Hung up', 'negative', 'bad'],
        'do_not_call' => ['Do not call', 'stop', 'bad'],
    ];

    /** Outcomes the phone network can tell us without a transcript. */
    public const FROM_STATUS = ['no-answer' => 'no_answer', 'busy' => 'busy', 'failed' => 'call_failed', 'missed' => 'missed', 'canceled' => 'no_answer'];

    /** Outcomes that mean a real conversation happened. */
    public const CONTACTED = ['connected', 'callback_requested', 'follow_up', 'sent_info', 'not_decision_maker', 'interested', 'meeting_booked', 'qualified', 'closed_won', 'too_busy', 'not_interested', 'already_has_solution', 'price_objection', 'not_a_fit', 'hung_up', 'do_not_call'];

    public static function valid(?string $code): bool
    {
        return $code !== null && isset(self::OUTCOMES[$code]);
    }

    public static function label(?string $code): ?string
    {
        return self::valid($code) ? self::OUTCOMES[$code][0] : null;
    }

    public static function tone(?string $code): string
    {
        return self::valid($code) ? self::OUTCOMES[$code][2] : 'muted';
    }

    /** For menus: [group label => [code => label]]. */
    public static function grouped(): array
    {
        $out = [];
        foreach (self::OUTCOMES as $code => [$label, $group]) {
            $out[self::GROUPS[$group]][$code] = $label;
        }

        return $out;
    }

    /** The list as the AI sees it: "code: label" lines. */
    public static function promptList(): string
    {
        return collect(self::OUTCOMES)->map(fn ($o, $code) => $code.': '.$o[0])->implode("\n");
    }

    /** Free text from older records or other apps ("Not Interested", "booked", "DNC") to a code, or null. */
    public static function fromText(?string $text): ?string
    {
        if (! is_string($text) || trim($text) === '') {
            return null;
        }
        $t = strtolower(trim($text));
        $slug = preg_replace('/[^a-z]+/', '_', $t);
        if (self::valid(trim($slug, '_'))) {
            return trim($slug, '_');
        }
        foreach (self::OUTCOMES as $code => [$label]) {
            if ($t === strtolower($label)) {
                return $code;
            }
        }
        $rules = [
            '/\b(do not call|dnc|stop calling|remove me)\b/' => 'do_not_call',
            '/wrong (number|person)/' => 'wrong_number',
            '/not in service|disconnected/' => 'disconnected',
            '/voicemail|left (a )?message/' => 'voicemail_left',
            '/no answer|unanswered|no-answer/' => 'no_answer',
            '/\bbusy\b/' => 'busy',
            '/(meeting|appointment|demo).*(booked|scheduled|set)|booked/' => 'meeting_booked',
            '/not interested/' => 'not_interested',
            '/call ?back|callback/' => 'callback_requested',
            '/follow.?up/' => 'follow_up',
            '/qualified/' => 'qualified',
            '/interested/' => 'interested',
            '/hung up/' => 'hung_up',
            '/gatekeeper|receptionist/' => 'gatekeeper',
            '/price|too expensive/' => 'price_objection',
        ];
        foreach ($rules as $pattern => $code) {
            if (preg_match($pattern, $t)) {
                return $code;
            }
        }

        return null;
    }

    /** The outcome stored on a call, as ['code','label','tone','source','reason','confidence','set_at','set_by'] or null. */
    public static function of(object $call): ?array
    {
        $data = $call instanceof Communication ? ($call->data ?? []) : (json_decode($call->data ?? '[]', true) ?: []);
        $o = $data['outcome'] ?? null;
        if (is_array($o) && self::valid($o['code'] ?? null)) {
            return $o + ['label' => self::label($o['code']), 'tone' => self::tone($o['code'])];
        }
        // Older calls: the AI's free-text outcome, or the call status.
        $code = self::fromText($data['analysis']['outcome'] ?? null) ?? (self::FROM_STATUS[$call->status ?? ''] ?? null);

        return $code ? ['code' => $code, 'label' => self::label($code), 'tone' => self::tone($code), 'source' => isset($data['analysis']) ? 'ai' : 'network', 'legacy' => true] : null;
    }

    /**
     * Records an outcome. A person's choice is never replaced by the AI or the network; the AI may replace
     * the network's guess (a "completed" call that was really a voicemail).
     */
    public static function set(Communication $call, string $code, string $source, array $extra = []): bool
    {
        if (! self::valid($code)) {
            return false;
        }
        $data = $call->data ?? [];
        $current = $data['outcome']['source'] ?? null;
        if ($current === 'user' && $source !== 'user') {
            return false;
        }
        if ($current === 'ai' && $source === 'network') {
            return false;
        }
        $data['outcome'] = array_filter(['code' => $code, 'source' => $source, 'set_at' => now()->toIso8601String()] + array_intersect_key($extra, array_flip(['reason', 'confidence', 'set_by', 'note', 'follow_up_at'])), fn ($v) => $v !== null && $v !== '');
        $call->update(['data' => $data]);
        if ($code === 'do_not_call') {
            self::suppress($call, $source);
        }

        return true;
    }

    /** Sets the network outcome for a finished call that was not answered. */
    public static function fromStatus(Communication $call): void
    {
        if ($call->kind === 'call' && ($code = self::FROM_STATUS[$call->status] ?? null)) {
            self::set($call, $code, 'network');
        }
    }

    protected static function suppress(Communication $call, string $source): void
    {
        $phone = ContactIdentity::phone($call->direction === 'incoming' ? $call->from_number : $call->to_number);
        if (! $phone) {
            return;
        }
        DB::table('workspace_suppressions')->updateOrInsert(['account_key' => 'crm', 'kind' => 'phone', 'value' => $phone],
            ['reason' => $source === 'user' ? 'Do not call (marked after a call)' : 'Do not call (asked on a call, found by AI)', 'recorded_by' => $source === 'user' ? auth()->guard('user')->id() : null, 'created_at' => now()]);
    }
}
