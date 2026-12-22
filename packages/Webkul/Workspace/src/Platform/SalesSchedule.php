<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Models\Communication;

/**
 * Dashboard panels about the selling week: upcoming meetings and sales calls (from the CRM,
 * Google Calendar and Cal.com, all stored as activities), how calls went, and new leads nobody
 * has touched yet. Everything stays inside the viewer's data scope ($ownerIds null = everyone).
 */
class SalesSchedule
{
    public function data(?array $ownerIds): array
    {
        return ['upcoming' => $this->upcoming($ownerIds), 'calls' => $this->calls($ownerIds), 'untouched' => $this->untouched($ownerIds)];
    }

    protected function upcoming(?array $ownerIds): array
    {
        $rows = DB::table('activities as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->leftJoin('workspace_organization_activities as l', 'l.activity_id', '=', 'a.id')
            ->leftJoin('organizations as o', 'o.id', '=', 'l.organization_id')
            ->whereIn('a.type', ['meeting', 'call'])->where('a.is_done', 0)
            ->whereBetween('a.schedule_from', [now(), now()->addDays(14)->endOfDay()])
            ->when($ownerIds !== null, fn ($q) => $q->whereIn('a.user_id', $ownerIds))
            ->orderBy('a.schedule_from')->limit(12)
            ->get(['a.id', 'a.title', 'a.type', 'a.schedule_from', 'a.schedule_to', 'a.location', 'a.comment', 'u.name as owner', 'o.id as org_id', 'o.name as org']);

        return $rows->unique('id')->values()->map(function ($r) {
            $start = Carbon::parse($r->schedule_from);
            preg_match('~https://[^\s"\'<>]+~', (string) ($r->location ?: $r->comment), $link);

            return [
                'at' => $start->toIso8601String(),
                'id' => $r->id, 'title' => $r->title ?: ($r->type === 'call' ? 'Sales call' : 'Meeting'), 'type' => $r->type,
                'day' => $start->isToday() ? 'Today' : ($start->isTomorrow() ? 'Tomorrow' : $start->format('D, M j')),
                'time' => $start->format('g:i A'), 'starts_in' => $start->diffForHumans(['parts' => 1]),
                'minutes' => $r->schedule_to ? max(0, (int) $start->diffInMinutes(Carbon::parse($r->schedule_to))) : null,
                'owner' => $r->owner, 'lead' => $r->org, 'lead_url' => $r->org_id ? route('admin.workspace.leads.view', $r->org_id) : null,
                'join_url' => $link[0] ?? null,
            ];
        })->all();
    }

    protected function calls(?array $ownerIds): array
    {
        $calls = Communication::query()->where('kind', 'call')->where('created_at', '>=', now()->subDays(7)->startOfDay())
            ->when($ownerIds !== null, fn ($q) => $q->whereIn('user_id', $ownerIds))->get(['id', 'status', 'direction', 'data', 'organization_id', 'from_number', 'created_at']);
        $codes = $calls->map(fn ($c) => CallOutcomes::of($c)['code'] ?? null);
        $missed = $calls->filter(fn ($c) => $c->direction === 'incoming' && in_array($c->status, ['missed', 'no-answer'], true))
            ->sortByDesc('id')->take(5)->map(fn ($c) => ['number' => $c->from_number, 'when' => $c->created_at?->diffForHumans(), 'lead_url' => $c->organization_id ? route('admin.workspace.leads.view', $c->organization_id) : null])->values();

        return [
            'total' => $calls->count(),
            'inbound' => $calls->where('direction', 'incoming')->count(),
            'conversations' => $codes->filter(fn ($c) => in_array($c, CallOutcomes::CONTACTED, true))->count(),
            'booked' => $codes->filter(fn ($c) => $c === 'meeting_booked')->count(),
            'top' => $codes->filter()->countBy()->sortDesc()->take(4)->map(fn ($n, $code) => ['label' => CallOutcomes::label($code), 'tone' => CallOutcomes::tone($code), 'count' => $n])->values()->all(),
            'missed' => $missed->all(),
            'url' => route('admin.workspace.reports.index', ['days' => 7]),
        ];
    }

    protected function untouched(?array $ownerIds): array
    {
        $since = now()->subDays(14)->startOfDay();
        $touched = fn ($q) => $q->select(DB::raw(1))->from('workspace_organization_activities as l')->whereColumn('l.organization_id', 'o.id');
        $called = fn ($q) => $q->select(DB::raw(1))->from('workspace_communications as c')->whereColumn('c.organization_id', 'o.id');
        $query = DB::table('organizations as o')->where('o.created_at', '>=', $since)
            ->when($ownerIds !== null, fn ($q) => $q->whereIn('o.user_id', $ownerIds))
            ->where('o.name', 'not like', 'Inbound %')->whereNotExists($touched)->whereNotExists($called);

        return [
            'count' => (clone $query)->count(),
            'items' => $query->leftJoin('users as u', 'u.id', '=', 'o.user_id')->orderByDesc('o.created_at')->limit(5)->get(['o.id', 'o.name', 'o.created_at', 'u.name as owner'])
                ->map(fn ($o) => ['name' => $o->name, 'owner' => $o->owner, 'age' => Carbon::parse($o->created_at)->diffForHumans(), 'url' => route('admin.workspace.leads.view', $o->id)])->all(),
        ];
    }
}
