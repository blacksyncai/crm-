<?php

namespace Webkul\Workspace\Tenancy;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Stripe\StripeClient;
use Throwable;
use Webkul\Workspace\Http\Controllers\Controller;

/** A workspace's subscription page, and the main CRM's list of self-serve workspaces. */
class BillingController extends Controller
{
    public function __construct(protected Tenancy $tenancy, protected SaasBilling $billing) {}

    protected function tenant(): object
    {
        $tenant = $this->tenancy->current();
        abort_unless($tenant, 404, 'Subscriptions apply to self-serve workspaces.');

        return $tenant;
    }

    public function index()
    {
        $tenant = $this->tenant();
        $notice = null;
        if (is_string($session = request('checkout')) && str_starts_with($session, 'cs_')) {
            try {
                $this->billing->completeCheckout($tenant, $session);
                $notice = 'Billing is set up. Thank you!';
            } catch (Throwable $exception) {
                report($exception);
                $notice = 'We could not confirm the checkout yet. Refresh in a minute.';
            }
        } else {
            rescue(fn () => $this->billing->sync($tenant), report: true);
        }
        $this->tenancy->refresh();
        $tenant = $this->tenancy->current();

        return view('workspace::subscription.index', [
            'tenant' => $tenant, 'notice' => $notice, 'usable' => $this->tenancy->usable($tenant), 'daysLeft' => $this->tenancy->trialDaysLeft($tenant),
            'canManage' => bouncer()->hasPermission('workspace.settings'), 'price' => SaasBilling::PRICE_CENTS / 100, 'configured' => $this->billing->configured(),
            'seats' => $this->billing->seats($tenant),
        ]);
    }

    public function checkout()
    {
        $tenant = $this->tenant();
        try {
            return redirect()->away($this->billing->checkout($tenant, route('admin.workspace.subscription.index')));
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('admin.workspace.subscription.index')->with('error', 'Checkout could not start. Please try again or contact support.');
        }
    }

    public function portal()
    {
        $tenant = $this->tenant();
        try {
            return redirect()->away($this->billing->portal($tenant, route('admin.workspace.subscription.index')));
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('admin.workspace.subscription.index')->with('error', 'The billing portal is not available right now.');
        }
    }

    /** Main CRM only: every self-serve workspace with its plan state. */
    public function tenants()
    {
        abort_unless($this->tenancy->isMain(), 404);
        $tenants = $this->tenancy->central()->table('workspace_tenants')->orderByDesc('id')->get();

        return view('workspace::subscription.tenants', ['tenants' => $tenants, 'mrr' => $tenants->where('status', 'active')->sum('seats') * SaasBilling::PRICE_CENTS / 100, 'stripeReady' => $this->billing->configured(), 'stripeSource' => $this->billing->keySource(), 'stripeSaved' => $this->billing->savedKey()]);
    }

    /** Main CRM only: save, replace or remove the Stripe secret key used for workspace subscriptions. */
    public function stripeKey()
    {
        abort_unless($this->tenancy->isMain(), 404);
        if (request()->boolean('remove')) {
            $this->billing->saveKey(null);

            return redirect()->route('admin.workspace.tenants.index')->with('success', 'Stripe key removed.');
        }
        $data = request()->validate(['stripe_key' => ['required', 'string', 'max:255', 'regex:/^(sk|rk)_(live|test)_[A-Za-z0-9]+$/']], ['stripe_key.regex' => 'Paste a Stripe secret key that starts with sk_live_ (or sk_test_ for testing).']);
        $key = trim($data['stripe_key']);
        try {
            $account = (new StripeClient(['api_key' => $key]))->accounts->retrieve();
        } catch (Throwable $exception) {
            throw ValidationException::withMessages(['stripe_key' => 'Stripe did not accept this key: '.Str::limit($exception->getMessage(), 160)]);
        }
        $this->billing->saveKey($key);
        $name = $account->settings->dashboard->display_name ?? $account->business_profile->name ?? $account->id;

        return redirect()->route('admin.workspace.tenants.index')->with('success', 'Stripe connected ('.$name.', '.(str_contains($key, '_live_') ? 'live' : 'test').' mode). New workspaces can now add billing.');
    }

    public function updateTenant(int $id)
    {
        abort_unless($this->tenancy->isMain(), 404);
        $data = request()->validate(['action' => 'required|in:suspend,resume,extend']);
        $tenant = $this->tenancy->central()->table('workspace_tenants')->find($id);
        abort_unless($tenant, 404);
        $values = match ($data['action']) {
            'suspend' => ['status' => 'suspended'],
            'resume' => ['status' => $tenant->stripe_subscription_id ? 'active' : 'trialing', 'billing_synced_at' => null],
            'extend' => ['status' => $tenant->stripe_subscription_id ? $tenant->status : 'trialing', 'trial_ends_at' => now()->max($tenant->trial_ends_at ?? now())->addDays(14)],
        };
        $this->tenancy->central()->table('workspace_tenants')->where('id', $id)->update($values + ['updated_at' => now()]);

        return redirect()->route('admin.workspace.tenants.index')->with('success', 'Workspace updated.');
    }
}
