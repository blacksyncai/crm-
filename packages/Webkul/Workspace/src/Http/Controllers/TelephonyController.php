<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Ai\Mistral;
use Webkul\Workspace\Jobs\AnalyzeCall;
use Webkul\Workspace\Repositories\CommunicationRepository;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Services\Connections;

class TelephonyController extends Controller
{
    public function __construct(protected CommunicationRepository $messages, protected Connections $settings) {}

    protected function api()
    {
        $credentials = $this->settings->settings('plivo');
        abort_unless(! empty($credentials['auth_id']) && ! empty($credentials['auth_token']) && ! empty($credentials['from_number']), 422, 'Connect Plivo and a phone number in Connections first.');

        return Http::baseUrl('https://api.plivo.com/v1/Account/'.$credentials['auth_id'].'/')->withBasicAuth($credentials['auth_id'], $credentials['auth_token'])->acceptJson()->timeout(25);
    }

    public function send(int $id)
    {
        $organization = app(PlatformController::class)->organization($id);
        $data = request()->validate([
            'kind' => 'required|in:call,sms', 'to_number' => ['required', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'agent_number' => ['nullable', 'regex:/^\+[1-9][0-9]{7,14}$/'], 'body' => 'required_if:kind,sms|nullable|string|max:1600',
            'voice_agent_id' => 'nullable|integer', 'record' => 'nullable|boolean', 'request_key' => 'required|uuid',
        ]);
        if ($existing = $this->messages->getModel()->newQuery()->where('request_key', $data['request_key'])->first()) {
            abort_unless($existing->organization_id === $organization->id && $existing->user_id === $this->currentUser()->id, 404);

            return response()->json(['message' => 'This request has already been submitted.', 'id' => $existing->id]);
        }
        $credentials = $this->settings->settings('plivo');
        $api = $this->api();
        $agent = null;
        if ($data['kind'] === 'call') {
            if (! empty($data['voice_agent_id'])) {
                $agent = app(RecordRepository::class)->getModel()->newQuery()->where('kind', 'voice_agent')->where('status', 'active')->findOrFail($data['voice_agent_id']);
                abort_unless(app(Mistral::class)->configured(), 422, 'Connect the AI provider before calling with a voice agent.');
            } else {
                abort_unless(! empty($data['agent_number']), 422, 'Enter the phone number you want Plivo to ring first.');
            }
        }
        $message = $this->messages->create([
            'kind' => $data['kind'], 'organization_id' => $organization->id, 'user_id' => $this->currentUser()->id,
            'request_key' => $data['request_key'], 'from_number' => $credentials['from_number'], 'to_number' => $data['to_number'],
            'body' => $data['kind'] === 'sms' ? $data['body'] : '', 'status' => 'submitting',
            'data' => ['agent_number' => $data['agent_number'] ?? null, 'voice_agent_id' => $agent?->id, 'record' => request()->boolean('record')],
        ]);
        try {
            if ($data['kind'] === 'sms') {
                $response = $api->post('Message/', ['src' => $credentials['from_number'], 'dst' => $data['to_number'], 'text' => $data['body'], 'url' => $this->callback($message->id, 'status'), 'method' => 'POST']);
                $remote = $response->json('message_uuid.0');
            } else {
                $response = $api->post('Call/', ['from' => $credentials['from_number'], 'to' => $agent ? $data['to_number'] : $data['agent_number'], 'answer_url' => $this->callback($message->id, 'bridge'), 'answer_method' => 'POST', 'hangup_url' => $this->callback($message->id, 'status'), 'hangup_method' => 'POST']);
                $remote = $response->json('request_uuid');
            }
            if (! $response->successful()) {
                $message->update(['status' => 'failed']);

                return response()->json(['message' => 'Plivo rejected the request. Check the configured number and account permissions.'], 422);
            }
            $message->update(['remote_id' => $remote, 'status' => 'queued']);
            if (! $agent && ! empty($data['agent_number'])) {
                $this->rememberAgentNumber($data['agent_number']);
            }
        } catch (\Throwable $exception) {
            $message->update(['status' => 'unconfirmed']);
            report($exception);

            return response()->json(['message' => 'Plivo did not confirm the request. Check your Plivo log before retrying to avoid a duplicate call or message.'], 422);
        }

        return response()->json(['message' => $data['kind'] === 'sms' ? 'Message submitted to Plivo.' : ($agent ? 'Voice-agent call submitted.' : 'Calling your phone first. Answer to connect to the contact.'), 'id' => $message->id]);
    }

    /** The rep's own phone, remembered so click-to-call doesn't ask every time. */
    public static function agentNumber(int $userId): ?string
    {
        return app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'settings')->where('provider', 'agent_phone')->where('user_id', $userId)->first()?->credentials['number'] ?? null;
    }

