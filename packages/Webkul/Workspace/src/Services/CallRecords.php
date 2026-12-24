<?php

namespace Webkul\Workspace\Services;

use Illuminate\Support\Collection;
use Webkul\Workspace\Models\Communication;
use Webkul\Workspace\Platform\CallOutcomes;
use Webkul\Workspace\Platform\CallRecordings;
use Webkul\Workspace\Platform\SalesCalls;

/**
 * One shape for every call on a lead file, wherever it came from: BlackSync AI
 * calls (logged through /api/blacksync/v1/activities as "call" activities),
 * calls placed or received through the CRM's phone, and calls a person logged
 * by hand. The lead file's call card reads only this shape.
 */
class CallRecords
{
    /** BlackSync outcome codes → [label, tone]. Tones match CallOutcomes. */
    public const BLACKSYNC = [
        'meeting_booked' => ['Meeting booked', 'good'], 'interested' => ['Interested', 'good'], 'qualified' => ['Qualified', 'good'],
        'callback' => ['Callback requested', 'info'], 'information_requested' => ['Information requested', 'info'],
        'potential_follow_up' => ['Potential follow-up', 'info'], 'transferred' => ['Transferred', 'info'],
        'no_decision' => ['Spoke, no decision', 'info'], 'completed' => ['Completed', 'info'],
        'insufficient_conversation' => ['Insufficient conversation', 'muted'], 'busy' => ['Busy / bad timing', 'muted'],
        'voicemail' => ['Left voicemail', 'muted'], 'no_answer' => ['No answer', 'muted'], 'screened' => ['Call screener, no answer', 'muted'],
        'language_barrier' => ['Language barrier', 'muted'], 'not_qualified' => ['Not qualified', 'bad'],
        'not_interested' => ['Not interested', 'bad'], 'declined_conversation' => ['Declined conversation', 'bad'],
        'hung_up' => ['Hung up', 'bad'], 'wrong_number' => ['Wrong number', 'warn'], 'failed' => ['Call failed', 'warn'],
        'do_not_call' => ['Asked not to be called', 'bad'],
    ];

    /** Lines of a BlackSync note that are shown elsewhere on the card, not as details. */
    protected const NOTE_SKIP = ['blacksync ai call', 'agent', 'meeting', 'call details and recording', 'agreed next step', 'contact evidence', 'next-step evidence'];

    /**
     * Every call for a lead file, newest first.
     *
     * @param  array<string, string>  $phoneNames  last 10 digits → contact name
     */
    public static function forLead(Collection $activities, Collection $communications, array $phoneNames = []): Collection
    {
        return $activities->filter(fn ($a) => $a->type === 'call' && $a->is_done)->map(fn ($a) => self::fromActivity($a))
            ->concat($communications->where('kind', 'call')->map(fn ($m) => self::fromCommunication($m, $phoneNames)))
            ->sortByDesc(fn ($c) => $c['at']?->getTimestamp() ?? 0)->values();
    }

    public static function isBlacksync($activity): bool
    {
        $extra = self::extra($activity);

        return str_starts_with((string) ($extra['external_id'] ?? ''), 'blacksync-call-') || isset($extra['outcome_label']) || str_starts_with((string) $activity->comment, 'BlackSync AI call:');
    }

