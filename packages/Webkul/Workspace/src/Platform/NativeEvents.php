<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\DB;

class NativeEvents
{
    public function process($connection, $event): ?int
    {
        $data = $event->payload['data'];
        $client = app(NativeClient::class);
        if ($event->event_type === 'contact.created') {
            $client->store($connection, 'contacts', (string) $data['id'], $data);

            return null;
        }
        $callId = $data['call_id'];
        $client->store($connection, $event->event_type === 'meeting.booked' ? 'meetings' : 'calls', $callId, $data + ['id' => $callId, 'url' => NativeClient::BASE.'/calls/'.$callId]);
        // A customer's campaign contacts are not the internal BlackSync sales pipeline.
        if (($connection->data['account_type'] ?? '') !== 'internal' || $event->event_type !== 'call.completed') {
            return null;
        }
        $phone = ContactIdentity::phone($data['contact']['phone'] ?? $data['to_phone'] ?? null);
        $email = ContactIdentity::email($data['contact']['email'] ?? $data['prospect_email'] ?? null);
        $outcome = $data['outcome'] ?? '';
        if (in_array($outcome, ['do_not_call', 'dnc'])) {
            if ($phone) {
                DB::table('workspace_suppressions')->updateOrInsert(['account_key' => $connection->data['account_id'], 'kind' => 'phone', 'value' => $phone], ['reason' => 'DNC from verified BlackSync call '.$callId, 'recorded_by' => null, 'created_at' => now()]);
            }

            return null;
        }
        $matches = app(ContactIdentity::class)->matches($email, $phone, [$connection->user_id]);
        if ($matches->isEmpty() && ! in_array($outcome, ['interested', 'qualified', 'callback', 'information_requested', 'meeting_booked'])) {
            return null;
        }
        $detail = $client->call($connection, 'get_call', ['call_id' => $callId]);
        $client->store($connection, 'call_detail', $callId, $detail);
        $outcome = $detail['outcome'] ?? $outcome;
        if (in_array($outcome, ['do_not_call', 'dnc'])) {
            if ($phone) {
                DB::table('workspace_suppressions')->updateOrInsert(['account_key' => $connection->data['account_id'], 'kind' => 'phone', 'value' => $phone], ['reason' => 'DNC from canonical BlackSync call '.$callId, 'recorded_by' => null, 'created_at' => now()]);
            }

            return null;
        }
        if ($matches->isEmpty() && ! in_array($outcome, ['interested', 'qualified', 'callback', 'information_requested', 'meeting_booked'])) {
            return null;
        }
        $normalized = ['name' => $data['contact']['name'] ?? $detail['contact_name'] ?? $phone ?? $email, 'email' => $email, 'phone' => $phone, 'company' => $data['contact']['company'] ?? $detail['contact_company'] ?? null, 'message' => $detail['summary'] ?? $data['summary'] ?? '', 'campaign' => $data['campaign_id'] ?? null, 'agent' => $data['agent_id'] ?? null, 'call_type' => $detail['call_type'] ?? null, 'outcome' => $outcome, 'source_call_id' => $callId, 'started_at' => $detail['started_at'] ?? $data['started_at'] ?? null];
        // Only the provider's actual direction is used for source attribution.
        if (! in_array($normalized['call_type'], ['inbound', 'outbound'])) {
            throw new \RuntimeException('Call direction is unavailable; review attribution before processing.');
        }
        $copy = clone $event;
        $copy->payload = $normalized;
        $org = app(LeadIntake::class)->process($connection, $copy);

        return $org;
    }
}
