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
use Webkul\Workspace\Notifications\Notifier;
use Webkul\Workspace\Platform\CallOutcomes;
use Webkul\Workspace\Platform\Suppression;
use Webkul\Workspace\Repositories\CommunicationRepository;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Services\Connections;
use Webkul\Workspace\Services\ParallelDialer;
use Webkul\Workspace\Services\Plivo;
use Webkul\Workspace\Services\TextAutomations;
use Webkul\Workspace\Services\Twilio;

class TelephonyController extends Controller
{
    public function __construct(protected CommunicationRepository $messages, protected Connections $settings) {}

    protected function api()
    {
        $credentials = $this->settings->settings('plivo');
        abort_unless(! empty($credentials['auth_id']) && ! empty($credentials['auth_token']) && $this->callerId(), 422, 'Connect Plivo and pick a phone number in Settings → Phone numbers first.');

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
        app(Suppression::class)->ensureAllowed('phone', $data['to_number']);
        if ($existing = $this->messages->getModel()->newQuery()->where('request_key', $data['request_key'])->first()) {
            abort_unless($existing->organization_id === $organization->id && $existing->user_id === $this->currentUser()->id, 404);

            return response()->json(['message' => 'This request has already been submitted.', 'id' => $existing->id]);
        }
        // A workspace that connected its own Twilio texts through it (Settings → Texting); calls stay on Plivo.
        if ($data['kind'] === 'sms' && app(Twilio::class)->sends()) {
            return $this->sendWithTwilio($organization, $data);
        }
        $api = $this->api();
        $callerId = $this->callerId();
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
            'request_key' => $data['request_key'], 'from_number' => $callerId, 'to_number' => $data['to_number'],
            'body' => $data['kind'] === 'sms' ? $data['body'] : '', 'status' => 'submitting',
            'data' => ['agent_number' => $data['agent_number'] ?? null, 'voice_agent_id' => $agent?->id, 'record' => request()->boolean('record')],
        ]);
        try {
            if ($data['kind'] === 'sms') {
                $response = $api->post('Message/', ['src' => $callerId, 'dst' => $data['to_number'], 'text' => $data['body'], 'url' => $this->callback($message->id, 'status'), 'method' => 'POST']);
                $remote = $response->json('message_uuid.0');
            } else {
                $response = $api->post('Call/', ['from' => $callerId, 'to' => $agent ? $data['to_number'] : $data['agent_number'], 'answer_url' => $this->callback($message->id, 'bridge'), 'answer_method' => 'POST', 'hangup_url' => $this->callback($message->id, 'status'), 'hangup_method' => 'POST']);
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

    protected function sendWithTwilio($organization, array $data)
    {
        $twilio = app(Twilio::class);
        $message = $this->messages->create([
            'kind' => 'sms', 'organization_id' => $organization->id, 'user_id' => $this->currentUser()->id, 'request_key' => $data['request_key'],
            'from_number' => $twilio->settings()['from_number'], 'to_number' => $data['to_number'], 'body' => $data['body'], 'status' => 'submitting', 'data' => ['provider' => 'twilio'],
        ]);
        try {
            $response = $twilio->send($data['to_number'], $data['body'], $twilio->statusUrl($message->id));
        } catch (\Throwable $exception) {
            $message->update(['status' => 'unconfirmed']);
            report($exception);

            return response()->json(['message' => 'Twilio did not confirm the text. Check your Twilio message log before retrying, to avoid sending it twice.'], 422);
        }
        if (! $response->successful()) {
            $code = (int) $response->json('code');
            $message->update(['status' => 'failed', 'data' => ['provider' => 'twilio', 'error_code' => $code, 'error' => TwilioWebhookController::explain($code)]]);

            return response()->json(['message' => (string) ($response->json('message') ?: 'Twilio rejected the text.')], 422);
        }
        $message->update(['remote_id' => (string) $response->json('sid'), 'status' => (string) ($response->json('status') ?: 'queued')]);

        return response()->json(['message' => 'Text sent through Twilio.', 'id' => $message->id]);
    }

    /** The rep's own phone, remembered so click-to-call doesn't ask every time. */
    public static function agentNumber(?int $userId): ?string
    {
        return $userId ? app(Plivo::class)->preferences($userId)['my_number'] : null;
    }

    protected function rememberAgentNumber(string $number): void
    {
        app(Plivo::class)->savePreferences($this->currentUser()->id, ['my_number' => $number]);
    }

    /** The number leads see: the rep's chosen caller ID, else the workspace number. */
    protected function callerId(?int $userId = null): ?string
    {
        $userId ??= auth()->guard('user')->id();

        return $userId ? app(Plivo::class)->preferences($userId)['caller_id'] : ($this->settings->settings('plivo')['from_number'] ?? null);
    }

    /**
     * Answer URL for calls placed from the browser phone: dial the lead from the
     * rep's caller ID, optionally recording, and log it on the lead's timeline.
     */
    public function browser()
    {
        $plivo = app(Plivo::class);
        $userId = $plivo->userForEndpoint((string) request('From'));
        abort_unless($userId, 403);
        if ($batchId = request('X-PH-Batch')) {
            abort_unless(ctype_digit((string) $batchId), 422);

            return $this->xml(app(ParallelDialer::class)->answer((int) $batchId, $userId));
        }
        $digits = preg_replace('/\D/', '', (string) (request('X-PH-Dest') ?: preg_replace('/@.*/', '', (string) request('To'))));
        $to = '+'.$digits;
        abort_unless(preg_match('/^\+[1-9][0-9]{7,14}$/', $to), 422);
        app(Suppression::class)->ensureAllowed('phone', $to);
        $remote = (string) request('CallUUID');
        abort_unless(preg_match('/^[A-Za-z0-9_-]{10,100}$/', $remote), 422);
        $preferences = $plivo->preferences($userId);
        abort_unless(! empty($preferences['caller_id']), 422);

        $message = $this->messages->getModel()->newQuery()->where('request_key', 'browser:'.$remote)->first();
        if (! $message) {
            $organizationId = $this->organizationForNumber($to, $userId, (int) request('X-PH-Lead'));
            $message = $this->messages->create([
                'request_key' => 'browser:'.$remote, 'remote_id' => $remote, 'kind' => 'call', 'direction' => 'outgoing', 'status' => 'in-progress',
                'organization_id' => $organizationId, 'user_id' => $userId, 'from_number' => $preferences['caller_id'], 'to_number' => $to, 'body' => '',
                'data' => ['record' => $preferences['record'], 'via' => 'browser'],
            ]);
        }

        $record = '';
        if ($message->data['record'] ?? false) {
            $record = '<Record recordSession="true" startOnDialAnswer="true" redirect="false" maxLength="3600" callbackUrl="'.$this->escape($this->callback($message->id, 'recording')).'" transcriptionType="auto" transcriptionUrl="'.$this->escape($this->callback($message->id, 'transcript')).'" />';
        }

        return $this->xml($record.'<Dial callerId="'.$this->escape($message->from_number).'" timeout="45" action="'.$this->escape($this->callback($message->id, 'dialed')).'" method="POST"><Number>'.$this->escape($to).'</Number></Dial>');
    }

    /** The lead a dialed number belongs to: the one the call was started from, else a contact with that number. */
    protected function organizationForNumber(string $number, int $userId, int $hint = 0): int
    {
        $organizations = app(OrganizationRepository::class)->getModel()->newQuery();
        if ($hint && (clone $organizations)->whereKey($hint)->exists()) {
            return $hint;
        }
        $people = app(PersonRepository::class)->getModel()->newQuery()->where('contact_numbers', 'like', '%"'.addcslashes($number, '%_\\').'"%')->whereNotNull('organization_id')->limit(10)->get();
        if ($people->pluck('organization_id')->unique()->count() === 1) {
            return (int) $people->first()->organization_id;
        }

        return (int) $organizations->firstOrCreate(['name' => 'Call to '.$number], ['user_id' => $userId])->id;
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
        if ($event === 'dialed' || $event === 'missed') {
            $status = ['completed' => 'completed', 'busy' => 'busy', 'failed' => 'failed', 'timeout' => 'no-answer', 'no-answer' => 'no-answer', 'cancel' => 'canceled'][request('DialStatus')] ?? null;
            if ($status) {
                $message->update(['status' => $event === 'missed' && $status !== 'completed' ? 'missed' : $status, 'data' => array_merge($message->data ?? [], ['duration_seconds' => (int) request('DialBLegDuration', request('DialALegDuration', 0))])]);
                CallOutcomes::fromStatus($message->refresh());
                // Missed-call text-back, if the workspace switched it on (Settings → Texting). Never blocks the call flow.
                if ($event === 'missed' && $status !== 'completed') {
                    rescue(fn () => app(TextAutomations::class)->missedCall($message), report: true);
                }
            }

            // Nobody picked up an inbound call: take a voicemail.
            return $event === 'missed' && $status !== 'completed' ? $this->voicemail($message) : $this->xml('');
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
                CallOutcomes::fromStatus($message->refresh());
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
        $plivo = app(Plivo::class);
        $to = (string) request('To');
        abort_unless(preg_match('/^\+?[1-9][0-9]{7,14}$/', $to), 403);
        $to = '+'.ltrim($to, '+');
        abort_unless($plivo->acceptsInbound($to), 403);
        $settings = $this->settings->settings('plivo');
        $from = '+'.ltrim((string) request('From'), '+');
        abort_unless(preg_match('/^\+[1-9][0-9]{7,14}$/', $from), 422);
        $isSms = request()->filled('MessageUUID');
        $remote = (string) request($isSms ? 'MessageUUID' : 'CallUUID');
        abort_unless(preg_match('/^[A-Za-z0-9_-]{10,100}$/', $remote), 422);
        $key = 'inbound:'.$remote;
        $message = $this->messages->getModel()->newQuery()->where('request_key', $key)->first();
        if (! $message) {
            $repId = $plivo->userForNumber($to);
            $people = app(PersonRepository::class)->getModel()->newQuery()->where('contact_numbers', 'like', '%"'.addcslashes($from, '%_\\').'"%')->whereNotNull('organization_id')->limit(10)->get();
            $person = $people->pluck('organization_id')->unique()->count() === 1 ? $people->first() : null;
            $ownerId = $repId ?: UserProxy::modelClass()::query()->where('status', 1)->whereHas('role', fn ($query) => $query->where('permission_type', 'all'))->orderBy('id')->firstOrFail()->id;
            if (! $person) {
                $file = function () use ($from, $ownerId) {
                    $organization = app(OrganizationRepository::class)->getModel()->newQuery()->firstOrCreate(['name' => 'Inbound '.$from], ['user_id' => $ownerId]);

                    return app(PersonRepository::class)->create(['entity_type' => 'persons', 'name' => $from, 'organization_id' => $organization->id, 'user_id' => $ownerId, 'emails' => [], 'contact_numbers' => [['value' => $from, 'label' => 'work']]]);
                };
                // A call from the team's own phone (testing the line, calling in from a cell) is not news: no "New lead" alert.
                $person = in_array($from, $plivo->teamNumbers(), true) ? Notifier::muted($file) : $file();
            }
            $agentId = $repId ? null : ($settings['voice_agent_id'] ?? null);
            if ($agentId && (! app(RecordRepository::class)->getModel()->newQuery()->where('kind', 'voice_agent')->where('status', 'active')->whereKey($agentId)->exists() || ! app(Mistral::class)->configured())) {
                $agentId = null;
            }
            $message = $this->messages->create(['request_key' => $key, 'remote_id' => $remote, 'organization_id' => $person->organization_id, 'user_id' => $repId ?: ($person->user_id ?? $ownerId), 'kind' => $isSms ? 'sms' : 'call', 'direction' => 'incoming', 'status' => $isSms ? 'received' : 'ringing', 'from_number' => $from, 'to_number' => $to, 'body' => $isSms ? mb_substr((string) request('Text'), 0, 1600) : '', 'data' => ['voice_agent_id' => $agentId, 'rep_id' => $repId]]);
        }
        if ($isSms) {
            return response('OK');
        }
        if ($message->data['voice_agent_id'] ?? null) {
            return $this->agentReply($message);
        }

        // Ring the rep who owns this number in the browser (and on their own phone
        // if they call from it), everyone's browser phone for a shared number, or
        // the forwarding number. Unanswered calls go to voicemail.
        $repId = $message->data['rep_id'] ?? null;
        $targets = array_map(fn ($username) => '<User>sip:'.$this->escape($username).'@phone.plivo.com</User>', $plivo->endpointUsernames($repId));
        $preferences = $repId ? $plivo->preferences($repId) : null;
        if ($preferences && $preferences['mode'] === 'bridge' && ! empty($preferences['my_number'])) {
            $targets[] = '<Number>'.$this->escape($preferences['my_number']).'</Number>';
        }
        if (! $targets && ! empty($settings['forward_number'])) {
            $targets[] = '<Number>'.$this->escape($settings['forward_number']).'</Number>';
        }
        if (! $targets) {
            return $this->voicemail($message);
        }
        $record = '';
        if ($preferences['record'] ?? false) {
            $record = '<Record recordSession="true" startOnDialAnswer="true" redirect="false" maxLength="3600" callbackUrl="'.$this->escape($this->callback($message->id, 'recording')).'" transcriptionType="auto" transcriptionUrl="'.$this->escape($this->callback($message->id, 'transcript')).'" />';
        }

        return $this->xml($record.'<Dial callerId="'.$this->escape($message->from_number).'" timeout="25" action="'.$this->escape($this->callback($message->id, 'missed')).'" method="POST" sipHeaders="Lead='.(int) $message->organization_id.'">'.implode('', $targets).'</Dial>');
    }

    protected function voicemail($message)
    {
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
