<?php

namespace Webkul\Workspace\Http\Controllers\Settings;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Workspace\Http\Controllers\Controller;
use Webkul\Workspace\Platform\ContactIdentity;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Services\A2pRegistration;
use Webkul\Workspace\Services\Connections;
use Webkul\Workspace\Services\TextAutomations;
use Webkul\Workspace\Services\Twilio;

/**
 * Settings → Texting: connect the workspace's own Twilio account, pick the number texts come from,
 * and register for A2P 10DLC so carriers deliver them. Twilio bills the client directly.
 */
class TextingController extends Controller
{
    public function __construct(protected Twilio $twilio, protected A2pRegistration $a2p, protected Connections $connections) {}

    public function index()
    {
        $numbers = [];
        $profiles = [];
        $error = null;
        if ($this->twilio->configured()) {
            try {
                $numbers = $this->twilio->numbers();
                $profiles = $this->a2p->existingProfiles();
            } catch (ValidationException $e) {
                $error = collect($e->errors())->flatten()->first();
            }
        }
        $record = $this->a2p->record();
        $form = $record['form'] + $this->defaults();
        $settings = $this->twilio->settings();
        $week = DB::table('workspace_communications')->where('kind', 'sms')->where('created_at', '>=', now()->subDays(7));

        return view('workspace::settings.texting', [
            'connected' => $this->twilio->configured(), 'account' => $settings['friendly_name'] ?? null, 'sid' => $settings['account_sid'] ?? null,
            'from' => $settings['from_number'] ?? null, 'service' => $settings['messaging_service_sid'] ?? null,
            'numbers' => $numbers, 'profiles' => $profiles, 'error' => $error, 'record' => $record, 'form' => $form,
            'checks' => $record['id'] ? $this->a2p->preflight($form, false) : [], 'timeline' => $this->a2p->timeline($record),
            'stats' => ['sent' => (clone $week)->where('direction', '!=', 'incoming')->count(), 'received' => (clone $week)->where('direction', 'incoming')->count(),
                'failed' => (clone $week)->whereIn('status', ['failed', 'undelivered'])->count(), 'optouts' => DB::table('workspace_suppressions')->where('kind', 'phone')->where('reason', 'like', 'Replied % by text')->count()],
            'industries' => A2pRegistration::INDUSTRIES, 'types' => A2pRegistration::BUSINESS_TYPES, 'positions' => A2pRegistration::POSITIONS, 'usecases' => A2pRegistration::USECASES,
            'auto' => app(TextAutomations::class)->settings(), 'templates' => app(TextAutomations::class)->templates(),
            'locked' => in_array($record['status'], ['in_review', 'approved', 'submitting'], true), 'trial' => ($settings['account_type'] ?? '') === 'Trial',
        ]);
    }

    /** Sensible starting values from the workspace's own setup, so most of the form is filled already. */
    protected function defaults(): array
    {
        $user = $this->currentUser();
        $onboarding = DB::table('workspace_records')->where('kind', 'onboarding')->orderByDesc('status')->orderBy('id')->first();
        $name = (string) ($onboarding->title ?? '');
        $site = (string) (json_decode((string) ($onboarding->data ?? '{}'), true)['website'] ?? '');
        $realEstate = (bool) config('workspace.real_estate.enabled');

        return ['business_name' => $name, 'website' => preg_match('~^https?://~', $site) ? preg_replace('~^http://~', 'https://', $site) : ($site ? 'https://'.$site : ''), 'industry' => $realEstate ? 'REAL_ESTATE' : '', 'company_type' => 'private', 'brand_type' => 'low_volume', 'usecase' => 'LOW_VOLUME',
            'rep_first' => strtok((string) $user->name, ' ') ?: '', 'rep_last' => trim(strstr((string) $user->name, ' ') ?: ''), 'rep_email' => (string) $user->email, 'rep_position' => 'CEO', 'rep_title' => 'Owner'];
    }

    public function connect()
    {
        $data = request()->validate(['account_sid' => 'required|string|max:64', 'auth_token' => 'required|string|min:16|max:128']);
        $sid = trim($data['account_sid']);
        $account = $this->twilio->verify($sid, trim($data['auth_token']));
        $this->connections->saveSettings('twilio', ['account_sid' => $sid, 'auth_token' => trim($data['auth_token']), 'friendly_name' => $account['name'], 'account_type' => $account['type']]);

        return redirect()->route('admin.workspace.texting.index')->with('success', 'Twilio connected: '.$account['name'].($account['type'] === 'Trial' ? '. This is a trial account: it can only text numbers you verify in Twilio until you upgrade.' : '.'));
    }

    public function disconnect()
    {
        $model = app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'settings')->where('provider', 'twilio')->first();
        $model?->delete();

