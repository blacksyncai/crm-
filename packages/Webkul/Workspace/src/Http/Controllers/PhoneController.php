<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Workspace\Services\Plivo;

/**
 * The phone panel in the top bar: caller ID, auto-record, audio devices and a
 * dialer that calls from the browser or rings the rep's own phone first.
 */
class PhoneController extends Controller
{
    public function __construct(protected Plivo $plivo) {}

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
