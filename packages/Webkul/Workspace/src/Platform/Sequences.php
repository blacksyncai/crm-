<?php

namespace Webkul\Workspace\Platform;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Email\Repositories\EmailRepository;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Services\Mailboxes;
use Webkul\Workspace\Services\TaskBoard;
use Webkul\Workspace\Services\TextAutomations;
use Webkul\Workspace\Services\Twilio;

/**
 * Follow-up sequences: timed texts, emails and tasks for one lead. A sequence sends nothing until
 * someone turns it on. A run stops by itself when the lead replies, opts out or the deal closes.
 * Texts and emails go out only between 8am and 8pm in the workspace's time zone.
 */
class Sequences
{
    public const KIND = 'sequence';

    public const RUN = 'sequence_run';

    public const TYPES = ['sms' => 'Text', 'email' => 'Email', 'task' => 'Task for me'];

    public const WINDOW = [8, 20];

    /** @return Collection<int, object> */
    public function all()
    {
        $counts = DB::table('workspace_records')->where('kind', self::RUN)->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.sequence_id')) as sid, status, count(*) as n")->groupBy('sid', 'status')->get()->groupBy('sid');

        return DB::table('workspace_records')->where('kind', self::KIND)->orderByDesc('id')->get()->map(fn ($r) => $this->present($r, $counts->get((string) $r->id, collect())));
    }

    public function find(int $id): object
    {
        $row = DB::table('workspace_records')->where('kind', self::KIND)->where('id', $id)->first() ?? abort(404);

        return $this->present($row, collect());
    }

    protected function present(object $r, $counts): object
    {
        $d = json_decode((string) $r->data, true) ?: [];

        return (object) ['id' => $r->id, 'title' => $r->title, 'status' => $r->status, 'user_id' => $r->user_id, 'steps' => $d['steps'] ?? [], 'trigger_stage_id' => $d['trigger_stage_id'] ?? null,
            'active' => (int) ($counts->firstWhere('status', 'active')->n ?? 0), 'done' => (int) ($counts->firstWhere('status', 'done')->n ?? 0), 'stopped' => (int) ($counts->firstWhere('status', 'stopped')->n ?? 0)];
    }

