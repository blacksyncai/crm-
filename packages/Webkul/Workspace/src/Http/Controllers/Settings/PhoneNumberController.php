<?php

namespace Webkul\Workspace\Http\Controllers\Settings;

use Illuminate\Validation\ValidationException;
use Webkul\Workspace\Http\Controllers\Controller;
use Webkul\Workspace\Services\Connections;
use Webkul\Workspace\Services\Plivo;

/**
 * Pick the caller ID used for CRM calls and texts: one of the Plivo account's
 * numbers, or a new number found by area code and rented from here.
 */
class PhoneNumberController extends Controller
{
    public function __construct(protected Plivo $plivo, protected Connections $settings) {}

    public function index()
    {
        $data = request()->validate([
            'area_code' => ['nullable', 'regex:/^[0-9]{2,6}$/'],
            'country' => ['nullable', 'in:US,CA,GB,AU'],
        ]);
        $owned = [];
        $results = null;
        $error = null;
        if ($this->plivo->configured()) {
            try {
                $owned = $this->plivo->ownedNumbers();
                if (! empty($data['area_code'])) {
                    $results = $this->plivo->search($data['area_code'], $data['country'] ?? 'US');
                }
            } catch (ValidationException $exception) {
                $error = collect($exception->errors())->flatten()->first();
            }
        }

        return view('workspace::settings.phone-numbers', [
            'configured' => $this->plivo->configured(),
            'current' => $this->plivo->credentials()['from_number'] ?? null,
            'owned' => $owned,
            'results' => $results,
            'areaCode' => $data['area_code'] ?? '',
            'country' => $data['country'] ?? 'US',
            'error' => $error,
        ]);
    }

    public function select()
    {
        $data = request()->validate(['number' => ['required', 'regex:/^\+[1-9][0-9]{7,14}$/']]);
        if (! $this->plivo->owns($data['number'])) {
            throw ValidationException::withMessages(['number' => 'That number is not on your Plivo account.']);
        }
        $this->settings->saveSettings('plivo', ['from_number' => $data['number']]);

        return response()->json(['message' => 'Calls and texts now show '.$data['number'].'.']);
    }

    public function buy()
    {
        $data = request()->validate([
            'number' => ['required', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'confirm' => 'accepted',
        ]);
        $this->plivo->buy($data['number']);
        $this->settings->saveSettings('plivo', ['from_number' => $data['number']]);

        return response()->json(['message' => $data['number'].' is yours and is now your caller ID.']);
    }
}
