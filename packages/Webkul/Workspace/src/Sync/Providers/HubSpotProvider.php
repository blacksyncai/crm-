<?php

namespace Webkul\Workspace\Sync\Providers;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Str;
use Webkul\Workspace\Sync\Provider;

/**
 * HubSpot through its CRM v3 API, authenticated with a private app token.
 */
class HubSpotProvider extends Provider
{
    /**
     * Deal pipelines and stages, keyed by stage id.
     */
    protected ?array $stages = null;

    public static function key(): string
    {
        return 'hubspot';
    }

    public static function label(): string
    {
        return 'HubSpot';
    }

    public static function fields(): array
    {
        return ['access_token' => 'workspace::app.integrations.fields.access-token'];
    }

    protected function http(): PendingRequest
    {
        if (isset($this->credentials['nango'])) {
            $token = app(\Webkul\Workspace\Platform\Nango::class)->token($this->credentials['nango']);

            return $this->client('https://api.hubapi.com/')->withoutRedirecting()->withToken($token);
        }

        return $this->client('https://api.hubapi.com/')
            ->withToken((string) ($this->credentials['access_token'] ?? ''));
    }

    public function test(): string
    {
        $details = $this->get('account-info/v3/details');

        return isset($details['portalId']) ? 'HubSpot '.$details['portalId'] : 'HubSpot';
    }

    public function users(): iterable
    {
        foreach ($this->paginate('crm/v3/owners', []) as $owner) {
            yield [
                'id' => (string) $owner['id'],
                'email' => $owner['email'] ?? null,
                'name' => trim(($owner['firstName'] ?? '').' '.($owner['lastName'] ?? '')),
            ];
        }
    }

    public function companies(?CarbonInterface $since = null): iterable
    {
        foreach ($this->objects('companies', ['name', 'domain', 'description', 'address', 'city', 'state', 'zip', 'country', 'hubspot_owner_id', 'hs_lead_status', 'lifecyclestage', 'createdate'], [], $since) as $company) {
            $p = $company['properties'];

            $status = $p['hs_lead_status'] ?? $p['lifecyclestage'] ?? null;

            yield [
                'id' => (string) $company['id'],
                'name' => $p['name'] ?? $p['domain'] ?? null,
                'status' => $status ? Str::headline(strtolower($status)) : null,
                'owner' => $p['hubspot_owner_id'] ?? null,
                'description' => $p['description'] ?? null,
                'url' => ! empty($p['domain']) ? 'https://'.$p['domain'] : null,
                'address' => array_filter([
                    'address' => $p['address'] ?? null,
                    'city' => $p['city'] ?? null,
                    'state' => $p['state'] ?? null,
                    'postcode' => $p['zip'] ?? null,
                    'country' => $p['country'] ?? null,
                ]),
                'created_at' => $this->date($p['createdate'] ?? null),
            ];
        }
    }

    public function contacts(?CarbonInterface $since = null): iterable
    {
        foreach ($this->objects('contacts', ['firstname', 'lastname', 'email', 'phone', 'mobilephone', 'jobtitle', 'company', 'hubspot_owner_id', 'createdate'], ['companies'], $since) as $contact) {
            $p = $contact['properties'];

            yield [
                'id' => (string) $contact['id'],
                'company_id' => $this->firstAssociation($contact, 'companies'),
                'company_name' => $p['company'] ?? null,
                'name' => trim(($p['firstname'] ?? '').' '.($p['lastname'] ?? '')) ?: ($p['email'] ?? null),
                'title' => $p['jobtitle'] ?? null,
                'emails' => array_values(array_filter([$p['email'] ?? null])),
                'phones' => array_values(array_filter([$p['phone'] ?? null, $p['mobilephone'] ?? null])),
                'owner' => $p['hubspot_owner_id'] ?? null,
                'created_at' => $this->date($p['createdate'] ?? null),
            ];
        }
    }