    /** Validate and store. New sequences start as drafts: nothing sends until the owner turns it on. */
    public function save(?int $id, array $input, int $userId): int
    {
        $steps = collect($input['steps'] ?? [])->map(fn ($s) => [
            'wait_days' => max(0, min(365, (int) ($s['wait_days'] ?? 0))), 'wait_hours' => max(0, min(23, (int) ($s['wait_hours'] ?? 0))),
            'type' => array_key_exists($s['type'] ?? '', self::TYPES) ? $s['type'] : 'task',
            'subject' => mb_substr(trim((string) ($s['subject'] ?? '')), 0, 200), 'body' => mb_substr(trim((string) ($s['body'] ?? '')), 0, 4000),
        ])->filter(fn ($s) => $s['body'] !== '')->values();
        if ($steps->isEmpty()) {
            throw ValidationException::withMessages(['steps' => 'Add at least one step with a message.']);
        }
        if ($steps->count() > 20) {
            throw ValidationException::withMessages(['steps' => 'Keep a sequence to 20 steps or fewer.']);
        }
        foreach ($steps as $i => $s) {
            if ($s['type'] === 'email' && $s['subject'] === '') {
                throw ValidationException::withMessages(['steps' => 'Step '.($i + 1).' is an email: give it a subject.']);
            }
            if ($s['type'] === 'sms' && mb_strlen($s['body']) > 640) {
                throw ValidationException::withMessages(['steps' => 'Step '.($i + 1).' is over 640 characters, about 4 texts. Shorten it.']);
            }
        }
        if ($steps->contains('type', 'sms') && ! $steps->contains(fn ($s) => $s['type'] === 'sms' && preg_match('/\bstop\b/i', $s['body']))) {
            throw ValidationException::withMessages(['steps' => 'Add "Reply STOP to opt out" to at least the first text. Carriers require it.']);
        }
        $trigger = ! empty($input['trigger_stage_id']) && DB::table('lead_pipeline_stages')->where('id', (int) $input['trigger_stage_id'])->exists() ? (int) $input['trigger_stage_id'] : null;
        $data = ['steps' => $steps->all(), 'trigger_stage_id' => $trigger];
        $title = mb_substr(trim((string) ($input['title'] ?? '')) ?: 'Follow-up', 0, 120);
        if ($id) {
            $row = DB::table('workspace_records')->where('kind', self::KIND)->where('id', $id)->first() ?? abort(404);
            DB::table('workspace_records')->where('id', $row->id)->update(['title' => $title, 'data' => json_encode($data), 'updated_at' => now()]);

            return $row->id;
        }

        return DB::table('workspace_records')->insertGetId(['kind' => self::KIND, 'title' => $title, 'status' => 'draft', 'user_id' => $userId, 'data' => json_encode($data), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function setStatus(int $id, string $status): void
    {
        abort_unless(in_array($status, ['active', 'paused'], true), 422);
        DB::table('workspace_records')->where('kind', self::KIND)->where('id', $id)->update(['status' => $status, 'updated_at' => now()]);
    }

    public function delete(int $id): void
    {
        DB::table('workspace_records')->where('kind', self::RUN)->where('data->sequence_id', $id)->where('status', 'active')->update(['status' => 'stopped', 'data' => DB::raw("JSON_SET(data, '$.stop_reason', 'Sequence removed')"), 'updated_at' => now()]);
        DB::table('workspace_records')->where('kind', self::KIND)->where('id', $id)->delete();
    }

    /** Put one lead (company) on a sequence. Returns false when it is already running there. */
    public function enroll(int $sequenceId, int $organizationId, ?int $userId, string $via = 'manual'): bool
    {
        $sequence = $this->find($sequenceId);
        if ($sequence->status !== 'active') {
            throw ValidationException::withMessages(['sequence_id' => 'Turn this sequence on before adding leads.']);
        }
        $key = 'seq:'.$sequenceId.':'.$organizationId;
        $existing = DB::table('workspace_records')->where('external_key', $key)->first();
        if ($existing && $existing->status === 'active') {
            return false;
        }
        $first = $sequence->steps[0];
        $row = ['kind' => self::RUN, 'organization_id' => $organizationId, 'user_id' => $sequence->user_id ?? $userId, 'title' => $sequence->title, 'status' => 'active',
            'due_at' => now()->addDays($first['wait_days'])->addHours($first['wait_hours']), 'external_key' => $key,
            'data' => json_encode(['sequence_id' => $sequenceId, 'step' => 0, 'enrolled_at' => now()->toIso8601String(), 'enrolled_by' => $userId, 'via' => $via, 'log' => []]), 'updated_at' => now()];
        $existing ? DB::table('workspace_records')->where('id', $existing->id)->update($row) : DB::table('workspace_records')->insert($row + ['created_at' => now()]);

        return true;
    }

    public function stop(int $runId, string $reason): void
    {
        $run = DB::table('workspace_records')->where('kind', self::RUN)->where('id', $runId)->first();
        if ($run && $run->status === 'active') {
            $data = json_decode((string) $run->data, true) ?: [];
            $data['stop_reason'] = $reason;
            DB::table('workspace_records')->where('id', $runId)->update(['status' => 'stopped', 'data' => json_encode($data), 'updated_at' => now()]);
        }
    }

    /** @return Collection<int, object> */
    public function runsFor(int $organizationId)
    {
        return DB::table('workspace_records')->where('kind', self::RUN)->where('organization_id', $organizationId)->orderByDesc('updated_at')->get()
            ->map(fn ($r) => (object) (['id' => $r->id, 'title' => $r->title, 'status' => $r->status, 'due_at' => $r->due_at] + (json_decode((string) $r->data, true) ?: [])));
    }

    /** Deals created in or moved into a trigger stage start that stage's sequences. */
    public function onStage($lead): void
    {
        $organizationId = $lead->person?->organization_id;
        if (! $organizationId || ! $lead->lead_pipeline_stage_id) {
            return;
        }
        foreach ($this->all()->where('status', 'active')->where('trigger_stage_id', (int) $lead->lead_pipeline_stage_id) as $sequence) {
            $this->enroll($sequence->id, $organizationId, null, 'stage');
        }
    }

    /** Run every due step. Called each minute by the scheduler. */
    public function tick(int $limit = 50): int
    {
        $done = 0;
        $active = DB::table('workspace_records')->where('kind', self::KIND)->where('status', 'active')->pluck('id')->all();
        $due = DB::table('workspace_records')->where('kind', self::RUN)->where('status', 'active')->where('due_at', '<=', now())->orderBy('due_at')->limit($limit)->get();
        foreach ($due as $run) {
            $data = json_decode((string) $run->data, true) ?: [];
            if (! in_array((int) ($data['sequence_id'] ?? 0), $active, true)) {
                continue; // Paused sequence: its runs wait where they are.
            }
            $claimed = DB::table('workspace_records')->where('id', $run->id)->where('status', 'active')->where('due_at', $run->due_at)->update(['due_at' => now()->addMinutes(10)]);
            if ($claimed) {
                rescue(fn () => $this->advance($run, $data), report: true);
                $done++;
            }
        }

        return $done;
    }

    protected function advance(object $run, array $data): void
    {
        $sequence = $this->find((int) $data['sequence_id']);
        if ($reason = $this->stopReason($run->organization_id, $data)) {
            $this->stop($run->id, $reason);

            return;
        }
        $step = $sequence->steps[(int) $data['step']] ?? null;
        if (! $step) {
            DB::table('workspace_records')->where('id', $run->id)->update(['status' => 'done', 'updated_at' => now()]);

            return;
        }
        if ($step['type'] !== 'task' && ($later = $this->nextWindow())) {
            DB::table('workspace_records')->where('id', $run->id)->update(['due_at' => $later, 'updated_at' => now()]);

            return;
        }
        try {
            [$ok, $note] = $this->perform($step, $run, $sequence);
        } catch (\Throwable $e) {
            // Never retry a send whose outcome is unknown: stop and let the owner look.
            report($e);
            [$ok, $note] = [false, 'The provider did not confirm this step. Check Sent before restarting.'];
        }
        $data['log'][] = ['step' => (int) $data['step'] + 1, 'type' => $step['type'], 'ok' => $ok, 'note' => $note, 'at' => now()->toIso8601String()];
        if (! $ok) {
            $data['stop_reason'] = $note;
            DB::table('workspace_records')->where('id', $run->id)->update(['status' => 'stopped', 'data' => json_encode($data), 'updated_at' => now()]);

            return;
        }
        $data['step'] = (int) $data['step'] + 1;
        $next = $sequence->steps[$data['step']] ?? null;
        DB::table('workspace_records')->where('id', $run->id)->update(['status' => $next ? 'active' : 'done', 'data' => json_encode($data), 'updated_at' => now(),
            'due_at' => $next ? now()->addDays($next['wait_days'])->addHours($next['wait_hours']) : null]);
    }

    /** Null inside sending hours, otherwise the next 8am (with a few minutes' spread). */
    public function nextWindow(): ?CarbonImmutable
    {
        $tz = (string) config('workspace.timezone.default', 'America/New_York');
        $local = CarbonImmutable::now($tz);
        if ($local->hour >= self::WINDOW[0] && $local->hour < self::WINDOW[1]) {
            return null;
        }
        $start = $local->hour < self::WINDOW[0] ? $local->setTime(self::WINDOW[0], 0) : $local->addDay()->setTime(self::WINDOW[0], 0);

        return $start->addMinutes(random_int(0, 20))->utc();
    }

    protected function stopReason(int $organizationId, array $data): ?string
    {
        $since = $data['enrolled_at'] ?? now()->toIso8601String();
        if (DB::table('workspace_communications')->where('organization_id', $organizationId)->where('kind', 'sms')->where('direction', 'incoming')->where('created_at', '>', $since)->exists()) {
            return 'Replied by text';
        }
        $persons = DB::table('persons')->where('organization_id', $organizationId)->pluck('id');
        if ($persons->isNotEmpty() && DB::table('emails')->whereIn('person_id', $persons)->where('folders', 'like', '%inbox%')->where('created_at', '>', $since)->exists()) {
            return 'Replied by email';
        }
        if ($persons->isNotEmpty() && DB::table('leads')->join('lead_pipeline_stages as s', 's.id', '=', 'leads.lead_pipeline_stage_id')->whereIn('leads.person_id', $persons)->whereIn('s.code', ['won', 'lost'])->where('leads.updated_at', '>', $since)->exists()) {
            return 'Deal closed';
        }

        return null;
    }

    /** @return array{0: bool, 1: string} */
    protected function perform(array $step, object $run, object $sequence): array
    {
        $person = DB::table('persons')->where('organization_id', $run->organization_id)->orderBy('id')->first();
        $company = (string) DB::table('organizations')->where('id', $run->organization_id)->value('name');
        $owner = DB::table('users')->where('id', $run->user_id)->first();
        $texts = app(TextAutomations::class);
        $first = $person?->name ? strtok($person->name, ' ') : '';
        $fill = fn (string $s) => $texts->fill($s, ['first_name' => $first, 'name' => (string) $person?->name, 'company' => $company, 'my_name' => (string) $owner?->name, 'my_first_name' => $owner?->name ? strtok($owner->name, ' ') : '']);
        $body = $fill($step['body']);

        if ($step['type'] === 'task') {
            $activity = app(ActivityRepository::class)->create(['type' => TaskBoard::TYPE, 'title' => Str::limit($body, 180), 'comment' => 'From the follow-up "'.$sequence->title.'"', 'schedule_from' => now(), 'schedule_to' => now()->addMinutes(30), 'is_done' => 0, 'user_id' => $run->user_id]);
            DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $run->organization_id, 'activity_id' => $activity->id]);

            return [true, 'Task created'];
        }

        if ($step['type'] === 'sms') {
            $twilio = app(Twilio::class);
            $phone = ContactIdentity::phone((string) (json_decode((string) $person?->contact_numbers, true)[0]['value'] ?? ''));
            if (! $twilio->sends()) {
                return [false, 'Texting is not connected (Settings, Texting)'];
            }
            if (! $phone) {
                return [false, 'No phone number on this lead'];
            }
            if (DB::table('workspace_suppressions')->where('kind', 'phone')->where('value', $phone)->exists()) {
                return [false, 'Number is on the do-not-contact list'];
            }
            $id = DB::table('workspace_communications')->insertGetId(['organization_id' => $run->organization_id, 'user_id' => $run->user_id, 'kind' => 'sms', 'direction' => 'outgoing', 'status' => 'submitting',
                'request_key' => 'seq:'.$run->id.':'.Str::uuid(), 'from_number' => $twilio->settings()['from_number'], 'to_number' => $phone, 'body' => $body,
                'data' => json_encode(['provider' => 'twilio', 'automation' => 'sequence', 'sequence_id' => $sequence->id]), 'created_at' => now(), 'updated_at' => now()]);
            $response = $twilio->send($phone, $body, $twilio->statusUrl($id));
            DB::table('workspace_communications')->where('id', $id)->update($response->successful()
                ? ['remote_id' => (string) $response->json('sid'), 'status' => (string) ($response->json('status') ?: 'queued'), 'updated_at' => now()]
                : ['status' => 'failed', 'updated_at' => now()]);

            return $response->successful() ? [true, 'Text sent'] : [false, 'Twilio refused the text: '.Str::limit((string) $response->json('message'), 120)];
        }

        $email = ContactIdentity::email((string) (json_decode((string) $person?->emails, true)[0]['value'] ?? ''));
        $account = app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'mailbox')->where('user_id', $run->user_id)->first();
        if (! $account) {
            return [false, 'The sequence owner has no connected mailbox (Settings, Email & calling)'];
        }
        if (! $email) {
            return [false, 'No email address on this lead'];
        }
        if (DB::table('workspace_suppressions')->where('kind', 'email')->where('value', $email)->exists()) {
            return [false, 'Email is on the do-not-contact list'];
        }
        $subject = $fill($step['subject']);
        $messageId = Str::uuid()->toString().'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'crm.local');
        $record = app(EmailRepository::class)->create(['subject' => $subject, 'reply' => nl2br(e($body)), 'reply_to' => [$email], 'cc' => [], 'name' => (string) $owner?->name,
            'unique_id' => $messageId, 'message_id' => $messageId, 'reference_ids' => [$messageId], 'person_id' => $person?->id, 'is_read' => 1, 'folders' => ['draft']]);
        app(Mailboxes::class)->send($account, $email, [], $subject, $body);
        $record->update(['folders' => ['sent'], 'from' => [$account->address], 'sender' => [$account->address]]);

        return [true, 'Email sent'];
    }
}
