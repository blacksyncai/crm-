<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Models\Connection;

class CampaignEnrollment
{
    public function __construct(protected NativeClient $client) {}

    public function campaign(Connection $connection, string $id): array
    {
        $campaign = $this->client->call($connection, 'get_campaign', ['campaign_id' => $id]);
        if (! in_array($campaign['status'] ?? '', ['draft', 'paused']) || ($campaign['direction'] ?? '') !== 'outbound') {
            throw new IntegrationException('Select a paused or draft outbound campaign. Enrollment never starts calling.');
        }

        return $campaign;
    }

    public function preview(Connection $connection, $person, string $campaign): array
    {
        // Numbers on the Do Not Call registry (labelled "dnc" by skip tracing) are never the number a campaign dials.
        $numbers = collect($person->contact_numbers ?? []);
        $callable = $numbers->reject(fn ($n) => str_contains(strtolower((string) ($n['label'] ?? '')), 'dnc'));
        $phone = ContactIdentity::phone($callable->pluck('value')->first());
        $email = ContactIdentity::email(collect($person->emails ?? [])->pluck('value')->first());
        $row = ['person_id' => $person->id, 'name' => $person->name, 'phone' => $phone, 'email' => $email, 'company' => $person->organization?->name, 'eligible' => false, 'reason' => null, 'external_id' => null];
        if (! $phone) {
            $row['reason'] = $numbers->isNotEmpty() && $callable->isEmpty() ? 'Only Do Not Call numbers on file' : 'A verified E.164 phone number is required';

            return $row;
        }
        if (DB::table('workspace_suppressions')->whereIn('account_key', ['crm', $connection->data['account_id']])->where(fn ($q) => $q->where(fn ($p) => $p->where('kind', 'phone')->where('value', $phone))->when($email, fn ($p) => $p->orWhere(fn ($e) => $e->where('kind', 'email')->where('value', $email))))->exists()) {
            $row['reason'] = 'Do not contact / suppressed';

            return $row;
        }
        if (DB::table('workspace_campaign_enrollments')->where('connection_id', $connection->id)->where('campaign_id', $campaign)->where('person_id', $person->id)->exists()) {
            $row['reason'] = 'Previously submitted; review enrollment history';

            return $row;
        }
        $result = $this->client->call($connection, 'list_contacts', ['query' => $phone, 'limit' => 100]);
        if (($result['total'] ?? 0) > 100) {
            $row['reason'] = 'Provider returned too many candidates; manual review required';

            return $row;
        }
        $matches = collect($result['contacts'] ?? [])->filter(fn ($c) => ContactIdentity::phone($c['phone'] ?? null) === $phone)->values();
        if ($matches->count() > 1) {
            $row['reason'] = 'Duplicate provider contacts require review';

            return $row;
        }
        if ($matches->isNotEmpty()) {
            $contact = $this->client->call($connection, 'get_contact', ['contact_id' => $matches[0]['id']]);
            $row['external_id'] = $contact['id'];
            if (($contact['do_not_call'] ?? false) || ($contact['dnc'] ?? false) || ! in_array($contact['status'] ?? '', ['new', 'pending']) || ! empty($contact['calls']) || ! empty($contact['campaign_id']) || (int) ($contact['attempts'] ?? $contact['call_attempts'] ?? 0) > 0) {
                $row['reason'] = 'Suppressed, already assigned, or previously contacted; review in BlackSync';

                return $row;
            }
            if ($email && ! empty($contact['email']) && ContactIdentity::email($contact['email']) !== $email) {
                $row['reason'] = 'Phone matches a different email; manual review required';

                return $row;
            }
        }
        $row['eligible'] = true;
        $row['reason'] = $row['external_id'] ? 'Attach existing untouched contact' : 'Create contact in this paused campaign';

        return $row;
    }

    public function enroll(Connection $connection, $person, string $campaign, int $actor): array
    {
        // Revalidate provider state and suppression immediately before claiming the unique membership.
        $this->campaign($connection, $campaign);
        $row = $this->preview($connection, $person, $campaign);
        if (! $row['eligible']) {
            return $row;
        }
        $claimed = DB::table('workspace_campaign_enrollments')->insertOrIgnore(['connection_id' => $connection->id, 'campaign_id' => $campaign, 'person_id' => $person->id, 'status' => 'submitting', 'external_contact_id' => $row['external_id'], 'authorized_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        if (! $claimed) {
            return array_merge($row, ['eligible' => false, 'reason' => 'Another request already submitted this enrollment']);
        }
        $membership = DB::table('workspace_campaign_enrollments')->where('connection_id', $connection->id)->where('campaign_id', $campaign)->where('person_id', $person->id);
        try {
            if ($row['external_id']) {
                $result = $this->client->call($connection, 'bulk_update_contacts', ['contact_ids' => [$row['external_id']], 'action' => 'add_to_campaign', 'campaign_id' => $campaign], true);
                if (($result['updated'] ?? 0) !== 1) {
                    throw new IntegrationException('Provider did not confirm membership.');
                }
            } else {
                $result = $this->client->call($connection, 'add_contacts', ['contacts' => [collect($row)->only(['name', 'phone', 'email', 'company'])->filter()->all()], 'campaign_id' => $campaign], true);
                if (($result['added'] ?? 0) !== 1 || ! empty($result['failed'])) {
                    throw new IntegrationException('Provider did not confirm enrollment.');
                }
            }
            $membership->update(['status' => 'submitted', 'updated_at' => now()]);
            AttributionService::audit('native.contact_enrolled', 'person', $person->id, ['connection_id' => $connection->id, 'campaign_id' => $campaign], 'user:'.$actor);

            return array_merge($row, ['reason' => 'Enrollment confirmed; campaign remains paused']);
        } catch (\Throwable $e) {
            $membership->update(['status' => 'unknown', 'error' => 'Provider outcome uncertain. Review BlackSync before retrying; automatic resubmission is disabled.', 'updated_at' => now()]);
            throw $e;
        }
    }
}
