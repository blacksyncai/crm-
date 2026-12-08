<?php

namespace Webkul\Workspace\Http\Controllers\Settings;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;
use Webkul\User\Repositories\UserRepository;
use Webkul\Workspace\Http\Controllers\Controller;
use Webkul\Workspace\Repositories\IntegrationRepository;
use Webkul\Workspace\Sync\Providers;
use Webkul\Workspace\Sync\SyncManager;

class IntegrationController extends Controller
{
    public function __construct(
        protected IntegrationRepository $integrationRepository,
        protected UserRepository $userRepository,
        protected SyncManager $syncManager
    ) {}

    /**
     * Connected CRMs and their sync history.
     */
    public function index(): View
    {
        $integrations = $this->integrationRepository->getModel()->newQuery()
            ->with(['user', 'runs' => fn ($query) => $query->limit(8)])
            ->orderBy('name')
            ->get();

        return view('workspace::settings.integrations', [
            'integrations' => $integrations,
            'providers' => Providers::all(),
            'users' => $this->userRepository->getModel()->newQuery()->where('status', 1)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Live status for the page's progress polling.
     */
    public function status(): JsonResponse
    {
        return response()->json([
            'integrations' => $this->integrationRepository->getModel()->newQuery()
                ->with(['runs' => fn ($query) => $query->limit(1)])
                ->get()
                ->map(fn ($integration) => [
                    'id' => $integration->id,
                    'status' => $integration->status,
                    'busy' => $integration->isBusy(),
                    'run' => ($run = $integration->runs->first()) ? [
                        'status' => $run->status,
                        'created' => $run->total('created'),
                        'updated' => $run->total('updated'),
                        'failed' => $run->total('failed'),
                    ] : null,
                ]),
        ]);
    }

    /**
     * Connect a CRM after checking its credentials, then start the first import.
     */
    public function store(): JsonResponse|RedirectResponse
    {
        $data = $this->validate(request(), [
            'provider' => ['required', 'string', Rule::in(array_keys(Providers::all()))],
            'name' => 'nullable|string|max:100',
            'user_id' => 'nullable|integer|exists:users,id',
            'auto_sync' => 'nullable|boolean',
        ]);

        $class = Providers::get($data['provider']);

        $credentials = $this->credentials($class, request()->all());

        $account = $this->check($data['provider'], $credentials);

        $integration = $this->integrationRepository->create([
            'provider' => $data['provider'],
            'name' => ($data['name'] ?? null) ?: $account,
            'credentials' => $credentials,
            'auto_sync' => request()->has('auto_sync') ? request()->boolean('auto_sync') : true,
            'status' => 'idle',
            'user_id' => $data['user_id'] ?? $this->currentUser()->id,
            'created_by' => $this->currentUser()->id,
        ]);

        $this->syncManager->start($integration, $this->currentUser()->id, true);

        return $this->done(trans('workspace::app.integrations.connected', ['name' => $integration->name]));
    }

    /**
     * Change an integration's name, default owner, schedule or credentials.
     */
    public function update(int $id): JsonResponse|RedirectResponse
    {
        $integration = $this->integrationRepository->findOrFail($id);

        $data = $this->validate(request(), [
            'name' => 'required|string|max:100',
            'user_id' => 'nullable|integer|exists:users,id',
            'auto_sync' => 'nullable|boolean',
        ]);

        $attributes = [
            'name' => $data['name'],
            'user_id' => $data['user_id'] ?? $integration->user_id,
            'auto_sync' => request()->boolean('auto_sync'),
        ];

        $fields = array_keys(Providers::get($integration->provider)::fields());

        $given = array_filter(request()->only($fields), fn ($value) => is_string($value) && trim($value) !== '');

        if ($given) {
            $credentials = $this->credentials(Providers::get($integration->provider), array_merge($integration->credentials ?? [], $given));

            $this->check($integration->provider, $credentials);

            $attributes['credentials'] = $credentials;
            $attributes['status'] = $integration->isBusy() ? $integration->status : 'idle';
            $attributes['last_error'] = null;
        }

        $integration->update($attributes);

        return $this->done(trans('workspace::app.integrations.updated'));
    }

    /**
     * Disconnect a CRM. Imported records stay.
     */
    public function destroy(int $id): JsonResponse|RedirectResponse
    {
        $integration = $this->integrationRepository->findOrFail($id);

        $integration->delete();

        return $this->done(trans('workspace::app.integrations.disconnected', ['name' => $integration->name]));
    }

    /**
     * Start a sync now.
     */
    public function sync(int $id): JsonResponse|RedirectResponse
    {
        $integration = $this->integrationRepository->findOrFail($id);

        $this->syncManager->start($integration, $this->currentUser()->id, request()->boolean('full'));

        return $this->done(trans('workspace::app.integrations.sync-started', ['name' => $integration->name]));
    }

    /**
     * The provider's declared credential fields from the request, trimmed.
     */
    protected function credentials(string $class, array $given): array
    {
        $credentials = [];

        foreach (array_keys($class::fields()) as $field) {
            $value = trim((string) ($given[$field] ?? ''));

            if ($value === '') {
                throw ValidationException::withMessages([
                    $field => trans('workspace::app.integrations.errors.required', ['field' => trans($class::fields()[$field])]),
                ]);
            }

            $credentials[$field] = $value;
        }

        return $credentials;
    }

    /**
     * Test credentials against the provider, as a validation error when they fail.
     */
    protected function check(string $provider, array $credentials): string
    {
        try {
            return Providers::make($provider, $credentials)->test();
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                array_key_first(Providers::get($provider)::fields()) => trans('workspace::app.integrations.errors.test-failed', ['error' => mb_substr($exception->getMessage(), 0, 300)]),
            ]);
        }
    }

    /**
     * Respond to the page's ajax forms or a plain form post.
     */
    protected function done(string $message): JsonResponse|RedirectResponse
    {
        if (request()->wantsJson()) {
            return response()->json(['message' => $message]);
        }

        session()->flash('success', $message);

        return redirect()->route('admin.workspace.settings.integrations.index');
    }
}
