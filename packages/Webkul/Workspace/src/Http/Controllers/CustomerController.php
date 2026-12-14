<?php

namespace Webkul\Workspace\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Stripe\StripeClient;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Workspace\Jobs\SyncBilling;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Platform\RevenueMetrics;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\CustomerRepository;

class CustomerController extends Controller
{
    public function index(CustomerRepository $customers)
    {
        $visible = DB::table('organizations')->when($this->authorizedUserIds() !== null, fn ($q) => $q->whereIn('user_id', $this->authorizedUserIds()))->select('id');
        $query = $customers->getModel()->newQuery()->join('organizations', 'organizations.id', '=', 'workspace_customers.organization_id')->whereIn('organizations.id', $visible)->select('workspace_customers.*', 'organizations.name');
        if (request('q')) {
            $query->where('organizations.name', 'like', '%'.addcslashes((string) request('q'), '%_\\').'%');
        }if (request('status')) {
            $query->where('workspace_customers.lifecycle', request('status'));
        }

        return view('workspace::operations.customers', ['customers' => $query->orderByDesc('workspace_customers.updated_at')->paginate(30)->withQueryString()]);
    }

    public function show(int $id, CustomerRepository $customers)
    {
        $customer = $customers->findOrFail($id);
        $org = app(OrganizationRepository::class)->with(['persons', 'user'])->findOrFail($customer->organization_id);
        $this->ensureOwnerVisible($org->user_id);
        $subscriptions = DB::table('workspace_subscriptions')->where('customer_id', $id)->get();
        $receipts = bouncer()->hasPermission('workspace.finance') ? DB::table('workspace_receipts')->where('customer_id', $id)->latest('paid_at')->limit(100)->get() : collect();
        $reasons = [];
        if ($subscriptions->where('status', 'past_due')->isNotEmpty() || $subscriptions->where('status', 'unpaid')->isNotEmpty()) {
            $reasons[] = 'Stripe reports a past-due or unpaid subscription.';
        }if ($subscriptions->contains(fn ($s) => $s->cancel_at_period_end)) {
            $reasons[] = 'A subscription is scheduled to cancel.';
        }if ($subscriptions->contains(fn ($s) => $s->period_end && Carbon::parse($s->period_end)->isBetween(now(), now()->addDays(14)))) {
            $reasons[] = 'A subscription period ends within 14 days.';
        }$health = $reasons ? 'Needs Attention' : 'Insufficient Data';

        return view('workspace::operations.customer', ['customer' => $customer, 'organization' => $org, 'subscriptions' => $subscriptions, 'receipts' => $receipts, 'health' => $health, 'reasons' => $reasons]);
    }

    public function save(int $id, CustomerRepository $customers)
    {
        $customer = $customers->findOrFail($id);
        $org = DB::table('organizations')->find($customer->organization_id);
        $this->ensureOwnerVisible($org->user_id);
        $data = request()->validate(['customer_type' => 'required|in:self_serve,managed,enterprise,pilot,trial,pay_as_you_go,custom', 'lifecycle' => 'required|in:trial,onboarding,active,paused,payment_issue,at_risk,cancellation_requested,churned,archived']);
        $customer->update($data);
        AttributionService::audit('customer.updated', 'customer', $id, $data);

        return back()->with('success', 'Customer relationship updated. Stripe subscription state was not changed.');
    }

    public function create(CustomerRepository $customers)
    {
        $data = request()->validate(['organization_id' => 'required|integer|exists:organizations,id']);
        $org = DB::table('organizations')->find($data['organization_id']);
        $this->ensureOwnerVisible($org->user_id);
        $customer = $customers->getModel()->newQuery()->firstOrCreate(['organization_id' => $org->id], ['customer_type' => 'custom', 'lifecycle' => 'onboarding', 'data' => ['origin' => 'manual']]);

        return redirect()->route('admin.workspace.customers.show', $customer->id);
    }

