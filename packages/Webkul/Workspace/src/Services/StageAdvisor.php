<?php

namespace Webkul\Workspace\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Suggests where a deal belongs in its pipeline from the email memory of its lead.
 * Only forward moves, never into or out of won/lost/nurture-type stages, and nothing moves until a person approves.
 */
class StageAdvisor
{
    /** Milestones in order, with the stage names (lowercase) that stand for each, most specific first. */
    protected const LADDER = [
        0 => ['new prospect', 'new lead', 'new inbound lead', 'new', 'marketing material clicked'],
        1 => ['contacted via email', 'contacted', 'contact attempted', 'dialing', 'voicemail left', 'voicemail'],
        2 => ['engaged', 'conversation / follow up', 'needs follow up', 'follow-up requested', 'interested', 'semi-interested', 'qualified'],
        3 => ['discovery booked', 'appointment booked', 'demo booked', 'meeting booked'],
        4 => ['demo completed', 'meeting held', 'discovery completed'],
        5 => ['proposal sent'],
    ];

    public const LABELS = [1 => 'Contacted', 2 => 'Replied', 3 => 'Meeting booked', 4 => 'Meeting held', 5 => 'Proposal sent'];

    public function rank(?string $stageName): ?int
    {
        $name = Str::lower(trim((string) $stageName));
        foreach (self::LADDER as $rank => $names) {
            if (in_array($name, $names, true)) {
                return $rank;
            }
        }

        return null;
    }

    /** The furthest milestone the email memory shows, with the evidence for it. */
    public function milestone(array $memory): ?array
    {
        $f = $memory['facts'];
        $line = fn (?array $item, string $text) => $item ? ['at' => $item['at'], 'text' => $text, 'email_id' => $item['id'] ?? null] : null;
        $evidence = array_values(array_filter([
            $f['first'] && $f['first']['direction'] === 'out' ? $line($f['first'], 'You emailed '.$f['first']['who'].': "'.$f['first']['subject'].'"') : null,
            $f['first_reply'] ? $line($f['first_reply'], $f['first_reply']['who'].' replied: "'.$f['first_reply']['subject'].'"'.($f['first_reply']['snippet'] ? ' — '.Str::limit($f['first_reply']['snippet'], 120) : '')) : null,
            $f['accepted_invite'] ? $line($f['accepted_invite'], 'They accepted a meeting: "'.$f['accepted_invite']['subject'].'"') : null,
            ! $f['accepted_invite'] && $f['invite'] ? $line($f['invite'], 'Meeting invite: "'.$f['invite']['subject'].'"') : null,
            $f['ai_meeting_booked_at'] ? ['at' => $f['ai_meeting_booked_at'], 'text' => 'BlackSync AI call booked a meeting', 'email_id' => null] : null,
            $f['last_meeting'] ? ['at' => $f['last_meeting']['at'], 'text' => 'Meeting held: "'.$f['last_meeting']['title'].'"', 'email_id' => null] : null,
            $f['next_meeting'] ? ['at' => $f['next_meeting']['at'], 'text' => 'Meeting on the calendar: "'.$f['next_meeting']['title'].'"', 'email_id' => null] : null,
            $f['proposal'] ? $line($f['proposal'], 'You sent a proposal or pricing: "'.$f['proposal']['subject'].'"') : null,
        ]));
        $engaged = $f['from_them'] > 0 || $f['meetings_held'] || $f['next_meeting'] || $f['accepted_invite'];
        $rank = match (true) {
            $f['proposal'] && $engaged => 5,
            $f['meetings_held'] > 0 => 4,
            (bool) ($f['next_meeting'] || $f['accepted_invite'] || $f['ai_meeting_booked_at'] || ($f['invite'] && $f['from_them'] > 0)) => 3,
            $f['from_them'] > 0 => 2,
            $f['from_us'] > 0 => 1,
            default => null,
        };

        return $rank ? ['rank' => $rank, 'label' => self::LABELS[$rank], 'evidence' => collect($evidence)->sortBy('at')->values()->all()] : null;
    }

    /** A suggested move for one deal, or null when it is where it should be. */
    public function suggest($deal, array $memory): ?array
    {
        $stages = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $deal->lead_pipeline_id)->orderBy('sort_order')->get(['id', 'name', 'code']);
        $current = $stages->firstWhere('id', $deal->lead_pipeline_stage_id);
        $currentRank = $current && ! in_array($current->code, ['won', 'lost'], true) ? $this->rank($current->name) : null;
        $milestone = $this->milestone($memory);
        if ($currentRank === null || ! $milestone || $milestone['rank'] <= $currentRank) {
            return null;
        }
        // The best stage this pipeline has for that milestone; else the nearest lower one still ahead of today's.
        for ($rank = $milestone['rank']; $rank > $currentRank; $rank--) {
            foreach (self::LADDER[$rank] as $name) {
                $target = $stages->first(fn ($s) => Str::lower($s->name) === $name && ! in_array($s->code, ['won', 'lost'], true));
                if ($target) {
                    return [
                        'deal_id' => $deal->id, 'from_stage_id' => $current->id, 'from_stage' => $current->name, 'to_stage_id' => $target->id, 'to_stage' => $target->name,
                        'reason' => $milestone['label'], 'evidence' => $milestone['evidence'],
                        'quiet_days' => $memory['facts']['quiet_days'], 'waiting_on_us' => $memory['facts']['waiting_on_us'],
                    ];
                }
            }
        }

        return null;
    }

    /** "Gone quiet": we wrote last and heard nothing for three weeks. */
    public static function quiet(array $memory): ?int
    {
        $f = $memory['facts'];

        return $f['last'] && $f['last']['direction'] === 'out' && $f['quiet_days'] >= 21 ? $f['quiet_days'] : null;
    }

    public static function day(?string $at): string
    {
        return $at ? Carbon::parse($at)->format(Carbon::parse($at)->isCurrentYear() ? 'M j' : 'M j, Y') : '';
    }
}
