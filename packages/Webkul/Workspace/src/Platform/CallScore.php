<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Workspace\Ai\Mistral;

/**
 * A 0-100 score for a sales call from six buying signals (interest, need, budget, timeline, decision maker, next step),
 * each strong, some, none or not discussed, with the words from the notes that show it. The AI model reads the notes
 * and transcript when it is set up; otherwise a keyword read gives an instant, rougher score. A result of Closed or
 * No show settles the score.
 */
class CallScore
{
    public const SIGNALS = [
        'interest' => ['Interest', 25],
        'need' => ['Need', 15],
        'budget' => ['Budget', 15],
        'timeline' => ['Timeline', 15],
        'authority' => ['Decision maker', 10],
        'next_step' => ['Next step', 20],
    ];

    public const LEVELS = ['strong' => 1.0, 'some' => 0.5, 'none' => 0.0, 'unknown' => 0.0];

    protected const WORDS = [
        'interest' => ['strong' => ['very interested', 'loved', 'love it', 'excited', 'move forward', 'ready to', 'wants to start', 'sign up', 'signed', 'let\'s do it', 'on board', 'impressed', 'wants it'],
            'some' => ['interested', 'curious', 'open to', 'liked', 'makes sense', 'good fit', 'wants to see', 'intrigued'],
            'none' => ['not interested', 'no interest', 'not a fit', 'not a priority', 'pass on', 'went with', 'not for us']],
        'need' => ['strong' => ['losing leads', 'missing calls', 'no time', 'can\'t keep up', 'struggl', 'pain', 'frustrat', 'too many leads', 'falling through', 'need help'],
            'some' => ['need', 'problem', 'challenge', 'want more', 'looking for', 'trying to', 'goal', 'wants to grow', 'scale']],
        'budget' => ['strong' => ['budget is', 'budget of', 'approved budget', 'can afford', 'already paying', 'spends', 'per month', '/mo', 'a month'],
            'some' => ['budget', 'price', 'pricing', 'cost', 'afford', 'invest', '$'],
            'none' => ['no budget', 'too expensive', 'can\'t afford', 'no money']],
        'timeline' => ['strong' => ['asap', 'this week', 'right away', 'immediately', 'by monday', 'by friday', 'start next week', 'this month', 'urgent'],
            'some' => ['next week', 'next month', 'this quarter', 'q1', 'q2', 'q3', 'q4', 'january', 'february', 'march', 'april', 'may ', 'june', 'july', 'august', 'september', 'october', 'november', 'december', 'timeline', 'soon', 'weeks', 'after the holidays', 'new year'],
            'none' => ['no timeline', 'no rush', 'maybe next year', 'not now']],
        'authority' => ['strong' => ['owner', 'founder', 'ceo', 'president', 'team lead', 'broker', 'decision maker', 'makes the decision', 'runs the team', 'principal'],
            'some' => ['partner', 'manager', 'director', 'check with', 'run it by', 'talk to his', 'talk to her', 'their boss', 'wife', 'husband']],
        'next_step' => ['strong' => ['booked', 'scheduled', 'demo on', 'follow-up call', 'follow up call', 'meeting on', 'trial', 'onboarding', 'contract', 'proposal', 'kickoff', 'signed'],
            'some' => ['follow up', 'follow-up', 'next step', 'send', 'call back', 'callback', 'reach out', 'circle back', 'check in', 'think about it'],
            'none' => ['no next step', 'do not contact', 'stop calling', 'unsubscribe']],
    ];

    /** The score stored on a call, or a fresh keyword read when none is stored yet. */
    public static function of(array $extra, string $notes): array
    {
        $stored = $extra['score'] ?? null;
        if (is_array($stored) && isset($stored['value'], $stored['signals']) && ($stored['result'] ?? null) === ($extra['result'] ?? null)) {
            return $stored;
        }

        return self::settle(self::read($notes.' '.($extra['transcript'] ?? '')), $extra['result'] ?? null, 'keywords');
    }

