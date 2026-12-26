<?php

namespace Webkul\Workspace\Sync\Providers;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Webkul\Workspace\Sync\Provider;

/**
 * Pipedrive through its v1 API, authenticated with a personal API token.
 */
class PipedriveProvider extends Provider
{
    /**
     * Pipelines and stages keyed by stage id.
     */
    protected ?array $stages = null;

    public static function key(): string
    {
        return 'pipedrive';
    }

    public static function label(): string
    {
        return 'Pipedrive';
    }

    public static function fields(): array
    {
        return ['api_token' => 'workspace::app.integrations.fields.api-token'];
    }

    protected function http(): PendingRequest
    {
        if (isset($this->credentials['nango'])) {
            $token = app(\Webkul\Workspace\Platform\Nango::class)->token($this->credentials['nango']);

            return $this->client('https://api.pipedrive.com/v1/')->withoutRedirecting()->withToken($token);
        }

        $domain = trim((string) ($this->credentials['company_domain'] ?? ''));

        $base = $domain !== '' && preg_match('/^[a-z0-9-]+$/i', $domain)
            ? "https://{$domain}.pipedrive.com/api/v1/"
            : 'https://api.pipedrive.com/v1/';

        return $this->client($base)->withQueryParameters(['api_token' => (string) ($this->credentials['api_token'] ?? '')]);
    }

    public function test(): string
    {
        $me = $this->get('users/me')['data'] ?? [];

        return $me['company_name'] ?? $me['name'] ?? 'Pipedrive';
    }

    public function users(): iterable
    {
        foreach ($this->get('users')['data'] ?? [] as $user) {
            yield [
                'id' => (string) $user['id'],
                'email' => $user['email'] ?? null,
                'name' => $user['name'] ?? null,
            ];
        }
    }

    public function companies(?CarbonInterface $since = null): iterable
    {
        foreach ($this->paginate('organizations', [], $since) as $organization) {
            yield [
                'id' => (string) $organization['id'],
                'name' => $organization['name'] ?? null,
                'status' => null,
                'owner' => $this->id($organization['owner_id'] ?? null),
                'description' => null,
                'url' => null,
                'address' => array_filter([
                    'address' => $organization['address_street_number'] ?? null
                        ? trim(($organization['address_street_number'] ?? '').' '.($organization['address_route'] ?? ''))
                        : ($organization['address'] ?? null),
                    'city' => $organization['address_locality'] ?? null,
                    'state' => $organization['address_admin_area_level_1'] ?? null,
                    'postcode' => $organization['address_postal_code'] ?? null,
                    'country' => $organization['address_country'] ?? null,
                ]),
                'created_at' => $this->date($organization['add_time'] ?? null),
            ];
        }
    }

    public function contacts(?CarbonInterface $since = null): iterable
    {
        foreach ($this->paginate('persons', [], $since) as $person) {
            yield [
                'id' => (string) $person['id'],
                'company_id' => $this->id($person['org_id'] ?? null),
                'photo_url' => is_array($person['picture_id'] ?? null) ? ($person['picture_id']['pictures']['512'] ?? $person['picture_id']['pictures']['128'] ?? null) : null,
                'name' => $person['name'] ?? null,
                'title' => $person['job_title'] ?? null,
                'emails' => collect($person['email'] ?? [])->pluck('value')->filter()->values()->all(),
                'phones' => collect($person['phone'] ?? [])->pluck('value')->filter()->values()->all(),
                'owner' => $this->id($person['owner_id'] ?? null),
                'created_at' => $this->date($person['add_time'] ?? null),
            ];
        }
    }

