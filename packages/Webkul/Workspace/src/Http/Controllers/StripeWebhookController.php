<?php

namespace Webkul\Workspace\Http\Controllers;

use Stripe\Webhook;
use Webkul\Workspace\Platform\EventInbox;
use Webkul\Workspace\Repositories\ConnectionRepository;

class StripeWebhookController extends Controller
{
    public function __invoke(string $id, ConnectionRepository $connections, EventInbox $inbox)
    {
        request()->headers->set('Accept', 'application/json');
        abort_if(strlen(request()->getContent()) > 1048576, 413);
        $connection = $connections->getModel()->newQuery()->where('kind', 'billing')->where('provider', 'stripe')->where('address', $id)->firstOrFail();
        abort_unless(($connection->data['enabled'] ?? false) === true, 403);
        $secret = $connection->credentials['webhook_secret'] ?? '';
        abort_unless($secret, 503, 'Stripe webhook signing is not configured.');
        try {
            $stripe = Webhook::constructEvent(request()->getContent(), request()->header('Stripe-Signature', ''), $secret, 300);
        } catch (\Throwable $e) {
            abort(401, 'Invalid or expired Stripe webhook signature.');
        }$data = $stripe->toArray();
        abort_unless(in_array($data['type'], ['customer.created', 'customer.updated', 'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted', 'charge.succeeded', 'charge.updated', 'charge.refunded', 'charge.failed']), 422, 'This Stripe event type is not supported.');
        $event = $inbox->receive($connection, $data['id'], $data['type'], $data);

        return response()->json(['event_id' => $event->id, 'status' => $event->status], 202);
    }
}