    public function billing(ConnectionRepository $connections)
    {
        return view('workspace::operations.billing', ['connections' => $connections->getModel()->newQuery()->where('kind', 'billing')->where('user_id', $this->currentUser()->id)->get(), 'links' => DB::table('workspace_billing_links')->whereIn('connection_id', $connections->getModel()->newQuery()->where('kind', 'billing')->where('user_id', $this->currentUser()->id)->select('id'))->whereNull('customer_id')->get(), 'organizations' => $this->scopeOwned(app(OrganizationRepository::class)->getModel()->newQuery())->orderBy('name')->get(['id', 'name'])]);
    }

    public function connectBilling(ConnectionRepository $connections)
    {
        $data = request()->validate(['api_key' => ['required', 'string', 'max:1000', 'regex:/^(rk|sk)_(test|live)_/'], 'webhook_secret' => 'required|string|min:20|max:200']);
        $client = new StripeClient(['api_key' => $data['api_key'], 'stripe_version' => '2026-11-18.endive']);
        try {
            $account = $client->accounts->retrieve();
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['api_key' => 'Stripe authentication or account-read permission failed. Use a restricted read-only key with required Billing read access.']);
        }$existing = $connections->getModel()->newQuery()->where('kind', 'billing')->where('provider', 'stripe')->where('user_id', $this->currentUser()->id)->where('address', $account->id)->first();
        $connection = $existing ?? $connections->getModel()->newInstance(['kind' => 'billing', 'provider' => 'stripe', 'user_id' => $this->currentUser()->id, 'address' => $account->id]);
        $connection->credentials = $data;
        $connection->data = ['enabled' => true, 'account_id' => $account->id, 'initial_sync_complete' => false, 'sync_topic' => 'customers'];
        $connection->status = 'queued';
        $connection->save();
        SyncBilling::dispatch($connection->id)->afterCommit();

        return back()->with('success', 'Stripe authenticated. Read-only billing synchronization queued.');
    }

    public function syncBilling(int $id, ConnectionRepository $connections)
    {
        $c = $connections->getModel()->newQuery()->where('kind', 'billing')->where('user_id', $this->currentUser()->id)->findOrFail($id);
        SyncBilling::dispatch($c->id)->afterCommit();

        return back()->with('success', 'Billing sync queued.');
    }

    public function linkBilling(int $id)
    {
        $data = request()->validate(['organization_id' => 'required|integer|exists:organizations,id']);
        $link = DB::table('workspace_billing_links')->find($id);
        abort_unless($link, 404);
        $connection = app(ConnectionRepository::class)->findOrFail($link->connection_id);
        abort_unless($connection->user_id === $this->currentUser()->id, 403);
        $org = DB::table('organizations')->find($data['organization_id']);
        $this->ensureOwnerVisible($org->user_id);
        DB::transaction(function () use ($link, $org) {
            $customer = app(CustomerRepository::class)->getModel()->newQuery()->firstOrCreate(['organization_id' => $org->id], ['customer_type' => 'self_serve', 'lifecycle' => 'onboarding']);
            DB::table('workspace_billing_links')->where('id', $link->id)->update(['customer_id' => $customer->id, 'status' => 'linked', 'updated_at' => now()]);
            foreach (['workspace_subscriptions', 'workspace_receipts'] as $table) {
                DB::table($table)->where('connection_id', $link->connection_id)->where('external_customer_id', $link->external_customer_id)->update(['customer_id' => $customer->id]);
            }AttributionService::audit('billing.customer_linked', 'customer', $customer->id, ['external_customer_id' => $link->external_customer_id]);
        });

        return back()->with('success', 'Stripe customer linked.');
    }

    public function revenue(RevenueMetrics $metrics)
    {
        $data = request()->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'currency' => ['nullable', 'regex:/^[A-Z]{3}$/']]);
        $from = ! empty($data['from']) ? Carbon::parse($data['from'])->startOfDay() : now()->startOfMonth();
        $to = ! empty($data['to']) ? Carbon::parse($data['to'])->endOfDay() : now();

        return view('workspace::operations.revenue', ['metrics' => $metrics->data($this->authorizedUserIds(), $from, $to, $data['currency'] ?? config('app.currency', 'USD'))]);
    }
}
