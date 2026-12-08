<?php

namespace Webkul\Workspace\Http\Controllers\Settings;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Webkul\Workspace\Http\Controllers\Controller;
use Webkul\Workspace\Notifications\Notifier;
use Webkul\Workspace\Repositories\NotificationSettingRepository;

class NotificationSettingsController extends Controller
{
    public function __construct(protected NotificationSettingRepository $settingRepository) {}

    /**
     * The signed-in user's notification preferences.
     */
    public function edit(): View
    {
        $settings = $this->settingRepository->find($this->currentUser()->id);

        return view('workspace::settings.notifications', [
            'types' => array_keys(Notifier::TYPES),
            'muted' => $settings?->muted_types ?? [],
            'emailEnabled' => $settings?->email_enabled ?? true,
            'mailAvailable' => Notifier::mailEnabled(),
        ]);
    }

    /**
     * Save notification preferences.
     */
    public function update(): JsonResponse|RedirectResponse
    {
        $types = array_keys(Notifier::TYPES);

        $enabled = array_values(array_intersect($types, array_keys(array_filter((array) request('types', []), fn ($value) => (bool) $value))));

        $this->settingRepository->getModel()->newQuery()->updateOrCreate(
            ['user_id' => $this->currentUser()->id],
            [
                'email_enabled' => request()->boolean('email_enabled'),
                'muted_types' => array_values(array_diff($types, $enabled)),
            ]
        );

        if (request()->wantsJson()) {
            return response()->json(['message' => trans('workspace::app.settings.notifications.saved')]);
        }

        session()->flash('success', trans('workspace::app.settings.notifications.saved'));

        return redirect()->route('admin.workspace.settings.notifications.edit');
    }
}