    public static function fromActivity($activity): array
    {
        $extra = self::extra($activity);
        $blacksync = self::isBlacksync($activity);
        $outcome = is_string($extra['outcome'] ?? null) ? $extra['outcome'] : null;
        [$label, $tone] = self::BLACKSYNC[$outcome] ?? [is_string($extra['outcome_label'] ?? null) ? $extra['outcome_label'] : null, 'info'];
        $from = $activity->schedule_from ?? $activity->created_at;
        $seconds = (int) ($extra['duration_seconds'] ?? 0);
        if (! $seconds && $activity->schedule_from && $activity->schedule_to) {
            $seconds = max(0, $activity->schedule_to->getTimestamp() - $activity->schedule_from->getTimestamp());
        }
        [$details, $nextStep, $evidence] = $blacksync ? self::parseNote((string) $activity->comment) : [[], null, null];
        $transcript = is_string($extra['transcript'] ?? null) ? $extra['transcript'] : '';
        $sales = ! empty($extra['sales_call']);
        if ($sales) {
            [$label, $tone] = SalesCalls::RESULTS[$extra['result'] ?? ''] ?? ['No result yet', 'muted'];
            $outcome = $extra['result'] ?? null;
        }

        return [
            'key' => 'a'.$activity->id, 'type' => 'activity', 'id' => $activity->id,
            'source' => $blacksync ? 'blacksync' : ($sales ? 'sales' : 'logged'),
            'source_label' => $blacksync ? 'BlackSync AI' : ($sales ? 'Sales call' : 'Logged call'),
            'sales' => $sales, 'follow_up' => $sales && is_string($extra['follow_up'] ?? null) ? $extra['follow_up'] : '',
            'sales_url' => $sales ? route('admin.workspace.conversations.index', ['channel' => 'sales', 'call' => $activity->id]).'#call-'.$activity->id : null,
            'direction' => in_array($extra['direction'] ?? null, ['inbound', 'outbound'], true) ? $extra['direction'] : 'outbound',
            'title' => $blacksync ? 'AI call' : ($activity->title ?: 'Call'),
            'who' => $activity->relationLoaded('persons') ? $activity->persons->pluck('name')->implode(', ') : null,
            'number' => null,
            'agent' => $blacksync ? (is_string($extra['agent'] ?? null) ? $extra['agent'] : 'AI agent') : $activity->user?->name,
            'outcome' => $label ? ['code' => $outcome, 'label' => $label, 'tone' => $tone] : null,
            'seconds' => $seconds, 'at' => $from,
            // BlackSync's signed links expire, so they play through the CRM, which renews them when needed.
            'recording' => CallRecordings::isBlacksync($extra['recording_url'] ?? null)
                ? route('admin.workspace.calls.recording', ['id' => $activity->id]) : self::audio($extra['recording_url'] ?? null),
            'recording_page' => self::audio($extra['recording_url'] ?? null) ? null : self::https($extra['recording_url'] ?? null),
            'call_url' => self::https($extra['call_url'] ?? null),
            'summary' => $blacksync ? self::readableSummary($extra['summary'] ?? null) : null,
            'meeting' => is_string($extra['meeting_time'] ?? null) && $extra['meeting_time'] !== '' ? $extra['meeting_time'] : null,
            'meeting_link' => self::https($extra['meeting_link'] ?? null),
            'next_step' => $nextStep, 'evidence' => $evidence, 'details' => self::meaningful($details),
            // A logged call's comment is what the person wrote about it.
            'notes' => $blacksync ? (is_string($extra['notes'] ?? null) ? $extra['notes'] : '') : strip_tags((string) $activity->comment),
            'notes_url' => route('admin.workspace.calls.notes', ['kind' => 'activity', 'id' => $activity->id]),
            'transcript' => self::transcript($transcript),
            'transcript_text' => $transcript,
            'missed' => in_array($outcome, ['no_answer', 'voicemail', 'screened', 'failed'], true),
            'connected' => (bool) ($extra['connected'] ?? ! in_array($outcome, ['no_answer', 'voicemail', 'screened', 'failed', 'busy'], true)),
            'record' => $activity,
        ];
    }

    /** An https link the browser can play as audio (a file or a known recording host), not a web page about the call. */
    public static function audio(?string $url): ?string
    {
        $url = self::https($url);
        if (! $url) {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = strtolower((string) parse_url($url, PHP_URL_PATH));

        return preg_match('/\.(mp3|wav|m4a|ogg|oga|opus|webm|aac|flac|mp4)$/', $path)
            || preg_match('/(plivo\.com|twilio\.com|amazonaws\.com|supabase\.co|storage\.googleapis\.com|cloudfront\.net|r2\.dev|livekit)/', $host)
            || str_contains($path, '/recording') ? $url : null;
    }

    public static function fromCommunication(Communication $message, array $phoneNames = []): array
    {
        $data = $message->data ?? [];
        $inbound = in_array($message->direction, ['inbound', 'incoming'], true);
        $remote = $inbound ? $message->from_number : $message->to_number;
        $outcome = CallOutcomes::of($message);
        $analysis = is_array($data['analysis'] ?? null) ? $data['analysis'] : [];
        $steps = collect(is_array($analysis['next_steps'] ?? null) ? $analysis['next_steps'] : [])->filter(fn ($s) => is_string($s) && $s !== '')->values();

        return [
            'key' => 'c'.$message->id, 'type' => 'communication', 'id' => $message->id,
            'source' => is_string($data['agent_name'] ?? null) ? 'blacksync' : 'dialer',
            'source_label' => is_string($data['agent_name'] ?? null) ? 'BlackSync AI' : 'CRM phone',
            'direction' => $inbound ? 'inbound' : 'outbound',
            'title' => ($inbound ? 'Inbound' : 'Outbound').' call',
            'who' => $phoneNames[substr(preg_replace('/\D/', '', (string) $remote), -10)] ?? null,
            'number' => $remote,
            'agent' => is_string($data['agent_name'] ?? null) ? $data['agent_name'] : $message->user?->name,
            'outcome' => $outcome ? ['code' => $outcome['code'], 'label' => $outcome['label'], 'tone' => $outcome['tone']] : null,
            'seconds' => (int) ($data['duration_seconds'] ?? 0), 'at' => $message->created_at,
            'recording' => self::audio($data['recording_url'] ?? null), 'recording_page' => self::audio($data['recording_url'] ?? null) ? null : self::https($data['recording_url'] ?? null),
            'call_url' => null,
            'summary' => is_string($analysis['summary'] ?? null) && $analysis['summary'] !== '' ? $analysis['summary'] : null,
            'meeting' => null, 'meeting_link' => null,
            'next_step' => $steps->first(), 'evidence' => null,
            'details' => $steps->slice(1)->map(fn ($s) => ['Next step', $s])->values()->all(),
            'notes' => is_string($data['notes'] ?? null) ? $data['notes'] : '',
            'notes_url' => route('admin.workspace.calls.notes', ['kind' => 'communication', 'id' => $message->id]),
            'transcript' => self::transcript((string) $message->body),
            'transcript_text' => (string) $message->body,
            'missed' => in_array($message->status, ['no-answer', 'missed', 'busy', 'failed', 'canceled'], true),
            'connected' => ! in_array($message->status, ['no-answer', 'missed', 'busy', 'failed', 'canceled'], true),
            'record' => $message,
        ];
    }

    /**
     * A transcript as speaker turns. Understands "Agent: …" / "Customer: …" lines
     * (BlackSync), "Speaker: …" lines in general, and falls back to one block.
     *
     * @return array<int, array{side: string, name: string, text: string}>
     */
    public static function transcript(string $text): array
    {
        $text = trim(str_replace("\r", '', $text));
        if ($text === '') {
            return [];
        }
        $turns = [];
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^([A-Za-z][\w .\'-]{0,30}):\s*(.*)$/u', $line, $m)) {
                $name = trim($m[1]);
                $lower = strtolower($name);
                $side = in_array($lower, ['agent', 'assistant', 'ai', 'bot', 'rep', 'me', 'you', 'sales rep'], true) ? 'agent'
                    : (in_array($lower, ['customer', 'user', 'caller', 'contact', 'lead', 'prospect', 'them', 'driver'], true) ? 'contact' : null);
                if ($side) {
                    $turns[] = ['side' => $side, 'name' => $side === 'agent' ? 'Agent' : 'Contact', 'text' => $m[2]];

                    continue;
                }
            }
            if ($turns) {
                $turns[count($turns) - 1]['text'] .= ' '.$line;
            } else {
                $turns[] = ['side' => 'other', 'name' => '', 'text' => $line];
            }
        }

        return collect($turns)->filter(fn ($t) => trim($t['text']) !== '')->values()->all();
    }

