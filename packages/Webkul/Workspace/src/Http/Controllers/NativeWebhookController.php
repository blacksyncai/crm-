<?php

namespace Webkul\Workspace\Http\Controllers;

use Webkul\Workspace\Platform\EventInbox;
use Webkul\Workspace\Repositories\ConnectionRepository;

class NativeWebhookController extends Controller
{
    public function __invoke(string $id, ConnectionRepository $connections, EventInbox $inbox)
    {
        request()->headers->set('Accept', 'application/json');
        abort_if(strlen(request()->getContent()) > 524288, 413);
        $c = $connections->getModel()->newQuery()->where('kind', 'native')->where('address', $id)->firstOrFail();
        abort_unless(($c->data['enabled'] ?? false) === true, 403);
        $secret = $c->credentials['webhook_secret'] ?? '';
        abort_unless(strlen($secret) >= 32, 503, 'Native webhook signing is not configured.');
        $expected = 'sha256='.hash_hmac('sha256', request()->getContent(), $secret);
        abort_unless(hash_equals($expected, (string) request()->header('X-BlackSync-Signature')), 401, 'Invalid BlackSync signature.');
        $data = request()->validate(['event' => 'required|in:call.completed,meeting.booked,contact.created', 'data' => 'required|array', 'data.call_id' => 'required_unless:event,contact.created|uuid', 'data.id' => 'required_if:event,contact.created|uuid']);
        // The backend generates a delivery UUID on each attempt. Deduplicate on the actual business event instead.
        $data['data'] = request()->json('data');
        $external = $data['event'].':'.($data['data']['call_id'] ?? $data['data']['id']);
        $event = $inbox->receive($c, $external, $data['event'], $data);

        return response()->json(['event_id' => $event->id, 'status' => $event->status], 202);
    }
}
