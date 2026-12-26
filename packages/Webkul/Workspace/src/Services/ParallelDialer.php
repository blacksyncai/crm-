<?php

namespace Webkul\Workspace\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\User\Repositories\UserRepository;
use Webkul\Workspace\Jobs\AnalyzeCall;
use Webkul\Workspace\Platform\CallOutcomes;
use Webkul\Workspace\Platform\Suppression;
use Webkul\Workspace\Repositories\CommunicationRepository;
use Webkul\Workspace\Repositories\RecordRepository;

class ParallelDialer
{
    public function __construct(protected RecordRepository $records, protected Plivo $plivo, protected CommunicationRepository $messages) {}

    public function owners($user): ?array
    {
        if ($user->view_permission === 'global') {
            return null;
        }
        if ($user->view_permission === 'group') {
            return app(UserRepository::class)->getModel()->whereHas('groups', fn ($q) => $q->whereIn('groups.id', $user->groups()->pluck('groups.id')))->pluck('id')->push($user->id)->unique()->all();
        }

        return [$user->id];
    }

    public function phones($person): array
    {
        $phones = [];
        foreach ($person?->contact_numbers ?? [] as $row) {
            if (is_array($row) && str_contains(strtolower((string) ($row['label'] ?? '')), 'dnc')) {
                continue;
            }
            $value = is_array($row) ? ($row['value'] ?? '') : $row;
            $number = DialerNumbers::normalize((string) $value);
            if ($number) {
                $phones[] = $number;
            }
        }

        return array_values(array_unique($phones));
    }

    public function phone($person): ?string
    {
        return $this->phones($person)[0] ?? null;
    }

    public function targets(array $ids, $user, array $destinations = []): array
    {
        abort_unless($user && $user->status && ($user->role?->permission_type === 'all' || $user->hasPermission('workspace.edit')), 403);
        $owners = $this->owners($user);
        $leads = app(LeadRepository::class)->getModel()->with(['person.organization', 'stage'])->whereIn('id', $ids)->orderBy('id')->when($owners !== null, fn ($q) => $q->whereIn('user_id', $owners))->get();
        abort_unless($leads->count() === count($ids), 404);
        $targets = [];
        foreach ($leads as $lead) {
            $org = $lead->person?->organization;
            $number = $destinations[$lead->id] ?? $this->phone($lead->person);
            abort_unless(in_array($number, $this->phones($lead->person), true), 422, 'Select a phone number recorded on this contact.');
            if (! $org || ! $number || in_array($lead->stage?->code, ['won', 'lost']) || ($owners !== null && ! in_array($org->user_id, $owners))) {
                throw ValidationException::withMessages(['lead_ids' => 'Choose open opportunities with an accessible company and a valid phone number.']);
            }
            app(Suppression::class)->ensureAllowed('phone', $number);
            if (collect($targets)->contains('number', $number)) {
                throw ValidationException::withMessages(['lead_ids' => 'Two selected records share a phone number. Select only one to prevent duplicate calls.']);
            }
            $targets[] = ['lead_id' => $lead->id, 'organization_id' => $org->id, 'name' => $org->name, 'number' => $number];
        }

        return $targets;
    }

    public function create(array $ids, $user, string $key, array $destinations = [])
    {
        $targets = $this->targets($ids, $user, $destinations);
        $preferences = $this->plivo->preferences($user->id);
        abort_unless($this->plivo->configured() && $preferences['caller_id'], 422, 'Connect Plivo and select your caller ID first.');
        abort_unless($this->plivo->owns($preferences['caller_id']), 422, 'Select a caller ID owned by your Plivo account.');
        if ($preferences['mode'] === 'bridge') {
            abort_unless($preferences['my_number'], 422, 'Add your own phone number in the phone panel first.');
        }

        return DB::transaction(function () use ($ids, $user, $key, $targets, $preferences, $destinations) {
            app(UserRepository::class)->getModel()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $existing = $this->records->getModel()->where('external_key', 'parallel:'.$key)->first();
            if ($existing) {
                abort_unless($existing->user_id === $user->id && $existing->data['lead_ids'] === $ids && ($existing->data['destinations'] ?? []) === $destinations, 409);

                return $existing;
            }
            abort_if($this->records->getModel()->where('kind', 'parallel_call')->where('user_id', $user->id)->whereIn('status', ['ready', 'submitting', 'unconfirmed', 'ringing', 'connected', 'stopping'])->exists(), 409, 'Finish or stop your existing dialing round first.');

            return $this->records->create(['kind' => 'parallel_call', 'user_id' => $user->id, 'title' => 'Parallel dialing round', 'status' => 'ready', 'external_key' => 'parallel:'.$key, 'data' => ['lead_ids' => $ids, 'targets' => $targets, 'destinations' => $destinations, 'mode' => $preferences['mode'], 'caller_id' => $preferences['caller_id'], 'my_number' => $preferences['my_number'], 'record' => $preferences['record'], 'winner' => null]]);
        });
    }

