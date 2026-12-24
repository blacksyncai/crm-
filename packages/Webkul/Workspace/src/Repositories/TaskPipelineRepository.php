<?php

namespace Webkul\Workspace\Repositories;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Core\Eloquent\Repository;
use Webkul\Workspace\Services\TaskBoard;

class TaskPipelineRepository extends Repository
{
    /** The boards a new workspace starts with. Anyone who can edit tasks can rename, change or delete them. */
    public const DEFAULTS = [
        'Client work' => ['Requested', 'In progress', 'Waiting on client', 'Delivered'],
        'Sales and follow-up' => ['To reach out', 'Contacted', 'Follow-up scheduled', 'Done'],
        'Admin work' => ['To do', 'In progress', 'Waiting', 'Done'],
    ];

    /** Marks that a workspace got its default boards, so deleting them all never brings them back. */
    public const SEEDED = 'task-pipelines-seeded';

    public function model(): string
    {
        return 'Webkul\Workspace\Contracts\TaskPipeline';
    }

    /** What each default board is for, so forms can suggest one by context. Matched by name; renamed boards are not guessed. */
    public const ROLES = ['client' => 'Client work', 'sales' => 'Sales and follow-up', 'admin' => 'Admin work'];

    /** Boards for a picker, creating the defaults first if this workspace has never had them. */
    public function options()
    {
        $this->ensureDefaults(auth()->guard('user')->id());

        return $this->ordered();
    }

    /** The board for a kind of work (client, sales or admin), or null when the workspace has none by that name. */
    public function forRole(string $role, $boards = null): ?int
    {
        $name = mb_strtolower(self::ROLES[$role] ?? '');

        return ($boards ?? $this->ordered())->first(fn ($board) => mb_strtolower(trim($board->name)) === $name)?->id;
    }

    /** Puts a task on a board's first open column (or General when null), keeping it done or open as it is. */
    public function place($activity, ?int $pipelineId): void
    {
        $pipeline = $pipelineId ? $this->getModel()->newQuery()->find($pipelineId) : null;
        $state = app(TaskBoard::class)->state($activity);
        $done = (bool) $activity->is_done;
        $stage = $pipeline?->fallback($done);
        $state->fill(['pipeline_id' => $pipeline?->id, 'stage' => $stage['key'] ?? null]);
        if (! $done) {
            $state->status = $pipeline ? $pipeline->statusFor($stage) : 'todo';
        }
        $state->save();
    }

    public function ordered()
    {
        return $this->getModel()->newQuery()->orderBy('position')->orderBy('id')->get();
    }

    /** Creates the default boards the first time a workspace opens Tasks. Safe to call on every visit. */
    public function ensureDefaults(?int $userId = null): void
    {
        if (DB::table('workspace_records')->where('external_key', self::SEEDED)->exists()) {
            return;
        }
        DB::transaction(function () use ($userId) {
            $inserted = DB::table('workspace_records')->insertOrIgnore(['kind' => 'setting', 'title' => 'Default task boards created', 'status' => 'done', 'external_key' => self::SEEDED, 'created_at' => now(), 'updated_at' => now()]);
            if (! $inserted || $this->getModel()->newQuery()->exists()) {
                return;
            }
            $position = 0;
            foreach (self::DEFAULTS as $name => $stages) {
                $this->getModel()->newQuery()->create(['name' => $name, 'stages' => self::stages($stages), 'position' => $position++, 'created_by' => $userId]);
            }
        });
    }

    /**
     * Stage names into stored stages. The last one is the finish line unless one is marked done.
     *
     * @param  array<int, string|array{key?: string, name: string, done?: bool}>  $stages
     */
    public static function stages(array $stages): array
    {
        $out = [];
        $used = [];
        foreach (array_values($stages) as $stage) {
            $stage = is_array($stage) ? $stage : ['name' => $stage];
            $name = mb_substr(trim((string) $stage['name']), 0, 40);
            $key = ! empty($stage['key']) ? Str::limit(preg_replace('/[^a-z0-9_]/', '', strtolower($stage['key'])), 40, '') : '';
            if ($key === '' || in_array($key, $used, true)) {
                $base = Str::limit(Str::slug($name, '_') ?: 'stage', 32, '');
                $key = $base;
                for ($i = 2; in_array($key, $used, true); $i++) {
                    $key = $base.'_'.$i;
                }
            }
            $used[] = $key;
            $out[] = ['key' => $key, 'name' => $name, 'done' => (bool) ($stage['done'] ?? false)];
        }
        if (! collect($out)->contains('done', true)) {
            $out[count($out) - 1]['done'] = true;
        }

        return $out;
    }
}
