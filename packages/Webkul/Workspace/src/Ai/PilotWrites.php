<?php

namespace Webkul\Workspace\Ai;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\Server;

/**
 * The few changes Jarvis may make on screen, each only after the person presses Allow: add a note, create or
 * complete a task, move a deal to another stage, set a follow-up. Jarvis proposes; this class reads the records and
 * spells out exactly what will change (from and to), parks the change behind a one-time token, and makes it only
 * when the person allows it, through the same MCP tools the AI connectors use, so every change is in the AI
 * activity log and can be undone. Nothing here sends, calls, texts, imports or deletes.
 */
class PilotWrites
{
    public const KINDS = ['add_note', 'create_task', 'complete_task', 'move_deal', 'follow_up'];

    public const TOOLS = ['add_note' => 'add_note', 'create_task' => 'create_task', 'complete_task' => 'complete_task', 'move_deal' => 'move_opportunity', 'follow_up' => 'schedule_follow_up'];

    public function __construct(protected Server $server) {}

    public function tool(): array
    {
        return ['type' => 'function', 'function' => [
            'name' => 'propose_change',
            'description' => 'Propose ONE change for the user to Allow: add_note (lead_id or deal_id, text), create_task (text = title, board, due, optional lead_id), complete_task (task_id, and text = the task title as the user named it), move_deal (deal_id, stage), follow_up (lead_id or deal_id, due, optional text). Look up the ids first. Nothing changes until the user presses Allow. Never for emails, texts, calls, imports or deletes.',
            'parameters' => ['type' => 'object', 'properties' => (object) [
                'kind' => ['type' => 'string', 'enum' => self::KINDS],
                'lead_id' => ['type' => 'integer', 'description' => 'Lead (company) id'],
                'deal_id' => ['type' => 'integer', 'description' => 'Deal id'],
                'task_id' => ['type' => 'integer', 'description' => 'Task id (complete_task)'],
                'text' => ['type' => 'string', 'description' => 'Note text, or the task / follow-up title'],
                'board' => ['type' => 'string', 'description' => 'Task board name, e.g. Client work, Sales and follow-up, Admin work'],
                'due' => ['type' => 'string', 'description' => 'Due date YYYY-MM-DD'],
                'stage' => ['type' => 'string', 'description' => 'Stage name for move_deal'],
            ], 'required' => ['kind']],
        ]];
    }

