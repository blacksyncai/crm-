<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Platform\CalCom;
use Webkul\Workspace\Repositories\ConnectionRepository;

/** Settings › Email & calling › Cal.com: each person connects their own Cal.com account with an API key. */
class CalComController extends Controller
{
    public function __construct(protected ConnectionRepository $connections) {}

    /** The person's own Cal.com connection, if any. */
    public static function mine(int $userId)
    {
        return app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'ingestion')->where('provider', 'cal_com')
            ->where('user_id', $userId)->where('data->mode', 'api')->first();
    }

    public function connect(CalCom $cal): RedirectResponse
    {
        $data = request()->validate(['api_key' => 'required|string|min:10|max:300', 'stage_id' => 'nullable|integer|exists:lead_pipeline_stages,id']);
        $me = $cal->verify(trim($data['api_key']));
        if (isset($me['error'])) {
            return back()->withErrors(['api_key' => $me['error']]);
        }
        $user = $this->currentUser();
        $stage = ! empty($data['stage_id']) ? DB::table('lead_pipeline_stages')->find($data['stage_id']) : CalCom::defaultStage();
        $connection = self::mine($user->id) ?? $this->connections->getModel()->newInstance(['kind' => 'ingestion', 'provider' => 'cal_com', 'address' => (string) Str::uuid(), 'user_id' => $user->id]);
        $connection->credentials = ['api_key' => trim($data['api_key'])];
        $connection->status = 'connected';
        $connection->data = array_merge($connection->data ?? [], [
            'mode' => 'api', 'label' => 'Cal.com · '.($me['email'] ?? $me['username'] ?? $user->name), 'account_email' => $me['email'] ?? null, 'username' => $me['username'] ?? null,
            'pipeline_id' => $stage?->lead_pipeline_id, 'stage_id' => $stage?->id, 'followup_minutes' => 60, 'enabled' => true, 'last_error' => null,
        ]);
        $connection->save();
        AttributionService::audit('calcom.connected', 'connection', $connection->id);
        $count = rescue(fn () => $cal->sync($connection), 0);

        return back()->with('success', 'Cal.com connected. '.($count ? $count.' booking'.($count === 1 ? '' : 's').' coming into the CRM now; new ones follow every few minutes.' : 'New bookings come into the CRM every few minutes.'));
    }

    public function sync(CalCom $cal): RedirectResponse
    {
        $connection = self::mine($this->currentUser()->id);
        abort_unless($connection, 404);
        $count = $cal->sync($connection);
        $error = $connection->fresh()->data['last_error'] ?? null;

        return $error ? back()->withErrors(['api_key' => $error]) : back()->with('success', $count ? $count.' new or changed booking'.($count === 1 ? '' : 's').' synced.' : 'Up to date: no new bookings.');
    }

    public function disconnect(): RedirectResponse
    {
        $connection = self::mine($this->currentUser()->id);
        abort_unless($connection, 404);
        $connection->update(['credentials' => [], 'status' => 'disconnected', 'data' => array_merge($connection->data ?? [], ['enabled' => false])]);
        AttributionService::audit('calcom.disconnected', 'connection', $connection->id);

        return back()->with('success', 'Cal.com disconnected. Bookings already in the CRM stay.');
    }
}