    public function deals(?CarbonInterface $since = null): iterable
    {
        $stages = $this->stages();

        foreach ($this->objects('deals', ['dealname', 'amount', 'dealstage', 'pipeline', 'closedate', 'hubspot_owner_id', 'description', 'closed_lost_reason', 'createdate'], ['companies', 'contacts'], $since) as $deal) {
            $p = $deal['properties'];

            $stage = $stages[$p['dealstage'] ?? ''] ?? null;

            yield [
                'id' => (string) $deal['id'],
                'company_id' => $this->firstAssociation($deal, 'companies'),
                'contact_id' => $this->firstAssociation($deal, 'contacts'),
                'title' => $p['dealname'] ?? null,
                'value' => (float) ($p['amount'] ?? 0),
                'state' => $stage['state'] ?? 'open',
                'pipeline' => $stage['pipeline'] ?? null,
                'stage' => $stage['label'] ?? null,
                'probability' => $stage['probability'] ?? null,
                'close_date' => $this->date($p['closedate'] ?? null)?->toDateString(),
                'owner' => $p['hubspot_owner_id'] ?? null,
                'description' => $p['description'] ?? null,
                'lost_reason' => $p['closed_lost_reason'] ?? null,
                'created_at' => $this->date($p['createdate'] ?? null),
            ];
        }
    }

    public function activities(?CarbonInterface $since = null): iterable
    {
        $associations = ['companies', 'contacts', 'deals'];

        foreach ($this->objects('notes', ['hs_note_body', 'hs_timestamp', 'hubspot_owner_id'], $associations, $since) as $note) {
            yield $this->activity('note', $note, null, $this->text($note['properties']['hs_note_body'] ?? null), true, null);
        }

        foreach ($this->objects('calls', ['hs_call_title', 'hs_call_body', 'hs_timestamp', 'hubspot_owner_id', 'hs_call_duration'], $associations, $since) as $call) {
            yield $this->activity('call', $call, $call['properties']['hs_call_title'] ?? null, $this->text($call['properties']['hs_call_body'] ?? null), true, $call['properties']['hs_timestamp'] ?? null);
        }

        foreach ($this->objects('meetings', ['hs_meeting_title', 'hs_meeting_body', 'hs_meeting_start_time', 'hs_meeting_end_time', 'hubspot_owner_id', 'hs_timestamp'], $associations, $since) as $meeting) {
            $p = $meeting['properties'];

            $activity = $this->activity('meeting', $meeting, $p['hs_meeting_title'] ?? null, $this->text($p['hs_meeting_body'] ?? null), (bool) $this->date($p['hs_meeting_end_time'] ?? null)?->isPast(), $p['hs_meeting_start_time'] ?? null);

            $activity['ends_at'] = $this->date($p['hs_meeting_end_time'] ?? null);

            yield $activity;
        }

        foreach ($this->objects('tasks', ['hs_task_subject', 'hs_task_body', 'hs_timestamp', 'hs_task_status', 'hubspot_owner_id'], $associations, $since) as $task) {
            $p = $task['properties'];

            yield $this->activity('task', $task, $p['hs_task_subject'] ?? null, $this->text($p['hs_task_body'] ?? null), ($p['hs_task_status'] ?? '') === 'COMPLETED', $p['hs_timestamp'] ?? null);
        }
    }

    public function emails(?CarbonInterface $since = null): iterable
    {
        $properties = ['hs_email_subject', 'hs_email_text', 'hs_email_html', 'hs_email_direction', 'hs_email_from_email', 'hs_email_from_firstname', 'hs_email_from_lastname', 'hs_email_to_email', 'hs_timestamp', 'hubspot_owner_id'];

        foreach ($this->objects('emails', $properties, ['companies', 'contacts', 'deals'], $since) as $email) {
            $p = $email['properties'];

            yield [
                'id' => (string) $email['id'],
                'company_id' => $this->firstAssociation($email, 'companies'),
                'contact_id' => $this->firstAssociation($email, 'contacts'),
                'deal_id' => $this->firstAssociation($email, 'deals'),
                'subject' => $p['hs_email_subject'] ?? null,
                'body' => $p['hs_email_text'] ?? $this->text($p['hs_email_html'] ?? null),
                'direction' => ($p['hs_email_direction'] ?? '') === 'INCOMING_EMAIL' ? 'incoming' : 'outgoing',
                'from' => $p['hs_email_from_email'] ?? null,
                'from_name' => trim(($p['hs_email_from_firstname'] ?? '').' '.($p['hs_email_from_lastname'] ?? '')) ?: null,
                'to' => array_values(array_filter(array_map('trim', explode(';', (string) ($p['hs_email_to_email'] ?? ''))))),
                'sent_at' => $this->date($p['hs_timestamp'] ?? null),
                'owner' => $p['hubspot_owner_id'] ?? null,
            ];
        }
    }