    /**
     * Details, the agreed next step and the contact's own words, from the note BlackSync writes.
     *
     * @return array{0: array<int, array{0: string, 1: string}>, 1: ?string, 2: ?string}
     */
    public static function parseNote(string $note): array
    {
        $details = [];
        $next = $evidence = null;
        foreach (explode("\n", str_replace("\r", '', $note)) as $line) {
            if (! preg_match('/^([A-Z][A-Za-z0-9 ()\/\'-]{1,40}):\s+(.+)$/', trim($line), $m)) {
                continue;
            }
            $label = trim($m[1]);
            $value = trim($m[2]);
            $lower = strtolower($label);
            if ($lower === 'agreed next step') {
                $next = $value === 'none agreed' ? null : ucfirst($value);
            } elseif ($lower === 'contact evidence') {
                $evidence = $value;
            } elseif (! in_array($lower, self::NOTE_SKIP, true) && ! in_array(strtolower($value), ['true', 'false', 'none', 'null'], true) && count($details) < 12) {
                $details[] = [$label, $value];
            }
        }

        return [$details, $next, $evidence];
    }

    public static function duration(int $seconds): string
    {
        return $seconds >= 3600 ? gmdate('G:i:s', $seconds) : intdiv($seconds, 60).':'.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
    }

    protected static function extra($activity): array
    {
        $extra = $activity->additional;

        return is_array($extra) ? $extra : (is_string($extra) ? (json_decode($extra, true) ?: []) : (array) $extra);
    }

    protected static function https($url): ?string
    {
        return is_string($url) && str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }

    /** Provider errors such as "Call failed (503 Service Unavailable)." read as plain words. */
    public static function readableSummary(mixed $summary): ?string
    {
        if (! is_string($summary) || trim($summary) === '') {
            return null;
        }
        if (preg_match('/^call failed\s*\((\d{3})[^)]*\)\.?$/i', trim($summary), $m)) {
            return match (true) {
                in_array($m[1], ['408', '480', '486', '487'], true) => 'The call did not connect: no answer or the line was busy.',
                $m[1] === '404' => 'The call did not connect: the number could not be reached.',
                default => 'The call did not go through: the calling service was briefly unavailable.',
            };
        }

        return $summary;
    }

    /** Leave out details the call did not actually learn ("unknown", "n/a", empty). */
    public static function meaningful(array $details): array
    {
        $kept = array_values(array_filter($details, fn ($row) => ! in_array(strtolower(trim((string) ($row[1] ?? ''))), ['', 'unknown', 'n/a', 'na', 'none', 'null', 'not specified', 'not mentioned'], true)));

        // Codes such as "do_not_call" read as "Do not call".
        return array_map(fn ($row) => [$row[0], preg_match('/^[a-z]+(?:_[a-z]+)+$/', trim((string) $row[1])) ? ucfirst(str_replace('_', ' ', trim((string) $row[1]))) : $row[1]], $kept);
    }
}