    protected function rememberAgentNumber(string $number): void
    {
        $setting = app(ConnectionRepository::class)->getModel()->newQuery()->firstOrNew(['kind' => 'settings', 'provider' => 'agent_phone', 'user_id' => $this->currentUser()->id, 'address' => '']);
        $setting->credentials = ['number' => $number];
        $setting->save();
    }

    protected function callback(int $id, string $event, array $extra = []): string
    {
        return URL::temporarySignedRoute('workspace.telephony.callback', now()->addDay(), ['id' => $id, 'event' => $event] + $extra);
    }

    protected function xml(string $body)
    {
        return response('<?xml version="1.0" encoding="UTF-8"?><Response>'.$body.'</Response>')->header('Content-Type', 'application/xml');
    }

    protected function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    public function callbackEvent(int $id, string $event)
    {
        $message = $this->messages->findOrFail($id);
        if ($event === 'bridge') {
            if ($message->data['voice_agent_id'] ?? null) {
                return $this->agentReply($message);
            }
            $record = '';
            $attributes = ' callerId="'.$this->escape($message->from_number).'" timeout="30"';
            if ($message->data['record'] ?? false) {
                $record = '<Record recordSession="true" startOnDialAnswer="true" maxLength="3600" playBeep="true" callbackUrl="'.$this->escape($this->callback($id, 'recording')).'" transcriptionType="auto" transcriptionUrl="'.$this->escape($this->callback($id, 'transcript')).'" />';
                $attributes .= ' confirmSound="'.$this->escape($this->callback($id, 'notice')).'" confirmKey="1"';
            }

            return $this->xml($record.'<Speak>Connecting your BlackSync call.</Speak><Dial'.$attributes.'><Number>'.$this->escape($message->to_number).'</Number></Dial>');
        }
        if ($event === 'notice') {
            return $this->xml('<Speak>This call will be recorded and transcribed. Press 1 to accept and connect.</Speak>');
        }
        if ($event === 'agent') {
            return $this->agentReply($message);
        }
        if ($event === 'recording') {
            $url = (string) request('RecordUrl');
            if (filter_var($url, FILTER_VALIDATE_URL) && parse_url($url, PHP_URL_SCHEME) === 'https') {
                $host = strtolower((string) parse_url($url, PHP_URL_HOST));
                if ($host === 'media.plivo.com' || str_ends_with($host, '.plivo.com')) {
                    $message->update(['data' => array_merge($message->data ?? [], ['recording_url' => $url, 'duration_seconds' => (int) request('RecordingDuration')])]);
                }
            }
        } elseif ($event === 'transcript') {
            $text = mb_substr((string) request('transcription'), 0, 100000);
            if ($text !== '') {
                $message->update(['body' => $text]);
                AnalyzeCall::dispatch($message->id)->afterCommit();
            }
        } elseif ($event === 'status') {
            $status = request('CallStatus', request('Status', request('MessageStatus')));
            if (in_array($status, ['queued', 'ringing', 'in-progress', 'completed', 'failed', 'busy', 'no-answer', 'delivered', 'undelivered', 'sent'])) {
                $message->update(['status' => $status]);
                if ($status === 'completed' && $message->body) {
                    AnalyzeCall::dispatch($message->id)->afterCommit();
                }
            }
        } else {
            abort(404);
        }

        return response('OK');
    }

    protected function agentReply($message)
    {
        $agent = app(RecordRepository::class)->getModel()->newQuery()->where('kind', 'voice_agent')->findOrFail($message->data['voice_agent_id'] ?? 0);
        $turn = (int) request('turn', 0);

        return DB::transaction(function () use ($message, $agent, $turn) {
            $current = $this->messages->getModel()->newQuery()->lockForUpdate()->findOrFail($message->id);
            $state = $current->data ?? [];
            if (isset($state['responses'][$turn])) {
                return $this->xml($state['responses'][$turn]);
            }
            $dialog = $state['dialog'] ?? [];
            $speech = mb_substr((string) request('Speech'), 0, 4000);
            $end = $turn >= 12;
            if ($speech !== '') {
                $dialog[] = ['role' => 'user', 'content' => $speech];
                $reply = app(Mistral::class)->json(array_merge([['role' => 'system', 'content' => 'You are a BlackSync AI phone assistant. Identify yourself as AI. Respect requests to end the call. Do not claim to perform actions outside this conversation. Return JSON with reply (short spoken text) and end (boolean). Business instructions: '.($agent->data['body'] ?? '')]], $dialog), ['max_tokens' => 250]);
                $text = mb_substr((string) ($reply['reply'] ?? 'Thank you for your time. Goodbye.'), 0, 1200);
                $end = $end || ($reply['end'] ?? false);
            } else {
                $text = $turn === 0 ? ($agent->data['greeting'] ?? 'Hello, I am BlackSync’s AI assistant. How can I help?') : 'Thank you for your time. Goodbye.';
                $end = $turn > 0;
            }
            $dialog[] = ['role' => 'assistant', 'content' => $text];
            $xml = $end ? '<Speak>'.$this->escape($text).'</Speak><Hangup />' : '<GetInput inputType="speech" action="'.$this->escape($this->callback($message->id, 'agent', ['turn' => $turn + 1])).'" method="POST" executionTimeout="15"><Speak>'.$this->escape($text).'</Speak></GetInput><Speak>Goodbye.</Speak><Hangup />';
            $state['dialog'] = $dialog;
            $state['responses'][$turn] = $xml;
            $current->update(['data' => $state, 'body' => collect($dialog)->map(fn ($line) => ($line['role'] === 'user' ? 'Contact' : 'AI').': '.$line['content'])->implode("\n")]);
            if ($end) {
                AnalyzeCall::dispatch($current->id)->afterCommit();
            }

            return $this->xml($xml);
        });
    }

