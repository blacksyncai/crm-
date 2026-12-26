<?php

namespace Webkul\Workspace\Sync\Providers;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Webkul\Workspace\Sync\Provider;

/**
 * Close (close.com) through its REST API, authenticated with an API key.
 */
class CloseProvider extends Provider
{
    public static function key(): string
    {
        return 'close';
    }

    public static function label(): string
    {
        return 'Close';
    }

    public static function fields(): array
    {
        return ['api_key' => 'workspace::app.integrations.fields.api-key'];
    }

    protected function http(): PendingRequest
    {
        if (isset($this->credentials['nango'])) {
            $token = app(\Webkul\Workspace\Platform\Nango::class)->token($this->credentials['nango']);

            return $this->client('https://api.close.com/api/v1/')->withoutRedirecting()->withToken($token);
        }

        return $this->client('https://api.close.com/api/v1/')
            ->withBasicAuth((string) ($this->credentials['api_key'] ?? ''), '');
    }

    public function test(): string
    {
        $me = $this->get('me/');

        return $me['organizations'][0]['name'] ?? trim(($me['first_name'] ?? '').' '.($me['last_name'] ?? '')) ?: 'Close';
    }

    public function users(): iterable
    {
        foreach ($this->paginate('user/') as $user) {
            yield [
                'id' => $user['id'],
                'email' => $user['email'] ?? null,
                'name' => trim(($user['first_name'] ?? '').' '.($user['last_name'] ?? '')),
            ];
        }
    }

    public function companies(?CarbonInterface $since = null): iterable
    {
        $query = [
            '_fields' => 'id,display_name,name,status_label,description,url,addresses,date_created,date_updated,created_by',
        ];

        if ($since) {
            $query['query'] = 'updated > "'.$since->copy()->utc()->format('Y-m-d\TH:i:s').'"';
        }

        foreach ($this->paginate('lead/', $query) as $lead) {
            $address = $lead['addresses'][0] ?? [];

            yield [
                'id' => $lead['id'],
                'name' => $lead['display_name'] ?? $lead['name'] ?? null,
                'status' => $lead['status_label'] ?? null,
                'owner' => null,
                'description' => $lead['description'] ?? null,
                'url' => $lead['url'] ?? null,
                'address' => array_filter([
                    'address' => trim(($address['address_1'] ?? '').' '.($address['address_2'] ?? '')),
                    'city' => $address['city'] ?? null,
                    'state' => $address['state'] ?? null,
                    'postcode' => $address['zipcode'] ?? null,
                    'country' => $address['country'] ?? null,
                ]),
                'created_at' => $this->date($lead['date_created'] ?? null),
            ];
        }
    }

    public function contacts(?CarbonInterface $since = null): iterable
    {
        $query = ['_fields' => 'id,lead_id,name,title,emails,phones,date_created,date_updated,created_by'];

        if ($since) {
            $query['date_updated__gt'] = $since->copy()->utc()->toIso8601String();
        }

        foreach ($this->paginate('contact/', $query) as $contact) {
            yield [
                'id' => $contact['id'],
                'company_id' => $contact['lead_id'] ?? null,
                'name' => $contact['name'] ?? null,
                'title' => $contact['title'] ?? null,
                'emails' => collect($contact['emails'] ?? [])->pluck('email')->filter()->values()->all(),
                'phones' => collect($contact['phones'] ?? [])->pluck('phone')->filter()->values()->all(),
                'owner' => null,
                'created_at' => $this->date($contact['date_created'] ?? null),
            ];
        }
    }

    public function deals(?CarbonInterface $since = null): iterable
    {
        $query = [];

        if ($since) {
            $query['date_updated__gte'] = $since->copy()->utc()->toIso8601String();
        }

        foreach ($this->paginate('opportunity/', $query) as $opportunity) {
            $state = match ($opportunity['status_type'] ?? 'active') {
                'won' => 'won',
                'lost' => 'lost',
                default => 'open',
            };

            $value = isset($opportunity['value']) ? ((float) $opportunity['value']) / 100 : 0;

            if (($opportunity['value_period'] ?? null) === 'monthly') {
                $value *= 12;
            }

            yield [
                'id' => $opportunity['id'],
                'company_id' => $opportunity['lead_id'] ?? null,
                'contact_id' => $opportunity['contact_id'] ?? null,
                'title' => ! empty($opportunity['note']) ? mb_substr(strtok($opportunity['note'], "\n"), 0, 120) : null,
                'company_name' => $opportunity['lead_name'] ?? null,
                'value' => $value,
                'state' => $state,
                'pipeline' => $opportunity['pipeline_name'] ?? null,
                'stage' => $opportunity['status_label'] ?? null,
                'probability' => isset($opportunity['confidence']) ? (int) $opportunity['confidence'] : null,
                'close_date' => $this->date($opportunity['date_won'] ?? $opportunity['expected_close_date'] ?? null)?->toDateString(),
                'owner' => $opportunity['user_id'] ?? null,
                'description' => $opportunity['note'] ?? null,
                'lost_reason' => null,
                'created_at' => $this->date($opportunity['date_created'] ?? null),
            ];
        }
    }

