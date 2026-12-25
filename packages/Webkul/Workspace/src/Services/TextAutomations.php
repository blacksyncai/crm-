<?php

namespace Webkul\Workspace\Services;

use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Platform\ContactIdentity;

/**
 * Saved texts and the one automatic text: a reply when a call is missed. Both go out on the
 * workspace's own Twilio number. The automatic text is off until the workspace turns it on.
 */
class TextAutomations
{
    public const MISSED_DEFAULT = 'Hi, this is {business}. Sorry we missed your call! How can we help? Reply here and we will get right back to you. Reply STOP to opt out.';

    public function __construct(protected Connections $connections, protected Twilio $twilio) {}

    /** @return array{missed_on: bool, missed_text: string} */
    public function settings(): array
    {
        $s = $this->connections->settings('texting');

        return ['missed_on' => ($s['missed_on'] ?? '0') === '1', 'missed_text' => (string) ($s['missed_text'] ?? self::MISSED_DEFAULT)];
    }

    public function save(bool $on, string $text): void
    {
        $this->connections->saveSettings('texting', ['missed_on' => $on ? '1' : '0', 'missed_text' => mb_substr(trim($text) ?: self::MISSED_DEFAULT, 0, 480)]);
    }

    /** @return array<int, object{id: int, title: string, body: string}> */
    public function templates(): array
    {
        return DB::table('workspace_records')->where('kind', 'sms_template')->orderBy('title')->get(['id', 'title', 'data'])
            ->map(fn ($t) => (object) ['id' => $t->id, 'title' => $t->title, 'body' => (string) (json_decode((string) $t->data, true)['body'] ?? '')])->all();
    }

    public function business(): string
    {
        return (string) (DB::table('workspace_records')->where('kind', 'onboarding')->orderByDesc('status')->orderBy('id')->value('title') ?: config('app.name'));
    }

    /** Fill {first_name}, {name}, {company}, {my_name}, {business}; unknown fields are left blank, never guessed. */
    public function fill(string $body, array $values): string
    {
        $values += ['business' => $this->business()];
        $out = preg_replace_callback('/\{(first_name|name|company|my_name|my_first_name|business)\}/', fn ($m) => (string) ($values[$m[1]] ?? ''), $body);

        return trim(preg_replace('/ {2,}/', ' ', preg_replace('/\s+([,.!?])/', '$1', $out)));
    }

    /**
     * A caller we did not pick up for gets one text back, at most once every 12 hours, only from the
     * workspace's own Twilio number, never to a do-not-contact number or the team's own phones.
     */
    public function missedCall(object $call): bool
    {
        $settings = $this->settings();
        $to = ContactIdentity::phone((string) $call->from_number);
        if (! $settings['missed_on'] || ! $this->twilio->sends() || ! $to || ($call->direction ?? null) !== 'incoming') {
            return false;
        }
        if (DB::table('workspace_suppressions')->where('kind', 'phone')->where('value', $to)->exists()) {
            return false;
        }
        if (in_array($to, app(Plivo::class)->teamNumbers(), true)) {
            return false;
        }
        $recent = DB::table('workspace_communications')->where('kind', 'sms')->where('to_number', $to)->where('created_at', '>=', now()->subHours(12))->exists();
        if ($recent) {
            return false;
        }
        $body = $this->fill($settings['missed_text'], []);
        $id = DB::table('workspace_communications')->insertGetId(['organization_id' => $call->organization_id, 'user_id' => $call->user_id, 'kind' => 'sms', 'direction' => 'outgoing',
            'status' => 'submitting', 'request_key' => 'missed:'.$call->id, 'from_number' => $this->twilio->settings()['from_number'], 'to_number' => $to, 'body' => $body,
            'data' => json_encode(['provider' => 'twilio', 'automation' => 'missed_call', 'call_id' => $call->id]), 'created_at' => now(), 'updated_at' => now()]);
        try {
            $response = $this->twilio->send($to, $body, $this->twilio->statusUrl($id));
            DB::table('workspace_communications')->where('id', $id)->update($response->successful()
                ? ['remote_id' => (string) $response->json('sid'), 'status' => (string) ($response->json('status') ?: 'queued'), 'updated_at' => now()]
                : ['status' => 'failed', 'updated_at' => now()]);

            return $response->successful();
        } catch (\Throwable $e) {
            report($e);
            DB::table('workspace_communications')->where('id', $id)->update(['status' => 'unconfirmed', 'updated_at' => now()]);

            return false;
        }
    }
}