    public function incoming()
    {
        $settings = $this->settings->settings('plivo');
        abort_unless(! empty($settings['from_number']) && request('To') === $settings['from_number'], 403);
        $from = (string) request('From');
        abort_unless(preg_match('/^\+[1-9][0-9]{7,14}$/', $from), 422);
        $isSms = request()->filled('MessageUUID');
        $remote = (string) request($isSms ? 'MessageUUID' : 'CallUUID');
        abort_unless(preg_match('/^[A-Za-z0-9_-]{10,100}$/', $remote), 422);
        $key = 'inbound:'.$remote;
        $message = $this->messages->getModel()->newQuery()->where('request_key', $key)->first();
        if (! $message) {
            $people = app(PersonRepository::class)->getModel()->newQuery()->where('contact_numbers', 'like', '%"'.addcslashes($from, '%_\\').'"%')->whereNotNull('organization_id')->limit(10)->get();
            $person = $people->pluck('organization_id')->unique()->count() === 1 ? $people->first() : null;
            $owner = UserProxy::modelClass()::query()->where('status', 1)->whereHas('role', fn ($query) => $query->where('permission_type', 'all'))->orderBy('id')->firstOrFail();
            if (! $person) {
                $organization = app(OrganizationRepository::class)->getModel()->newQuery()->firstOrCreate(['name' => 'Inbound '.$from], ['user_id' => $owner->id]);
                $person = app(PersonRepository::class)->create(['entity_type' => 'persons', 'name' => $from, 'organization_id' => $organization->id, 'user_id' => $owner->id, 'emails' => [], 'contact_numbers' => [['value' => $from, 'label' => 'work']]]);
            }
            $agentId = $settings['voice_agent_id'] ?? null;
            if ($agentId && (! app(RecordRepository::class)->getModel()->newQuery()->where('kind', 'voice_agent')->where('status', 'active')->whereKey($agentId)->exists() || ! app(Mistral::class)->configured())) {
                $agentId = null;
            }
            $message = $this->messages->create(['request_key' => $key, 'remote_id' => $remote, 'organization_id' => $person->organization_id, 'user_id' => $person->user_id ?? $owner->id, 'kind' => $isSms ? 'sms' : 'call', 'direction' => 'incoming', 'status' => $isSms ? 'received' : 'in-progress', 'from_number' => $from, 'to_number' => $settings['from_number'], 'body' => $isSms ? mb_substr((string) request('Text'), 0, 1600) : '', 'data' => ['voice_agent_id' => $agentId]]);
        }
        if ($isSms) {
            return response('OK');
        }
        if ($message->data['voice_agent_id'] ?? null) {
            return $this->agentReply($message);
        }
        if (! empty($settings['forward_number'])) {
            return $this->xml('<Dial><Number>'.$this->escape($settings['forward_number']).'</Number></Dial>');
        }

        return $this->xml('<Speak>Thank you for calling BlackSync. Please leave a message after the tone. Your message will be recorded and transcribed.</Speak><Record maxLength="180" playBeep="true" transcriptionType="auto" transcriptionUrl="'.$this->escape($this->callback($message->id, 'transcript')).'" callbackUrl="'.$this->escape($this->callback($message->id, 'recording')).'" /><Speak>Thank you. Goodbye.</Speak>');
    }

    public function transcript(int $id)
    {
        $message = $this->messages->findOrFail($id);
        app(PlatformController::class)->organization($message->organization_id);
        $data = request()->validate(['transcript' => 'required|string|max:100000']);
        $message->update(['body' => $data['transcript']]);
        AnalyzeCall::dispatch($id)->afterCommit();

        return response()->json(['message' => 'Transcript saved; AI analysis queued.']);
    }
}