    public function deals(?CarbonInterface $since = null): iterable
    {
        $stages = $this->stages();

        foreach ($this->paginate('deals', ['status' => 'all_not_deleted'], $since) as $deal) {
            $stage = $stages[$deal['stage_id'] ?? 0] ?? null;

            yield [
                'id' => (string) $deal['id'],
                'company_id' => $this->id($deal['org_id'] ?? null),
                'contact_id' => $this->id($deal['person_id'] ?? null),
                'title' => $deal['title'] ?? null,
                'value' => (float) ($deal['value'] ?? 0),
                'state' => in_array($deal['status'] ?? 'open', ['won', 'lost']) ? $deal['status'] : 'open',
                'pipeline' => $stage['pipeline'] ?? null,
                'stage' => $stage['label'] ?? null,
                'probability' => $deal['probability'] ?? $stage['probability'] ?? null,
                'close_date' => $this->date($deal['won_time'] ?? $deal['expected_close_date'] ?? null)?->toDateString(),
                'owner' => $this->id($deal['user_id'] ?? null),
                'description' => null,
                'lost_reason' => $deal['lost_reason'] ?? null,
                'created_at' => $this->date($deal['add_time'] ?? null),
            ];
        }
    }

    public function activities(?CarbonInterface $since = null): iterable
    {
        foreach ($this->paginate('notes', [], $since) as $note) {
            yield [
                'id' => 'note:'.$note['id'],
                'type' => 'note',
                'company_id' => $this->id($note['org_id'] ?? null),
                'contact_id' => $this->id($note['person_id'] ?? null),
                'deal_id' => $this->id($note['deal_id'] ?? null),
                'title' => null,
                'body' => $this->text($note['content'] ?? null),
                'done' => true,
                'due_at' => null,
                'ends_at' => null,
                'owner' => $this->id($note['user_id'] ?? null),
                'created_at' => $this->date($note['add_time'] ?? null),
            ];
        }

        foreach ($this->paginate('activities', ['user_id' => 0, 'done' => ''], $since) as $activity) {
            $type = match ($activity['type'] ?? 'task') {
                'call' => 'call',
                'meeting', 'lunch' => 'meeting',
                default => 'task',
            };

            $dueAt = ! empty($activity['due_date'])
                ? $this->date(trim($activity['due_date'].' '.($activity['due_time'] ?? '')).' UTC')
                : null;

            yield [
                'id' => 'activity:'.$activity['id'],
                'type' => $type,
                'company_id' => $this->id($activity['org_id'] ?? null),
                'contact_id' => $this->id($activity['person_id'] ?? null),
                'deal_id' => $this->id($activity['deal_id'] ?? null),
                'title' => $activity['subject'] ?? null,
                'body' => $this->text($activity['note'] ?? null),
                'done' => (bool) ($activity['done'] ?? false),
                'due_at' => $dueAt,
                'ends_at' => null,
                'owner' => $this->id($activity['user_id'] ?? null),
                'created_at' => $this->date($activity['add_time'] ?? null),
            ];
        }
    }

    /**
     * Stages keyed by id with their pipeline name.
     */
    protected function stages(): array
    {
        if ($this->stages !== null) {
            return $this->stages;
        }

        $pipelines = collect($this->get('pipelines')['data'] ?? [])->pluck('name', 'id');

        $this->stages = [];

        foreach ($this->get('stages')['data'] ?? [] as $stage) {
            $this->stages[$stage['id']] = [
                'label' => $stage['name'],
                'pipeline' => $pipelines[$stage['pipeline_id']] ?? null,
                'probability' => $stage['deal_probability'] ?? null,
            ];
        }

        return $this->stages;
    }

    /**
     * Page through a list endpoint with `start`/`limit`, skipping records untouched since a date.
     *
     * Pipedrive's list endpoints cannot filter by update time, so pages are read in full
     * and unchanged records are skipped before they reach the importer.
     */
    protected function paginate(string $path, array $query, ?CarbonInterface $since = null): iterable
    {
        $start = 0;

        $query = array_filter($query, fn ($value) => $value !== '');

        do {
            $page = $this->get($path, $query + ['start' => $start, 'limit' => 100]);

            foreach ($page['data'] ?? [] as $item) {
                if ($since && ($updated = $this->date($item['update_time'] ?? null)) && $updated->lt($since)) {
                    continue;
                }

                yield $item;
            }

            $pagination = $page['additional_data']['pagination'] ?? [];

            $start = $pagination['next_start'] ?? null;
        } while (! empty($pagination['more_items_in_collection']) && $start !== null);
    }
}