        return redirect()->route('admin.workspace.texting.index')->with('success', 'Twilio disconnected. Texts go back to the default provider. Your Twilio account and numbers are unchanged.');
    }

    public function number()
    {
        $data = request()->validate(['number' => ['required', 'regex:/^\+[1-9][0-9]{7,14}$/']]);
        $number = $this->twilio->owns($data['number']);
        if (! $number || ! $number['sms']) {
            throw ValidationException::withMessages(['number' => 'That number is not on your Twilio account, or it cannot send texts.']);
        }
        $this->twilio->routeInbound($number['sid']);
        $this->connections->saveSettings('twilio', ['from_number' => $number['number']]);

        return back()->with('success', 'Texts now go out from '.$number['number'].', and replies land in Conversations.');
    }

    public function test()
    {
        $data = request()->validate(['to' => ['required', 'regex:/^\+1[0-9]{10}$/']]);
        abort_unless($this->twilio->sends(), 422, 'Pick a sender number first.');
        $response = $this->twilio->send($data['to'], 'Test from your CRM: texting through Twilio works. Reply STOP to opt out.');
        if (! $response->successful()) {
            throw ValidationException::withMessages(['to' => (string) ($response->json('message') ?? 'Twilio did not send it.')]);
        }

        return back()->with('success', 'Test text sent to '.$data['to'].'. Unregistered numbers may be filtered by carriers until A2P is approved.');
    }

    public function save()
    {
        $record = $this->a2p->record();
        abort_if(in_array($record['status'], ['in_review', 'approved', 'submitting'], true), 422, 'This registration is with Twilio now. It can be edited if Twilio asks for changes.');
        $form = request()->validate(array_fill_keys(A2pRegistration::FIELDS, 'nullable|string|max:1600'));
        foreach (['has_links', 'has_phone'] as $flag) {
            $form[$flag] = request()->boolean($flag) ? '1' : '';
        }
        $form['rep_phone'] = ContactIdentity::phone($form['rep_phone'] ?? '') ?: ($form['rep_phone'] ?? '');
        $record = $this->a2p->saveForm($form, $this->currentUser()->id);
        $checks = $this->a2p->preflight($record['form'], request()->boolean('deep'));

        return response()->json(['checks' => $checks, 'ready' => ! array_filter($checks, fn ($c) => $c['level'] === 'fix'), 'message' => 'Saved.']);
    }

    public function draft()
    {
        return response()->json(A2pRegistration::draft(request()->only(['business_name', 'website', 'industry'])));
    }

    public function submit()
    {
        request()->validate(['fees' => 'accepted'], ['fees.accepted' => 'Tick the box to confirm Twilio may charge your account the registration fees.']);
        abort_unless($this->twilio->sends(), 422, 'Connect Twilio and pick your texting number first.');
        $problems = array_filter($this->a2p->preflight($this->a2p->record()['form']), fn ($c) => $c['level'] === 'fix');
        if ($problems) {
            throw ValidationException::withMessages(['a2p' => reset($problems)['message']]);
        }
        $record = $this->a2p->submit($this->currentUser()->id);

        return redirect()->route('admin.workspace.texting.index')->with($record['error'] ? 'error' : 'success', $record['error'] ?: 'Submitted to Twilio. We check the status every hour; the campaign is filed automatically once your brand is approved.');
    }

    public function refresh()
    {
        $this->a2p->refresh();

        return back()->with('success', 'Status updated from Twilio.');
    }

    public function automations()
    {
        $data = request()->validate(['missed_text' => 'nullable|string|max:480']);
        $on = request()->boolean('missed_on');
        if ($on && ! preg_match('/stop/i', (string) ($data['missed_text'] ?? TextAutomations::MISSED_DEFAULT))) {
            throw ValidationException::withMessages(['missed_text' => 'Keep "Reply STOP to opt out" in the automatic text. Carriers require it.']);
        }
        app(TextAutomations::class)->save($on, (string) ($data['missed_text'] ?? ''));

        return back()->with('success', $on ? 'Missed-call text-back is on.' : 'Missed-call text-back is off.');
    }

    public function storeTemplate()
    {
        $data = request()->validate(['title' => 'required|string|max:80', 'body' => 'required|string|max:1600']);
        DB::table('workspace_records')->insert(['kind' => 'sms_template', 'title' => $data['title'], 'status' => 'active', 'user_id' => $this->currentUser()->id,
            'data' => json_encode(['body' => $data['body']]), 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'Template saved. It shows up in the Text box on every lead.');
    }

    public function deleteTemplate(int $id)
    {
        DB::table('workspace_records')->where('kind', 'sms_template')->where('id', $id)->delete();

        return back()->with('success', 'Template removed.');
    }

    /** After Twilio asks for changes: unlock the form, keeping every id Twilio already made. */
    public function reopen()
    {
        $record = $this->a2p->record();
        abort_unless(in_array($record['status'], ['needs_attention', 'rejected'], true), 422);
        DB::table('workspace_records')->where('id', $record['id'])->update(['status' => 'draft', 'updated_at' => now()]);

        return back();
    }
}