    /**
     * Reads what the change would touch and describes it. On a problem it says what is wrong, for the model to fix.
     *
     * @return array{ok: bool, error?: string, title?: string, lines?: array, token?: string, url?: string|null}
     */
    public function preview(array $args, $user, ?array $owners): array
    {
        try {
            [$title, $lines, $input, $url] = $this->describe($args, $owners);
        } catch (\InvalidArgumentException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        $kind = (string) $args['kind'];
        $token = Str::random(40);
        Cache::put('pilot-change:'.hash('sha256', $token), ['user_id' => $user->id, 'kind' => $kind, 'tool' => self::TOOLS[$kind], 'input' => $input, 'title' => $title, 'url' => $url], now()->addMinutes(15));

        return ['ok' => true, 'kind' => $kind, 'title' => $title, 'lines' => $lines, 'token' => $token, 'url' => $url];
    }

    /** The person pressed Allow: make the parked change once. */
    public function apply(string $token, $user): array
    {
        $key = 'pilot-change:'.hash('sha256', $token);
        $change = Cache::pull($key);
        abort_unless($change && (int) $change['user_id'] === (int) $user->id, 410, 'That change expired or was already made. Ask Jarvis again.');
        $data = $this->call($change['tool'], $change['input'] + ['idempotency_key' => 'jarvis-'.substr(hash('sha256', $token), 0, 32)], $user);

        return ['ok' => true, 'message' => $this->done($change['kind'], $change['title']), 'audit_id' => $data['audit_id'] ?? null, 'url' => $change['url'], 'changes' => $data['changes'] ?? null];
    }

    /** Puts a change Jarvis made back as it was. */
    public function undo(int $auditId, $user): array
    {
        $row = DB::table('workspace_mcp_calls')->where('id', $auditId)->where('user_id', $user->id)->where('client_name', 'Jarvis on screen')->first();
        abort_unless($row, 404, 'That change was not made by Jarvis for you.');
        $first = $this->call('undo_ai_change', ['audit_id' => $auditId], $user, false);
        $data = isset($first['confirm_token']) ? $this->call('undo_ai_change', ['audit_id' => $auditId, 'confirm_token' => $first['confirm_token']], $user) : $first;

        return ['ok' => true, 'message' => 'Undone. It is back the way it was.', 'restored' => $data['restored'] ?? []];
    }

    protected function call(string $tool, array $input, $user, bool $final = true): array
    {
        $result = $this->server->call($tool, $input, new Context($user, ['write'], null, 'Jarvis on screen'));
        $data = $result['structuredContent'] ?? json_decode($result['content'][0]['text'] ?? '[]', true) ?? [];
        if (! empty($result['isError'])) {
            abort(422, (string) ($result['content'][0]['text'] ?? 'The CRM refused that change.'));
        }
        abort_if($final && ($data['status'] ?? null) === 'confirmation_required', 422, 'The CRM asked for another confirmation.');

        return (array) $data;
    }

    protected function describe(array $a, ?array $owners): array
    {
        $kind = (string) ($a['kind'] ?? '');
        $fail = fn (string $why) => throw new \InvalidArgumentException($why);
        in_array($kind, self::KINDS, true) || $fail('kind must be one of '.implode(', ', self::KINDS).'.');
        $text = trim((string) ($a['text'] ?? ''));
        $lead = ! empty($a['lead_id']) ? DB::table('organizations')->where('id', (int) $a['lead_id'])->first(['id', 'name', 'user_id']) : null;
        ! empty($a['lead_id']) && ! $lead && $fail('No lead with id '.$a['lead_id'].'. Look it up first.');
        $lead && $owners !== null && ! in_array($lead->user_id, $owners) && $fail('That lead is not one this user can change.');
        $deal = ! empty($a['deal_id']) ? DB::table('leads')->where('id', (int) $a['deal_id'])->first(['id', 'title', 'user_id', 'lead_pipeline_id', 'lead_pipeline_stage_id', 'person_id']) : null;
        ! empty($a['deal_id']) && ! $deal && $fail('No deal with id '.$a['deal_id'].'. Look it up first.');
        $deal && $owners !== null && ! in_array($deal->user_id, $owners) && $fail('That deal is not one this user can change.');
        $due = null;
        if (! empty($a['due'])) {
            try {
                $due = Carbon::parse((string) $a['due']);
            } catch (\Throwable) {
                $fail('due must be a date like 2027-01-05.');
            }
        }
        $leadUrl = $lead ? route('admin.workspace.leads.view', $lead->id) : null;
        $dealUrl = $deal ? route('admin.leads.view', $deal->id) : null;
        $about = $lead ? ['Lead', $lead->name] : ($deal ? ['Deal', $deal->title] : null);

        switch ($kind) {
            case 'add_note':
                ($lead || $deal) || $fail('add_note needs lead_id or deal_id.');
                $text !== '' || $fail('add_note needs the note text.');

                return ['Add a note to '.$about[1], [['label' => $about[0], 'to' => $about[1]], ['label' => 'Note', 'to' => Str::limit($text, 600)]],
                    array_filter(['company_id' => $lead?->id, 'opportunity_id' => $lead ? null : $deal?->id, 'body' => $text]), $leadUrl ?? $dealUrl];

            case 'create_task':
                $text !== '' || $fail('create_task needs a title in text.');
                $board = $this->board((string) ($a['board'] ?? ''), $fail);
                $lines = [['label' => 'Task', 'to' => Str::limit($text, 200)], ['label' => 'Board', 'to' => $board ? $board->name : 'General']];
                $due && $lines[] = ['label' => 'Due', 'to' => $due->format('D M j, Y')];
                $about && $lines[] = ['label' => $about[0], 'to' => $about[1]];

                return ['Create a task on '.($board ? $board->name : 'General'), $lines,
                    array_filter(['title' => $text, 'board_id' => $board?->id, 'due_at' => $due?->toDateString(), 'company_id' => $lead?->id, 'opportunity_id' => $lead ? null : $deal?->id], fn ($v) => $v !== null), route('admin.workspace.tasks.index')];

            case 'complete_task':
                $task = ! empty($a['task_id']) ? DB::table('activities')->where('id', (int) $a['task_id'])->first(['id', 'title', 'user_id', 'is_done', 'schedule_from']) : null;
                $task || $fail('complete_task needs a task_id from list_tasks.');
                $owners !== null && ! in_array($task->user_id, $owners) && $fail('That task is not one this user can change.');
                $task->is_done && $fail('That task is already done.');
                // When the person named the task, the id must be that task: never complete a different one.
                $named = collect(preg_split('/[^\pL\pN]+/u', mb_strtolower((string) ($a['text'] ?? ''))))->filter(fn ($w) => mb_strlen($w) >= 3)->unique();
                $have = mb_strtolower((string) $task->title);
                $named->isNotEmpty() && $named->filter(fn ($w) => str_contains($have, $w))->count() < ceil($named->count() * 0.6)
                    && $fail('Task '.$task->id.' is called "'.Str::limit((string) $task->title, 80).'", not "'.Str::limit((string) $a['text'], 80).'". Find the right task_id with list_tasks and its title filter.');
                $board = DB::table('workspace_task_states as s')->leftJoin('workspace_task_pipelines as p', 'p.id', '=', 's.pipeline_id')->where('s.activity_id', $task->id)->value('p.name');

                return ['Mark "'.Str::limit((string) $task->title, 80).'" done', [['label' => 'Task', 'to' => (string) $task->title], ['label' => 'Board', 'to' => $board ?: 'General'],
                    ['label' => 'Status', 'from' => 'Open'.($task->schedule_from ? ', due '.Carbon::parse($task->schedule_from)->format('M j') : ''), 'to' => 'Done']],
                    ['task_id' => $task->id], route('admin.workspace.tasks.index')];

            case 'move_deal':
                $deal || $fail('move_deal needs deal_id.');
                $wanted = mb_strtolower(trim((string) ($a['stage'] ?? '')));
                $wanted !== '' || $fail('move_deal needs the stage name.');
                $stages = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $deal->lead_pipeline_id)->orderBy('sort_order')->get(['id', 'name', 'code']);
                $stage = $stages->first(fn ($s) => mb_strtolower($s->name) === $wanted || mb_strtolower($s->code) === $wanted)
                    ?? $stages->first(fn ($s) => str_contains(mb_strtolower($s->name), $wanted));
                $stage || $fail('No stage "'.$a['stage'].'" in this deal\'s pipeline. Stages: '.$stages->pluck('name')->implode(', ').'.');
                (int) $stage->id === (int) $deal->lead_pipeline_stage_id && $fail('The deal is already in '.$stage->name.'.');
                $from = $stages->firstWhere('id', $deal->lead_pipeline_stage_id)?->name ?? 'none';

                return ['Move "'.$deal->title.'" to '.$stage->name, [['label' => 'Deal', 'to' => $deal->title], ['label' => 'Stage', 'from' => $from, 'to' => $stage->name]],
                    ['opportunity_id' => $deal->id, 'stage' => (string) $stage->id], $dealUrl];

            case 'follow_up':
                ($lead || $deal) || $fail('follow_up needs lead_id or deal_id.');
                $due || $fail('follow_up needs a due date.');
                $title = $text !== '' ? $text : 'Follow up with '.$about[1];
                $lines = [['label' => $about[0], 'to' => $about[1]], ['label' => 'Follow-up task', 'to' => $title], ['label' => 'Due', 'to' => $due->format('D M j, Y')]];
                if ($lead) {
                    $previous = DB::table('workspace_lead_profiles')->where('organization_id', $lead->id)->value('next_follow_up_at');
                    $lines[] = ['label' => 'Next follow-up', 'from' => $previous ? Carbon::parse($previous)->format('M j, Y') : 'none', 'to' => $due->format('M j, Y')];
                }

                return ['Set a follow-up for '.$about[1], $lines,
                    array_filter(['company_id' => $lead?->id, 'opportunity_id' => $lead ? null : $deal?->id, 'due_at' => $due->toDateString(), 'title' => $title]), $leadUrl ?? $dealUrl];
        }

        return $fail('Unknown change.');
    }

    protected function board(string $name, callable $fail)
    {
        $name = mb_strtolower(trim($name));
        if ($name === '' || $name === 'general') {
            return null;
        }
        $boards = DB::table('workspace_task_pipelines')->get(['id', 'name']);

        return $boards->first(fn ($b) => mb_strtolower($b->name) === $name) ?? $boards->first(fn ($b) => str_contains(mb_strtolower($b->name), $name))
            ?? $fail('No task board "'.$name.'". Boards: '.$boards->pluck('name')->implode(', ').', or General.');
    }

    protected function done(string $kind, string $title): string
    {
        return 'Done: '.$title.'.';
    }
}
