<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Repositories\ConnectionRepository;

class AttentionMetrics
{
    public function data($user, ?array $ownerIds): array
    {
        $tasks = DB::table('activities')->where('user_id', $user->id)->where('is_done', 0)->whereIn('type', ['call', 'meeting', 'lunch']);
        $today = (clone $tasks)->whereBetween('schedule_from', [now()->startOfDay(), now()->endOfDay()]);
        $overdue = (clone $tasks)->whereNotNull('schedule_from')->where('schedule_from', '<', now()->startOfDay())->count();
        $orgs = DB::table('organizations')->when($ownerIds !== null, fn ($q) => $q->whereIn('user_id', $ownerIds))->select('id');
        $since = now()->subDays(7)->startOfDay();
        $website = DB::table('workspace_acquisition_sources')->where('code', 'website')->value('id');
        $newWebsite = DB::table('workspace_lead_profiles')->whereIn('organization_id', $orgs)->where('original_source_id', $website)->whereBetween('acquired_at', [$since, now()])->count();
        $errors = app(ConnectionRepository::class)->getModel()->newQuery()->where('user_id', $user->id)->whereIn('kind', ['mailbox', 'calendar', 'native', 'billing', 'ingestion'])->whereIn('status', ['error', 'auth_expired', 'degraded'])->count();
        $items = [
            ['label' => 'Overdue follow-ups', 'count' => $overdue, 'detail' => 'Your unfinished calls, meetings and tasks before today', 'url' => route('admin.workspace.inbox.index', ['tab' => 'primary', 'due' => 'overdue'])],
            ['label' => 'Due today', 'count' => (clone $today)->count(), 'detail' => 'Your scheduled calls, meetings and tasks today', 'url' => route('admin.workspace.inbox.index', ['tab' => 'primary', 'due' => 'today'])],
            ['label' => 'New website prospects', 'count' => $newWebsite, 'detail' => 'Verified original website source · last 7 days', 'url' => route('admin.workspace.leads.index', ['source' => [$website], 'acquired_from' => $since->toDateString(), 'acquired_to' => now()->toDateString()])],
            ['label' => 'Connections need review', 'count' => $errors, 'detail' => 'Your failed, expired or degraded connections', 'url' => route('admin.workspace.mailboxes.index')],
        ];

        return ['timezone' => config('app.timezone'), 'date' => now()->toDateString(), 'label' => now()->format('l, M j'), 'items' => $items, 'agenda' => (clone $today)->orderBy('schedule_from')->limit(6)->get(['id', 'title', 'type', 'schedule_from'])->map(fn ($task) => ['id' => $task->id, 'title' => $task->title, 'type' => $task->type, 'time' => Carbon::parse($task->schedule_from)->format('g:i A'), 'url' => route('admin.workspace.inbox.index', ['tab' => $task->type === 'meeting' ? 'meetings' : ($task->type === 'call' ? 'calls' : 'tasks'), 'due' => 'today'])])->all()];
    }
}