    public function activities(?CarbonInterface $since = null): iterable
    {
        $query = $since ? ['date_created__gt' => $since->copy()->utc()->toIso8601String()] : [];

        foreach ($this->paginate('activity/note/', $query) as $note) {
            yield [
                'id' => 'note:'.$note['id'],
                'type' => 'note',
                'company_id' => $note['lead_id'] ?? null,
                'contact_id' => $note['contact_id'] ?? null,
                'deal_id' => null,
                'title' => null,
                'body' => $note['note'] ?? $this->text($note['note_html'] ?? null),
                'done' => true,
                'due_at' => null,
                'ends_at' => null,
                'owner' => $note['user_id'] ?? null,
                'created_at' => $this->date($note['date_created'] ?? null),
            ];
        }

        foreach ($this->paginate('activity/call/', $query) as $call) {
            $minutes = isset($call['duration']) ? (int) round($call['duration'] / 60) : null;

            yield [
                'id' => 'call:'.$call['id'],
                'type' => 'call',
                'company_id' => $call['lead_id'] ?? null,
                'contact_id' => $call['contact_id'] ?? null,
                'deal_id' => null,
                'title' => trim(ucfirst($call['direction'] ?? '').' call'.($minutes ? " · {$minutes} min" : '').(! empty($call['disposition']) ? ' · '.str_replace('-', ' ', $call['disposition']) : '')),
                'body' => $call['note'] ?? null,
                'done' => true,
                'due_at' => $this->date($call['date_created'] ?? null),
                'ends_at' => null,
                'owner' => $call['user_id'] ?? null,
                'created_at' => $this->date($call['date_created'] ?? null),
            ];
        }

        foreach ($this->paginate('activity/meeting/', $query) as $meeting) {
            yield [
                'id' => 'meeting:'.$meeting['id'],
                'type' => 'meeting',
                'company_id' => $meeting['lead_id'] ?? null,
                'contact_id' => $meeting['contact_id'] ?? null,
                'deal_id' => null,
                'title' => $meeting['title'] ?? null,
                'body' => $meeting['note'] ?? null,
                'done' => ($meeting['status'] ?? null) === 'completed' || $this->date($meeting['ends_at'] ?? null)?->isPast(),
                'due_at' => $this->date($meeting['starts_at'] ?? null),
                'ends_at' => $this->date($meeting['ends_at'] ?? null),
                'owner' => $meeting['user_id'] ?? null,
                'created_at' => $this->date($meeting['date_created'] ?? null),
            ];
        }

        $taskQuery = ['_type' => 'lead'] + ($since ? ['date_updated__gt' => $since->copy()->utc()->toIso8601String()] : []);

        foreach ($this->paginate('task/', $taskQuery) as $task) {
            yield [
                'id' => 'task:'.$task['id'],
                'type' => 'task',
                'company_id' => $task['lead_id'] ?? null,
                'contact_id' => $task['contact_id'] ?? null,
                'deal_id' => null,
                'title' => $task['text'] ?? null,
                'body' => null,
                'done' => (bool) ($task['is_complete'] ?? false),
                'due_at' => $this->date($task['date'] ?? $task['due_date'] ?? null),
                'ends_at' => null,
                'owner' => $task['assigned_to'] ?? null,
                'created_at' => $this->date($task['date_created'] ?? null),
            ];
        }
    }

    public function emails(?CarbonInterface $since = null): iterable
    {
        $query = ['_fields' => 'id,lead_id,contact_id,user_id,direction,status,subject,body_text,body_html,sender,to,date_created,date_sent'];

        if ($since) {
            $query['date_created__gt'] = $since->copy()->utc()->toIso8601String();
        }

        foreach ($this->paginate('activity/email/', $query) as $email) {
            if (! in_array($email['status'] ?? 'sent', ['inbox', 'sent'])) {
                continue;
            }

            [$fromName, $fromEmail] = $this->parseAddress($email['sender'] ?? '');

            yield [
                'id' => $email['id'],
                'company_id' => $email['lead_id'] ?? null,
                'contact_id' => $email['contact_id'] ?? null,
                'deal_id' => null,
                'subject' => $email['subject'] ?? null,
                'body' => $email['body_text'] ?? $this->text($email['body_html'] ?? null),
                'direction' => ($email['direction'] ?? '') === 'incoming' ? 'incoming' : 'outgoing',
                'from' => $fromEmail,
                'from_name' => $fromName,
                'to' => collect($email['to'] ?? [])->map(fn ($to) => $this->parseAddress($to)[1])->filter()->values()->all(),
                'sent_at' => $this->date($email['date_sent'] ?? $email['date_created'] ?? null),
                'owner' => $email['user_id'] ?? null,
            ];
        }
    }

    /**
     * Page through a list endpoint with `_skip`/`_limit`.
     */
    protected function paginate(string $path, array $query = []): iterable
    {
        $limit = (int) config('workspace.sync.page_size', 100);

        $skip = 0;

        do {
            $page = $this->get($path, $query + ['_limit' => $limit, '_skip' => $skip]);

            foreach ($page['data'] ?? [] as $item) {
                yield $item;
            }

            $skip += $limit;
        } while (! empty($page['has_more']) && ! empty($page['data']));
    }

    /**
     * Split `"Name" <email>` into its parts.
     */
    protected function parseAddress(string $value): array
    {
        if (preg_match('/^\s*"?([^"<]*)"?\s*<([^>]+)>\s*$/', $value, $matches)) {
            return [trim($matches[1]) ?: null, trim($matches[2])];
        }

        return [null, trim($value) ?: null];
    }
}