    public function callbackUrl(int $id, string $event): string
    {
        return URL::temporarySignedRoute('workspace.parallel.callback', now()->addDay(), ['id' => $id, 'event' => $event]);
    }

    public function submitBridge($batch): void
    {
        $claimed = $this->records->getModel()->whereKey($batch->id)->where('status', 'ready')->update(['status' => 'submitting']);
        if (! $claimed) {
            return;
        }
        try {
            $response = $this->plivo->client()->post('Call/', ['from' => $batch->data['caller_id'], 'to' => $batch->data['my_number'], 'answer_url' => $this->callbackUrl($batch->id, 'answer'), 'answer_method' => 'POST', 'ring_url' => $this->callbackUrl($batch->id, 'ring'), 'ring_method' => 'POST', 'hangup_url' => $this->callbackUrl($batch->id, 'end'), 'hangup_method' => 'POST', 'ring_timeout' => 25]);
            if (! $response->successful()) {
                $this->records->getModel()->whereKey($batch->id)->where('status', 'submitting')->update(['status' => 'failed']);
                throw ValidationException::withMessages(['phone' => 'Plivo rejected the call to your phone. Check your caller ID and account credit.']);
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->records->getModel()->whereKey($batch->id)->where('status', 'submitting')->update(['status' => 'unconfirmed']);
            throw ValidationException::withMessages(['phone' => 'Plivo did not confirm this round. Stop it and check the provider call log before trying again.']);
        }
    }

    public function answer(int $id, ?int $endpointUser = null): string
    {
        return DB::transaction(function () use ($id, $endpointUser) {
            $batch = $this->records->getModel()->where('kind', 'parallel_call')->lockForUpdate()->findOrFail($id);
            abort_if($endpointUser !== null && ($batch->user_id !== $endpointUser || $batch->data['mode'] !== 'browser'), 403);
            if (! in_array($batch->status, ['ready', 'submitting', 'ringing'])) {
                return '<Hangup/>';
            }
            $user = app(UserRepository::class)->find($batch->user_id);
            try {
                $targets = $this->targets($batch->data['lead_ids'], $user, $batch->data['destinations'] ?? []);
            } catch (\Throwable $e) {
                $batch->update(['status' => 'blocked']);

                return '<Hangup/>';
            }
            if ($targets !== $batch->data['targets']) {
                $batch->update(['status' => 'blocked']);

                return '<Hangup/>';
            }
            $aleg = (string) request('CallUUID');
            if (! preg_match('/^[A-Za-z0-9_-]{10,100}$/', $aleg)) {
                return '<Hangup/>';
            }
            if (! empty($batch->data['aleg']) && $batch->data['aleg'] !== $aleg) {
                return '<Hangup/>';
            }
            $data = $batch->data;
            $data['aleg'] = $aleg;
            foreach ($targets as $target) {
                $this->messages->getModel()->firstOrCreate(['request_key' => 'parallel:'.$id.':'.$target['lead_id']], ['organization_id' => $target['organization_id'], 'user_id' => $user->id, 'kind' => 'call', 'direction' => 'outgoing', 'status' => 'ringing', 'from_number' => $data['caller_id'], 'to_number' => $target['number'], 'data' => ['via' => 'parallel', 'batch_id' => $id, 'lead_id' => $target['lead_id']]]);
            }
            $batch->update(['status' => 'ringing', 'data' => $data]);
            $e = fn ($s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $record = $data['record'] ? '<Record recordSession="true" startOnDialAnswer="true" redirect="false" maxLength="3600" callbackUrl="'.$e($this->callbackUrl($id, 'recording')).'" transcriptionType="auto" transcriptionUrl="'.$e($this->callbackUrl($id, 'transcript')).'" />' : '';

            return $record.'<Dial callerId="'.$e($data['caller_id']).'" timeout="35" callbackUrl="'.$e($this->callbackUrl($id, 'dial')).'" callbackMethod="POST" action="'.$e($this->callbackUrl($id, 'end')).'" method="POST">'.implode('', array_map(fn ($t) => '<Number>'.$e($t['number']).'</Number>', $targets)).'</Dial>';
        });
    }

    public function event(int $id, string $event): void
    {
        DB::transaction(function () use ($id, $event) {
            $batch = $this->records->getModel()->where('kind', 'parallel_call')->lockForUpdate()->findOrFail($id);
            $data = $batch->data;
            if ($event === 'ring' && ! empty(request('CallUUID'))) {
                $data['aleg'] = request('CallUUID');
                $batch->update(['data' => $data]);
            }
            if ($event === 'dial' && ! empty($data['aleg']) && request('DialALegUUID') && request('DialALegUUID') !== $data['aleg']) {
                return;
            }
            if ($event === 'dial' && preg_match('/^[A-Za-z0-9_-]{10,100}$/', (string) request('DialBLegUUID'))) {
                $number = '+'.preg_replace('/\D/', '', (string) request('DialBLegTo'));
                $target = collect($data['targets'])->firstWhere('number', $number);
                if ($target) {
                    $this->messages->getModel()->where('request_key', 'parallel:'.$id.':'.$target['lead_id'])->update(['remote_id' => request('DialBLegUUID')]);
                }
            }
            if ($event === 'dial' && request('DialAction') === 'connected' && in_array($batch->status, ['ringing', 'no-answer']) && empty($data['winner'])) {
                $number = '+'.preg_replace('/\D/', '', (string) request('DialBLegTo'));
                $target = collect($data['targets'])->firstWhere('number', $number);
                if (! $target) {
                    return;
                }
                $data['winner'] = $target;
                $ended = $batch->status === 'no-answer';
                $batch->update(['status' => $ended ? 'completed' : 'connected', 'data' => $data]);
                foreach ($data['targets'] as $row) {
                    $this->messages->getModel()->where('request_key', 'parallel:'.$id.':'.$row['lead_id'])->update(['status' => $row['lead_id'] === $target['lead_id'] ? ($ended ? 'completed' : 'in-progress') : 'canceled']);
                }
            }
            if ($event === 'end' && ! in_array($batch->status, ['canceled', 'blocked', 'failed'])) {
                $batch->update(['status' => empty($data['winner']) ? 'no-answer' : 'completed']);
                $this->messages->getModel()->where('data->batch_id', $id)->whereIn('status', ['ringing', 'in-progress'])->update(['status' => empty($data['winner']) ? 'no-answer' : 'completed']);
                foreach ($this->messages->getModel()->where('data->batch_id', $id)->whereIn('status', ['no-answer', 'canceled', 'busy', 'failed'])->get() as $unanswered) {
                    CallOutcomes::fromStatus($unanswered);
                }
            }
            if ($event === 'end' && ! empty($data['winner']) && request()->has('DialBLegDuration')) {
                $message = $this->messages->getModel()->where('request_key', 'parallel:'.$id.':'.$data['winner']['lead_id'])->first();
                if ($message) {
                    $message->update(['data' => array_merge($message->data ?? [], ['duration_seconds' => max(0, (int) request('DialBLegDuration', 0))])]);
                }
            }
            if ($event === 'transcript' && ($data['record'] ?? false) && ! empty($data['winner'])) {
                $text = mb_substr((string) request('transcription'), 0, 100000);
                $message = $this->messages->getModel()->where('request_key', 'parallel:'.$id.':'.$data['winner']['lead_id'])->first();
                if ($message && $text !== '' && $message->body !== $text) {
                    $message->update(['body' => $text]);
                    AnalyzeCall::dispatch($message->id)->afterCommit();
                }
            }
            if ($event === 'recording' && ($data['record'] ?? false)) {
                $url = (string) request('RecordUrl');
                $host = strtolower((string) parse_url($url, PHP_URL_HOST));
                if (parse_url($url, PHP_URL_SCHEME) === 'https' && ($host === 'media.plivo.com' || str_ends_with($host, '.plivo.com')) && ! empty($data['winner'])) {
                    $message = $this->messages->getModel()->where('request_key', 'parallel:'.$id.':'.$data['winner']['lead_id'])->first();
                    if ($message) {
                        $message->update(['data' => array_merge($message->data ?? [], ['recording_url' => $url, 'duration_seconds' => (int) request('RecordingDuration')])]);
                    }
                }
            }
        });
        if ($event === 'ring') {
            $batch = $this->records->findOrFail($id);
            if (in_array($batch->status, ['canceled', 'stopping']) && ! empty($batch->data['aleg'])) {
                $response = $this->plivo->client()->delete('Call/'.rawurlencode($batch->data['aleg']).'/');
                if (! $response->successful() && $response->status() !== 404) {
                    $batch->update(['status' => 'stopping']);
                    abort(503, 'Waiting for the provider to confirm call termination.');
                }
            }
        }
    }

    public function stop($batch): void
    {
        $batch = DB::transaction(function () use ($batch) {
            $row = $this->records->getModel()->lockForUpdate()->findOrFail($batch->id);
            $row->update(['status' => 'stopping']);

            return $row;
        });
        if (! empty($batch->data['aleg'])) {
            $response = $this->plivo->client()->delete('Call/'.rawurlencode($batch->data['aleg']).'/');
            abort_unless($response->successful() || $response->status() === 404, 422, 'The stop request was not confirmed. Hang up your phone before starting another round.');
        }
        $batch->fresh()->update(['status' => 'canceled']);
        $this->messages->getModel()->where('data->batch_id', $batch->id)->whereIn('status', ['ringing', 'in-progress'])->update(['status' => 'canceled']);
    }
}
