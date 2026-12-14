<?php

namespace Webkul\Workspace\Http\Controllers;

use Webkul\Workspace\Platform\ContactIdentity;
use Webkul\Workspace\Platform\EventInbox;
use Webkul\Workspace\Repositories\ConnectionRepository;

class IngestionController extends Controller
{
    public function receive(string $id, ConnectionRepository $connections, EventInbox $inbox)
    {
        abort_if(strlen(request()->getContent()) > 262144, 413);
        $connection = $connections->getModel()->newQuery()->where('kind', 'ingestion')->where('address', $id)->firstOrFail();
        abort_unless(($connection->data['enabled'] ?? true) === true, 403);
        $secret = $connection->credentials['webhook_secret'] ?? '';
        abort_unless(strlen($secret) >= 32, 503, 'Webhook signing is not configured.');
        $header = $connection->provider === 'cal_com' ? 'X-Cal-Signature-256' : 'X-BlackSync-Signature';
        $expected = hash_hmac('sha256', request()->getContent(), $secret);
        abort_unless(hash_equals($expected, (string) request()->header($header)), 401, 'Invalid signature.');
        if ($connection->provider === 'cal_com') {
            $data = request()->validate(['triggerEvent' => 'required|in:BOOKING_CREATED,BOOKING_RESCHEDULED,BOOKING_CANCELLED', 'payload' => 'required|array', 'payload.uid' => 'required|string|max:100', 'payload.startTime' => 'required|date', 'payload.endTime' => 'required|date|after:payload.startTime', 'payload.attendees' => 'required|array|min:1|max:50', 'payload.attendees.0.email' => 'required|email', 'payload.attendees.0.name' => 'required|string|max:255']);
            $payload = request()->json()->all();
            $external = $data['triggerEvent'].':'.$data['payload']['uid'].':'.hash('sha256', $data['payload']['startTime']);
            $type = $data['triggerEvent'];
        } else {
            $payload = request()->validate(['event_id' => 'required|string|max:150', 'name' => 'required|string|max:255', 'email' => 'nullable|email|max:255', 'phone' => 'nullable|string|max:40', 'company' => 'nullable|string|max:255', 'message' => 'nullable|string|max:12000', 'form_name' => 'nullable|string|max:120', 'landing_page' => 'nullable|url|max:2000', 'referring_url' => 'nullable|url|max:2000', 'campaign' => 'nullable|string|max:191', 'agent' => 'nullable|string|max:191', 'utm_source' => 'nullable|string|max:191', 'utm_medium' => 'nullable|string|max:191', 'utm_campaign' => 'nullable|string|max:191', 'product_interest' => 'nullable|string|max:120']);
            abort_unless(! empty($payload['email']) || ContactIdentity::phone($payload['phone'] ?? null), 422, 'A valid email or E.164 number is required.');
            abort_if(! empty($payload['phone']) && ! ContactIdentity::phone($payload['phone']), 422, 'Use an E.164 phone number including country code.');
            $external = $payload['event_id'];
            $type = 'website.submitted';
        }
        $event = $inbox->receive($connection, $external, $type, $payload);

        return response()->json(['event_id' => $event->id, 'status' => $event->status], 202);
    }
}
