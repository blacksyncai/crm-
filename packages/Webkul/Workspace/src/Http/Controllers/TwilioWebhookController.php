<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Platform\ContactIdentity;
use Webkul\Workspace\Repositories\CommunicationRepository;
use Webkul\Workspace\Services\Twilio;

/**
 * Texts and delivery receipts from the workspace's own Twilio account. Every request must carry
 * Twilio's signature for this exact URL, made with this workspace's Auth Token.
 */
class TwilioWebhookController extends Controller
{
    public const STOP_WORDS = ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'REVOKE', 'OPTOUT'];

    public const START_WORDS = ['START', 'UNSTOP', 'YES', 'OPTIN'];

    public function __construct(protected CommunicationRepository $messages, protected Twilio $twilio) {}

    public function inbound()
    {
        abort_unless($this->twilio->validSignature($this->twilio->inboundUrl(), request()->post(), request()->header('X-Twilio-Signature')), 403);
        $from = ContactIdentity::phone((string) request('From'));
        $to = ContactIdentity::phone((string) request('To'));
        $sid = (string) request('MessageSid');
        abort_unless($from && $to && preg_match('/^(SM|MM)[a-f0-9]{32}$/', $sid), 422);
        $body = mb_substr((string) request('Body'), 0, 1600);
        $key = 'inbound:'.$sid;
        if (! $this->messages->getModel()->newQuery()->where('request_key', $key)->exists()) {
            $person = $this->person($from);
            $this->messages->create(['request_key' => $key, 'remote_id' => $sid, 'organization_id' => $person->organization_id, 'user_id' => $person->user_id, 'kind' => 'sms',
                'direction' => 'incoming', 'status' => 'received', 'from_number' => $from, 'to_number' => $to, 'body' => $body, 'data' => ['provider' => 'twilio', 'media' => (int) request('NumMedia', 0)]]);
            $this->optOut($from, $body);
        }

        // Twilio's own opt-out handling answers STOP and HELP; the CRM only records them.
        return response('<?xml version="1.0" encoding="UTF-8"?><Response></Response>', 200, ['Content-Type' => 'text/xml']);
    }

    public function status(int $id)
    {
        abort_unless($this->twilio->validSignature($this->twilio->statusUrl($id), request()->post(), request()->header('X-Twilio-Signature')), 403);
        $message = $this->messages->findOrFail($id);
        $status = (string) request('MessageStatus');
        if (in_array($status, ['queued', 'sending', 'sent', 'delivered', 'undelivered', 'failed', 'read'], true)) {
            $data = (array) ($message->data ?? []);
            if (request()->filled('ErrorCode')) {
                $data['error_code'] = (int) request('ErrorCode');
                $data['error'] = self::explain((int) request('ErrorCode'));
            }
            $message->update(['status' => $status, 'data' => $data]);
        }

        return response('', 204);
    }

    /** The Twilio errors people actually hit, in plain words. */
    public static function explain(int $code): string
    {
        return [
            30007 => 'Carrier filtered this text as spam. Register A2P (Settings → Texting) and avoid link shorteners.',
            30034 => 'Blocked: this number is not yet registered for A2P texting. Finish registration in Settings → Texting.',
            30005 => 'The number does not exist or is not reachable.',
            30006 => 'This is a landline or cannot receive texts.',
            30003 => 'The phone is off or out of service.',
            21610 => 'This person replied STOP, so Twilio will not deliver texts to them.',
            30032 => 'Toll-free number not verified yet.',
        ][$code] ?? 'Twilio could not deliver this text (error '.$code.').';
    }

    protected function optOut(string $phone, string $body): void
    {
        $word = strtoupper(trim(preg_replace('/[^A-Za-z]/', '', $body)));
        if (in_array($word, self::STOP_WORDS, true)) {
            DB::table('workspace_suppressions')->insertOrIgnore(['account_key' => 'crm', 'kind' => 'phone', 'value' => $phone, 'reason' => 'Replied '.$word.' by text', 'created_at' => now()]);
        } elseif (in_array($word, self::START_WORDS, true)) {
            // Only lift a block that came from a text reply; a do-not-contact set by the team stays.
            DB::table('workspace_suppressions')->where('account_key', 'crm')->where('kind', 'phone')->where('value', $phone)->where('reason', 'like', 'Replied % by text')->delete();
        }
    }

    protected function person(string $from)
    {
        $people = app(PersonRepository::class)->getModel()->newQuery()->where('contact_numbers', 'like', '%"'.addcslashes($from, '%_\\').'"%')->whereNotNull('organization_id')->limit(10)->get();
        if ($people->pluck('organization_id')->unique()->count() === 1) {
            return $people->first();
        }
        $ownerId = UserProxy::modelClass()::query()->where('status', 1)->whereHas('role', fn ($q) => $q->where('permission_type', 'all'))->orderBy('id')->firstOrFail()->id;
        $organization = app(OrganizationRepository::class)->getModel()->newQuery()->firstOrCreate(['name' => 'Inbound '.$from], ['user_id' => $ownerId]);

        return app(PersonRepository::class)->create(['entity_type' => 'persons', 'name' => $from, 'organization_id' => $organization->id, 'user_id' => $ownerId, 'emails' => [], 'contact_numbers' => [['value' => $from, 'label' => 'work']]]);
    }
}