    /**
     * One normalized engagement.
     */
    protected function activity(string $type, array $object, ?string $title, ?string $body, bool $done, mixed $dueAt): array
    {
        $p = $object['properties'];

        return [
            'id' => $type.':'.$object['id'],
            'type' => $type,
            'company_id' => $this->firstAssociation($object, 'companies'),
            'contact_id' => $this->firstAssociation($object, 'contacts'),
            'deal_id' => $this->firstAssociation($object, 'deals'),
            'title' => $title,
            'body' => $body,
            'done' => $done,
            'due_at' => $this->date($dueAt),
            'ends_at' => null,
            'owner' => $p['hubspot_owner_id'] ?? null,
            'created_at' => $this->date($p['hs_timestamp'] ?? $object['createdAt'] ?? null),
        ];
    }

    /**
     * Deal stages keyed by id, with their pipeline label and won/lost state.
     */
    protected function stages(): array
    {
        if ($this->stages !== null) {
            return $this->stages;
        }

        $this->stages = [];

        foreach ($this->get('crm/v3/pipelines/deals')['results'] ?? [] as $pipeline) {
            foreach ($pipeline['stages'] ?? [] as $stage) {
                $probability = isset($stage['metadata']['probability']) ? (float) $stage['metadata']['probability'] : null;

                $closed = ($stage['metadata']['isClosed'] ?? 'false') === 'true';

                $this->stages[$stage['id']] = [
                    'label' => $stage['label'],
                    'pipeline' => $pipeline['label'],
                    'probability' => $probability === null ? null : (int) round($probability * 100),
                    'state' => $closed ? ($probability > 0 ? 'won' : 'lost') : 'open',
                ];
            }
        }

        return $this->stages;
    }

    /**
     * List CRM objects, or search them by last-modified date for incremental syncs.
     */
    protected function objects(string $type, array $properties, array $associations, ?CarbonInterface $since): iterable
    {
        if ($since) {
            yield from $this->search($type, $properties, $since, $associations);

            return;
        }

        yield from $this->paginate("crm/v3/objects/{$type}", array_filter([
            'properties' => implode(',', $properties),
            'associations' => implode(',', $associations) ?: null,
            'archived' => 'false',
        ]));
    }

    /**
     * Objects modified since a date, through the search API, with associations fetched per batch.
     */
    protected function search(string $type, array $properties, CarbonInterface $since, array $associations): iterable
    {
        $after = null;

        do {
            $response = $this->http()->post("crm/v3/objects/{$type}/search", array_filter([
                'filterGroups' => [[
                    'filters' => [[
                        'propertyName' => $type === 'contacts' ? 'lastmodifieddate' : 'hs_lastmodifieddate',
                        'operator' => 'GTE',
                        'value' => (string) ($since->getTimestamp() * 1000),
                    ]],
                ]],
                'properties' => $properties,
                'limit' => 100,
                'after' => $after,
            ]));

            $this->guard($response);

            $page = $response->json();

            $results = $page['results'] ?? [];

            if ($associations && $results) {
                $results = $this->withAssociations($type, $results, $associations);
            }

            foreach ($results as $item) {
                yield $item;
            }

            $after = $page['paging']['next']['after'] ?? null;
        } while ($after);
    }

    /**
     * Attach associations to search results, which the search API leaves out.
     */
    protected function withAssociations(string $type, array $results, array $associations): array
    {
        $ids = array_map(fn ($item) => ['id' => $item['id']], $results);

        foreach ($associations as $target) {
            $response = $this->http()->post("crm/v4/associations/{$type}/{$target}/batch/read", ['inputs' => $ids]);

            if (! $response->successful()) {
                continue;
            }

            $map = [];

            foreach ($response->json('results') ?? [] as $row) {
                $map[(string) $row['from']['id']] = array_map(fn ($to) => ['id' => (string) $to['toObjectId']], $row['to'] ?? []);
            }

            foreach ($results as &$item) {
                $item['associations'][$target]['results'] = $map[(string) $item['id']] ?? [];
            }

            unset($item);
        }

        return $results;
    }

    /**
     * Page through a list endpoint with `after` cursors.
     */
    protected function paginate(string $path, array $query): iterable
    {
        $after = null;

        do {
            $page = $this->get($path, array_filter($query + ['limit' => 100, 'after' => $after]));

            foreach ($page['results'] ?? [] as $item) {
                yield $item;
            }

            $after = $page['paging']['next']['after'] ?? null;
        } while ($after);
    }

    /**
     * The first associated object id of a type.
     */
    protected function firstAssociation(array $object, string $type): ?string
    {
        $id = $object['associations'][$type]['results'][0]['id'] ?? null;

        return $id === null ? null : (string) $id;
    }
}
