<?php

namespace Webkul\Workspace\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Workspace\Models\Communication;
use Webkul\Workspace\Platform\CallOutcomes;
use Webkul\Workspace\Services\Plivo;

/**
 * The phone panel in the top bar: caller ID, auto-record, audio devices and a
 * dialer that calls from the browser or rings the rep's own phone first.
 */
class PhoneController extends Controller
{
    public function __construct(protected Plivo $plivo) {}

    /**
     * Who is calling: the contact, their company, owner, open deals and the last call, for the
     * incoming-call card. An unknown number (or one the CRM only filed as "Inbound +1…") is unknown.
     */
    public function caller()
    {
        $number = '+'.ltrim(preg_replace('/[^0-9]/', '', (string) request('number')), '+');
        abort_unless(preg_match('/^\+[1-9][0-9]{7,14}$/', $number), 422);
        $leadId = (int) request('lead');
        $userIds = $this->authorizedUserIds();
        $persons = DB::table('persons')->where('contact_numbers', 'like', '%'.addcslashes($number, '%_\\').'%')
            ->when($leadId, fn ($q) => $q->orderByRaw('organization_id = ? desc', [$leadId]))
            ->limit(5)->get(['id', 'name', 'organization_id', 'job_title', 'user_id']);
        $person = $persons->first();
        $orgId = $person->organization_id ?? ($leadId ?: null);
        $org = $orgId ? DB::table('organizations')->where('id', $orgId)->first(['id', 'name', 'user_id']) : null;
        if ($org && $userIds !== null && ! in_array($org->user_id, $userIds)) {
            $org = null;
            $person = null;
        }
        $unknown = ! $org || (str_starts_with((string) $org->name, 'Inbound ') && (! $person || $person->name === $number));
        if ($unknown) {
            $calls = DB::table('workspace_communications')->where('kind', 'call')->where(fn ($q) => $q->where('from_number', $number)->orWhere('to_number', $number))->count();

            return response()->json(['known' => false, 'number' => $number, 'previous_calls' => max(0, $calls - 1), 'lead_url' => $org ? route('admin.workspace.leads.view', $org->id) : null]);
        }
        $personIds = DB::table('persons')->where('organization_id', $org->id)->pluck('id');
        $deals = DB::table('leads')->join('lead_pipeline_stages as s', 's.id', '=', 'leads.lead_pipeline_stage_id')
            ->whereIn('leads.person_id', $personIds)->whereNotIn('s.code', ['won', 'lost'])
            ->orderByDesc('leads.lead_value')->limit(3)->get(['leads.title', 'leads.lead_value', 's.name as stage']);
        $last = Communication::query()->where('kind', 'call')->where('organization_id', $org->id)->orderByDesc('id')->skip(1)->first();
        $nextTask = DB::table('activities')->join('workspace_organization_activities as l', 'l.activity_id', '=', 'activities.id')
            ->where('l.organization_id', $org->id)->where('activities.is_done', 0)->whereNotNull('activities.schedule_from')
            ->orderBy('activities.schedule_from')->first(['activities.title', 'activities.schedule_from']);

        return response()->json([
            'known' => true, 'number' => $number,
            'name' => $person && $person->name !== $number ? $person->name : null,
            'title' => $person->job_title ?? null,
            'company' => $org->name,
            'owner' => DB::table('users')->where('id', $org->user_id)->value('name'),
            'lead_url' => route('admin.workspace.leads.view', $org->id),
            'deals' => $deals->map(fn ($d) => ['title' => $d->title, 'stage' => $d->stage, 'value' => $d->lead_value !== null ? '$'.number_format((float) $d->lead_value) : null])->all(),
            'last_call' => $last ? ['when' => $last->created_at?->diffForHumans(), 'outcome' => CallOutcomes::of($last)['label'] ?? null, 'summary' => $last->data['analysis']['summary'] ?? null] : null,
            'next_task' => $nextTask ? ['title' => $nextTask->title, 'at' => Carbon::parse($nextTask->schedule_from)->toIso8601String()] : null,
        ]);
    }

    public function state()
    {
        $user = $this->currentUser();
        if (! $this->plivo->configured()) {
            return response()->json(['configured' => false, 'settings_url' => route('admin.workspace.phone_numbers.index')]);
        }
        try {
            $all = Cache::remember('workspace-plivo-numbers', 300, fn () => $this->plivo->numbersWithRouting());
            $callerId = $this->plivo->preferences($user->id)['caller_id'];
            $numbers = array_values(array_filter($all, fn ($number) => $number['routing'] !== 'Voice agents' || $number['number'] === $callerId));
        } catch (ValidationException $exception) {
            $numbers = [];
        }

        return response()->json([
            'configured' => true,
            'numbers' => $numbers,
            'preferences' => $this->plivo->preferences($user->id),
            'settings_url' => route('admin.workspace.phone_numbers.index'),
        ]);
    }

    public function preferences()
    {
        $data = request()->validate([
            'caller_id' => ['sometimes', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'record' => 'sometimes|boolean',
            'mode' => 'sometimes|in:browser,bridge',
            'my_number' => ['sometimes', 'nullable', 'regex:/^\+[1-9][0-9]{7,14}$/'],
        ]);
        if (isset($data['caller_id']) && ! $this->plivo->owns($data['caller_id'])) {
            throw ValidationException::withMessages(['caller_id' => 'That number is not on your Plivo account.']);
        }
        if (array_key_exists('record', $data)) {
            $data['record'] = (bool) $data['record'];
        }

        return response()->json(['preferences' => $this->plivo->savePreferences($this->currentUser()->id, $data)]);
    }

    /** SIP credentials for the rep's own browser phone. */
    public function token()
    {
        $user = $this->currentUser();
        abort_unless($this->plivo->configured(), 422, 'Connect Plivo in Settings → Phone numbers first.');
        abort_unless($this->plivo->preferences($user->id)['caller_id'], 422, 'Pick a caller ID first.');

        return response()->json($this->plivo->endpointFor($user->id, $user->name))->header('Cache-Control', 'no-store');
    }

    /** Ring the rep's own phone, then connect the dialed number (no microphone needed). */
    public function dial()
    {
        $data = request()->validate([
            'to_number' => ['required', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'organization_id' => 'nullable|integer',
        ]);
        $user = $this->currentUser();
        $preferences = $this->plivo->preferences($user->id);
        abort_unless(! empty($preferences['my_number']), 422, 'Add your own phone number in the phone panel first.');

        $organizationId = (int) ($data['organization_id'] ?? 0);
        if (! $organizationId) {
            $people = app(PersonRepository::class)->getModel()->newQuery()->where('contact_numbers', 'like', '%"'.addcslashes($data['to_number'], '%_\\').'"%')->whereNotNull('organization_id')->limit(10)->get();
            $organizationId = $people->pluck('organization_id')->unique()->count() === 1
                ? (int) $people->first()->organization_id
                : (int) app(OrganizationRepository::class)->getModel()->newQuery()->firstOrCreate(['name' => 'Call to '.$data['to_number']], ['user_id' => $user->id])->id;
        }

        request()->merge([
            'kind' => 'call', 'to_number' => $data['to_number'], 'agent_number' => $preferences['my_number'],
            'record' => $preferences['record'], 'request_key' => (string) Str::uuid(),
        ]);

        return app(TelephonyController::class)->send($organizationId);
    }
}
