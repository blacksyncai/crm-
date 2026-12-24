<?php

namespace Webkul\Workspace\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Small formatting helpers shared by the workspace views.
 */
class Presenter
{
    /**
     * Initials for an avatar bubble.
     */
    public static function initials(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];

        $initials = collect($parts)
            ->filter()
            ->take(2)
            ->map(fn ($part) => Str::upper(Str::substr($part, 0, 1)))
            ->implode('');

        return $initials ?: '?';
    }

    /**
     * Compact money, e.g. $3.6K or $1.2M.
     */
    public static function money($value, bool $compact = false): string
    {
        $value = (float) $value;

        $symbol = core()->currencySymbol(config('app.currency'));

        if ($compact && abs($value) >= 1000) {
            foreach ([1_000_000_000 => 'B', 1_000_000 => 'M', 1_000 => 'K'] as $size => $suffix) {
                if (abs($value) >= $size) {
                    return $symbol.rtrim(rtrim(number_format($value / $size, 1), '0'), '.').$suffix;
                }
            }
        }

        return $symbol.number_format($value, $value == floor($value) ? 0 : 2);
    }

    /**
     * Short due date label: "Today", "Tomorrow", "Sep 5" or "Sep 5, 2025".
     */
    public static function due($date): string
    {
        if (! $date) {
            return '';
        }

        $date = Carbon::parse($date);

        if ($date->isToday()) {
            return trans('workspace::app.common.today').' '.$date->format('g:ia');
        }

        if ($date->isTomorrow()) {
            return trans('workspace::app.common.tomorrow');
        }

        if ($date->isYesterday()) {
            return trans('workspace::app.common.yesterday');
        }

        return $date->year === now()->year ? $date->format('M j') : $date->format('M j, Y');
    }

    /**
     * Plain text excerpt from stored HTML.
     */
    /**
     * A phone number as people read it: +1 512-555-0142 for North American numbers, else as stored.
     */
    public static function phone(?string $number): string
    {
        $digits = preg_replace('/\D/', '', (string) $number);

        if (strlen($digits) === 11 && $digits[0] === '1') {
            return '+1 '.substr($digits, 1, 3).'-'.substr($digits, 4, 3).'-'.substr($digits, 7);
        }

        return strlen($digits) === 10 ? substr($digits, 0, 3).'-'.substr($digits, 3, 3).'-'.substr($digits, 6) : (string) ($number ?: 'Unknown number');
    }

    public static function excerpt(?string $html, int $limit = 140): string
    {
        $text = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5);

        return Str::limit(trim(preg_replace('/\s+/', ' ', $text)), $limit);
    }

    /**
     * An activity's text as a person would write it: machine headers ("Agent: … · Zone V2 · Duration 0:08"),
     * "Agreed next step: none agreed" and raw links are taken out; the call link is returned separately.
     *
     * @return array{text: string, link: ?string, next: ?string}
     */
    public static function activityBody($activity, int $limit = 320): array
    {
        $extra = is_array($activity->additional ?? null) ? $activity->additional : (json_decode((string) ($activity->additional ?? ''), true) ?: []);
        $raw = str_replace("\r", '', html_entity_decode(strip_tags((string) $activity->comment), ENT_QUOTES | ENT_HTML5));
        $link = null;
        $next = null;
        $kept = [];
        foreach (preg_split('/\n+/', $raw) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('~^call details and recording:\s*(https://\S+)~i', $line, $m)) {
                $link = $m[1];

                continue;
            }
            if (preg_match('/^agreed next step:\s*(.+)$/i', $line, $m)) {
                $next = strtolower(trim($m[1])) === 'none agreed' ? null : ucfirst(trim($m[1]));

                continue;
            }
            if (preg_match('/^(blacksync ai call|agent|contact evidence|next-step evidence)\s*:/i', $line)) {
                continue;
            }
            $kept[] = $line;
        }
        $text = implode(' ', $kept);
        if (is_string($extra['summary'] ?? null) && trim($extra['summary']) !== '') {
            $text = CallRecords::readableSummary($extra['summary']);
        }
        $text = preg_replace("/,?\s*(and\s+)?the agent's action was recorded as '[a-z_]+'/i", '', (string) $text);
        $text = preg_replace('~https?://\S+~', '', (string) $text);
        $link ??= is_string($extra['call_url'] ?? null) && str_starts_with($extra['call_url'], 'https://') ? $extra['call_url'] : null;

        return ['text' => Str::limit(trim(preg_replace('/\s+/', ' ', $text)), $limit), 'link' => $link, 'next' => $next];
    }

    /**
     * The first value of a Krayin multi-value field (emails, contact_numbers).
     */
    public static function first($values): ?string
    {
        if (! is_array($values)) {
            return null;
        }

        foreach ($values as $value) {
            if (is_array($value) && ! empty($value['value'])) {
                return $value['value'];
            }
        }

        return null;
    }

    /**
     * A stable background color for an avatar.
     */
    public static function avatarColor(?string $seed): string
    {
        $palette = ['#e11d48', '#7c3aed', '#2563eb', '#0891b2', '#059669', '#ca8a04', '#ea580c', '#db2777'];

        return $palette[abs(crc32((string) $seed)) % count($palette)];
    }

    /**
     * A readable sender for a stored email, whatever shape its `from` was saved in.
     */
    public static function sender($email): string
    {
        if (! empty($email->name)) {
            return $email->name;
        }

        $from = $email->from;

        if (is_string($from)) {
            return $from;
        }

        if (is_array($from)) {
            $first = $from['name'] ?? $from['address'] ?? reset($from);

            if (is_array($first)) {
                $first = $first['name'] ?? $first['address'] ?? '';
            }

            return (string) $first;
        }

        return '';
    }

    /**
     * A short relative time: "just now", "5m", "3h", "2d", or a date.
     */
    public static function ago($date): string
    {
        if (! $date) {
            return '';
        }

        $date = $date instanceof CarbonInterface ? $date : \Illuminate\Support\Carbon::parse($date);

        $seconds = max(0, now()->getTimestamp() - $date->getTimestamp());

        return match (true) {
            $seconds < 60 => trans('workspace::app.common.just-now'),
            $seconds < 3600 => intdiv($seconds, 60).'m',
            $seconds < 86400 => intdiv($seconds, 3600).'h',
            $seconds < 604800 => intdiv($seconds, 86400).'d',
            default => $date->format('M j'),
        };
    }
}
