<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Platform\CalCom;
use Webkul\Workspace\Platform\Calendly;
use Webkul\Workspace\Platform\Timezones;
use Webkul\Workspace\Repositories\ConnectionRepository;

/**
 * Settings › Calendar apps: Google Calendar, Cal.com and Calendly side by side, each connected by its owner in a
 * few clicks. Also the "Book a meeting" picker on a lead's page, which books on whichever of these the person has.
 */
class CalendarAppsController extends Controller
{
    public function __construct(protected ConnectionRepository $connections) {}

    /** The person's own Calendly connection, if any. */
    public static function calendly(int $userId)
    {
        return app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'ingestion')->where('provider', 'calendly')
            ->where('user_id', $userId)->where('data->mode', 'api')->first();
    }

    public static function live($connection): bool
    {
        return $connection && $connection->status !== 'disconnected' && ! empty($connection->credentials);
    }

    public function index(): View
    {
        $user = $this->currentUser();
        $google = DB::table('workspace_connections')->where('kind', 'mailbox')->where('provider', 'google')->where('user_id', $user->id)->where('status', 'connected')->value('address');
        $stages = DB::table('lead_pipeline_stages')->join('lead_pipelines', 'lead_pipelines.id', '=', 'lead_pipeline_stages.lead_pipeline_id')
            ->orderBy('lead_pipelines.id')->orderBy('lead_pipeline_stages.sort_order')->get(['lead_pipeline_stages.id', 'lead_pipeline_stages.name', 'lead_pipelines.name as pipeline']);

        return view('workspace::settings.calendar-apps', [
            'google' => $google, 'calcom' => CalComController::mine($user->id), 'calendly' => self::calendly($user->id),
            'stages' => $stages, 'defaultStage' => CalCom::defaultStage(),
        ]);
    }

    public function connectCalendly(Calendly $calendly): RedirectResponse
    {
        $data = request()->validate(['token' => 'required|string|min:20|max:2000', 'stage_id' => 'nullable|integer|exists:lead_pipeline_stages,id']);
        $me = $calendly->verify(trim($data['token']));
        if (isset($me['error'])) {
            return back()->withErrors(['calendly' => $me['error']])->withFragment('calendly');
        }
        $user = $this->currentUser();
        $stage = ! empty($data['stage_id']) ? DB::table('lead_pipeline_stages')->find($data['stage_id']) : CalCom::defaultStage();
        $connection = self::calendly($user->id) ?? $this->connections->getModel()->newInstance(['kind' => 'ingestion', 'provider' => 'calendly', 'address' => (string) Str::uuid(), 'user_id' => $user->id]);
        $connection->credentials = ['token' => trim($data['token'])];
        $connection->status = 'connected';
        $connection->data = array_merge($connection->data ?? [], [
            'mode' => 'api', 'label' => 'Calendly · '.($me['email'] ?? $me['name'] ?? $user->name), 'account_email' => $me['email'] ?? null,
            'user_uri' => $me['uri'], 'scheduling_url' => $me['scheduling_url'] ?? null,
            'pipeline_id' => $stage?->lead_pipeline_id, 'stage_id' => $stage?->id, 'followup_minutes' => 60, 'enabled' => true, 'last_error' => null,
        ]);
        $connection->save();
        AttributionService::audit('calendly.connected', 'connection', $connection->id);
        $count = rescue(fn () => $calendly->sync($connection), 0);

        return redirect()->route('admin.workspace.calendar_apps.index')->with('success', 'Calendly connected. '.($count ? $count.' booking'.($count === 1 ? '' : 's').' coming into the CRM now; new ones follow every few minutes.' : 'New bookings come into the CRM every few minutes.'));
    }

    public function syncCalendly(Calendly $calendly): RedirectResponse
    {
        $connection = self::calendly($this->currentUser()->id);
        abort_unless(self::live($connection), 404);
        $count = $calendly->sync($connection);
        $error = $connection->fresh()->data['last_error'] ?? null;

        return $error ? back()->withErrors(['calendly' => $error]) : back()->with('success', $count ? $count.' new or changed booking'.($count === 1 ? '' : 's').' synced.' : 'Up to date: no new bookings.');
    }

    public function disconnectCalendly(): RedirectResponse
    {
        $connection = self::calendly($this->currentUser()->id);
        abort_unless($connection, 404);
        $connection->update(['credentials' => [], 'status' => 'disconnected', 'data' => array_merge($connection->data ?? [], ['enabled' => false])]);
        AttributionService::audit('calendly.disconnected', 'connection', $connection->id);

        return back()->with('success', 'Calendly disconnected. Bookings already in the CRM stay.');
    }

    /** What "Book a meeting" can offer this person for this lead: their connected apps, meeting types and the guests. */
    public function options(int $id, CalCom $cal, Calendly $calendly): JsonResponse
    {
        $organization = DB::table('organizations')->where('id', $id)->first(['id', 'user_id']) ?? abort(404);
        $this->ensureOwnerVisible($organization->user_id);
        $user = $this->currentUser();
        $guests = DB::table('persons')->where('organization_id', $id)->orderBy('id')->limit(20)->get(['id', 'name', 'emails'])
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'email' => collect(json_decode($p->emails ?? '[]', true))->pluck('value')->filter()->first()])
            ->filter(fn ($p) => $p['email'])->values();
        $apps = [];
        if (self::live($c = CalComController::mine($user->id))) {
            $apps[] = ['key' => 'cal_com', 'name' => 'Cal.com', 'inline' => true, 'types' => rescue(fn () => $cal->eventTypes($c), [], false)];
        }
        if (self::live($c = self::calendly($user->id))) {
            $types = rescue(fn () => $calendly->eventTypes($c), [], false);
            if (! $types && ! empty($c->data['scheduling_url'])) {
                $types = [['id' => 'page', 'title' => 'My booking page', 'minutes' => null, 'url' => $c->data['scheduling_url']]];
            }
            $apps[] = ['key' => 'calendly', 'name' => 'Calendly', 'inline' => false, 'types' => $types];
        }

        return response()->json(['apps' => $apps, 'guests' => $guests, 'setup' => route('admin.workspace.calendar_apps.index'),
            'timezone' => app(Timezones::class)->zoneFor($user->id)]);
    }

    /** Open Cal.com times for one meeting type. */
    public function slots(CalCom $cal): JsonResponse
    {
        $data = request()->validate(['event_type' => 'required|string|max:40', 'timezone' => 'required|timezone']);
        $connection = CalComController::mine($this->currentUser()->id);
        abort_unless(self::live($connection), 404);
        try {
            return response()->json(['days' => $cal->slots($connection, $data['event_type'], $data['timezone'])]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** Book on Cal.com for a contact of this lead; the booking then comes into the CRM like any other. */
    public function book(int $id, CalCom $cal): JsonResponse
    {
        $data = request()->validate(['event_type' => 'required|string|max:40', 'start' => 'required|date|after:now', 'person_id' => 'required|integer', 'timezone' => 'required|timezone']);
        $organization = DB::table('organizations')->where('id', $id)->first(['id', 'user_id']) ?? abort(404);
        $this->ensureOwnerVisible($organization->user_id);
        $person = DB::table('persons')->where('id', $data['person_id'])->where('organization_id', $id)->first(['name', 'emails']) ?? abort(404);
        $email = collect(json_decode($person->emails ?? '[]', true))->pluck('value')->filter()->first();
        abort_unless($email, 422, 'This contact has no email address.');
        $connection = CalComController::mine($this->currentUser()->id);
        abort_unless(self::live($connection), 404);
        try {
            $booking = $cal->book($connection, $data['event_type'], $data['start'], $person->name, $email, $data['timezone']);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        AttributionService::audit('calcom.booked', 'organization', $id, ['uid' => $booking['uid'] ?? null]);
        rescue(fn () => $cal->sync($connection));

        return response()->json(['message' => 'Booked. Cal.com is sending the invite, and the meeting is on your CRM calendar.', 'uid' => $booking['uid'] ?? null]);
    }
}