    /** Score with the AI model when it is set up, else keywords; saved on the call. */
    public function score(int $activityId): array
    {
        $row = DB::table('activities')->where('id', $activityId)->first(['comment', 'additional', 'title']);
        $extra = json_decode((string) $row?->additional, true) ?: [];
        $text = trim(strip_tags((string) $row?->comment)."\n".(is_string($extra['transcript'] ?? null) ? $extra['transcript'] : ''));
        $signals = null;
        $summary = null;
        $ai = app(Mistral::class);
        if ($text !== '' && $ai->configured()) {
            $reply = rescue(fn () => $ai->json([
                ['role' => 'system', 'content' => 'You score a sales call from the seller\'s notes and any transcript. For each signal answer strong, some, none or unknown (unknown = not discussed) and quote the few words that show it, copied from the text (empty if unknown). Signals: interest (how keen the prospect is), need (a real problem they want solved), budget (money discussed or available), timeline (when they want to start or decide), authority (the person can decide or is the decision maker), next_step (a concrete agreed next step). Also give "summary": one short sentence on where the deal stands. Answer only JSON: {"signals":{"interest":{"level":"","quote":""},...},"summary":""}. Never invent facts.'],
                ['role' => 'user', 'content' => 'Call: '.($row?->title ?? '')."\n\n".Str::limit($text, 12000)],
            ], ['max_tokens' => 700]), null, false);
            if (is_array($reply['signals'] ?? null)) {
                $signals = [];
                foreach (array_keys(self::SIGNALS) as $key) {
                    $level = strtolower((string) ($reply['signals'][$key]['level'] ?? 'unknown'));
                    $signals[$key] = ['level' => array_key_exists($level, self::LEVELS) ? $level : 'unknown',
                        'quote' => Str::limit(trim((string) ($reply['signals'][$key]['quote'] ?? '')), 160)];
                }
                $summary = is_string($reply['summary'] ?? null) ? Str::limit(trim($reply['summary']), 240) : null;
            }
        }
        $score = self::settle($signals ?? self::read($text), $extra['result'] ?? null, $signals ? 'ai' : 'keywords');
        $score['summary'] = $summary;
        $extra['score'] = $score;
        DB::table('activities')->where('id', $activityId)->update(['additional' => json_encode($extra)]);

        return $score;
    }

    /** Keyword read of the text, signal by signal, quoting the sentence that matched. */
    public static function read(string $text): array
    {
        $sentences = preg_split('/(?<=[.!?])\s+|\n+/', strip_tags($text)) ?: [];
        $signals = [];
        foreach (self::WORDS as $key => $levels) {
            $signals[$key] = ['level' => 'unknown', 'quote' => ''];
            foreach (['none', 'strong', 'some'] as $level) {
                foreach ($sentences as $sentence) {
                    $lower = ' '.mb_strtolower($sentence).' ';
                    foreach ($levels[$level] ?? [] as $word) {
                        if (str_contains($lower, $word)) {
                            $signals[$key] = ['level' => $level, 'quote' => Str::limit(trim($sentence), 160)];
                            break 3;
                        }
                    }
                }
            }
        }

        return $signals;
    }

    /** Weighted total; the call's result can override it. */
    public static function settle(array $signals, ?string $result, string $by): array
    {
        $value = 0.0;
        foreach (self::SIGNALS as $key => [, $weight]) {
            $value += $weight * (self::LEVELS[$signals[$key]['level'] ?? 'unknown'] ?? 0);
        }
        $value = (int) round(match ($result) {
            'closed' => 100,
            'no_show' => min($value, 15),
            'not_closed' => min($value, 35),
            default => $value,
        });

        return ['value' => $value, 'band' => self::band($value), 'signals' => $signals, 'by' => $by, 'result' => $result, 'at' => now()->toIso8601String()];
    }

    public static function band(int $value): array
    {
        return match (true) {
            $value >= 70 => ['Hot', 'good'],
            $value >= 45 => ['Warm', 'warn'],
            $value >= 20 => ['Cool', 'info'],
            default => ['Cold', 'muted'],
        };
    }
}
