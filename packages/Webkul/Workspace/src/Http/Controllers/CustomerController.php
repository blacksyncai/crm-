<?php

namespace Webkul\Workspace\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Stripe\StripeClient;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Workspace\Jobs\SyncBilling;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Platform\CustomerLedger;
use Webkul\Workspace\Platform\RevenueMetrics;
use Webkul\Workspace\Platform\SquareBilling;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\CustomerRepository;

class CustomerController extends Controller
{
    public function index()
    {
        $finance = bouncer()->hasPermission('workspace.finance');
        $currency = strtoupper((string) config('app.currency', 'USD'));
        $query = CustomerLedger::query($this->authorizedUserIds());
        if (request('q')) {
            $query->where('o.name', 'like', '%'.addcslashes((string) request('q'), '%_\\').'%');
        }
        if (request('status') === 'live') {
            $query->whereNotIn('c.lifecycle', CustomerLedger::INACTIVE);
        } elseif (request('status') === 'risk') {
            $query->whereIn('c.lifecycle', CustomerLedger::AT_RISK);
        } elseif (in_array(request('status'), CustomerLedger::LIFECYCLES, true)) {
            $query->where('c.lifecycle', request('status'));
        }
        $sorts = ['name' => 'o.name', 'since' => 'c.started_at', 'updated' => 'c.updated_at', 'lifecycle' => 'c.lifecycle'] + ($finance ? ['mrr' => DB::raw(CustomerLedger::mrrSql()), 'cash' => DB::raw(CustomerLedger::cashSql())] : []);
        $sort = array_key_exists((string) request('sort'), $sorts) ? request('sort') : ($finance ? 'mrr' : 'updated');
        $dir = request('dir') === 'asc' ? 'asc' : (request('dir') === 'desc' ? 'desc' : ($sort === 'name' ? 'asc' : 'desc'));
        $customers = $query->orderBy($sorts[$sort], $dir)->orderBy('o.name')->paginate(50)->withQueryString();
        $customers->getCollection()->transform(fn ($row) => CustomerLedger::present($row));
        $organizations = $this->scopeOwned(app(OrganizationRepository::class)->getModel()->newQuery())->whereNotIn('id', DB::table('workspace_customers')->select('organization_id'))->orderBy('name')->limit(500)->get(['id', 'name']);

        return view('workspace::operations.customers', ['customers' => $customers, 'finance' => $finance, 'summary' => $finance ? CustomerLedger::summary($this->authorizedUserIds(), $currency) : null, 'sort' => $sort, 'dir' => $dir, 'organizations' => $organizations, 'canEdit' => bouncer()->hasPermission('workspace.edit'), 'canExport' => bouncer()->hasPermission('workspace.export'), 'import' => session('customer_import')]);
    }

    public function show(int $id, CustomerRepository $customers)
    {
        $customer = $customers->findOrFail($id);
        $org = app(OrganizationRepository::class)->with(['persons', 'user'])->findOrFail($customer->organization_id);
        $this->ensureOwnerVisible($org->user_id);
        $finance = bouncer()->hasPermission('workspace.finance');
        $subscriptions = DB::table('workspace_subscriptions')->where('customer_id', $id)->get();
        $receipts = $finance ? DB::table('workspace_receipts')->where('customer_id', $id)->latest('paid_at')->limit(100)->get() : collect();
        $payments = $finance ? DB::table('workspace_customer_payments as p')->leftJoin('users as u', 'u.id', '=', 'p.user_id')->where('p.customer_id', $id)->orderByDesc('p.paid_at')->orderByDesc('p.id')->limit(200)->get(['p.*', 'u.name as user_name']) : collect();
        $row = CustomerLedger::present(CustomerLedger::query(null)->where('c.id', $id)->first());
        $reasons = [];
        if ($subscriptions->where('status', 'past_due')->isNotEmpty() || $subscriptions->where('status', 'unpaid')->isNotEmpty()) {
            $reasons[] = 'Stripe reports a past-due or unpaid subscription.';
        }
        if ($subscriptions->contains(fn ($s) => $s->cancel_at_period_end)) {
            $reasons[] = 'A subscription is scheduled to cancel.';
        }
        if ($subscriptions->contains(fn ($s) => $s->period_end && Carbon::parse($s->period_end)->isBetween(now(), now()->addDays(14)))) {
            $reasons[] = 'A subscription period ends within 14 days.';
        }
        if (in_array($customer->lifecycle, CustomerLedger::AT_RISK, true)) {
            $reasons[] = 'Your team marked this customer '.str_replace('_', ' ', $customer->lifecycle).'.';
        }
        if ($row->effective_mrr_minor && $row->last_paid && $row->last_paid->lt(now()->subDays(45)) && ! in_array($customer->lifecycle, CustomerLedger::INACTIVE, true)) {
            $reasons[] = 'No payment recorded in the last 45 days.';
        }
        if ($customer->renews_at && $customer->renews_at->isBetween(now()->startOfDay(), now()->addDays(30))) {
            $reasons[] = 'Renews '.$customer->renews_at->format('M j').'.';
        }
        $health = $reasons ? 'Needs attention' : ($row->effective_mrr_minor && $row->last_paid ? 'Healthy' : 'Not enough data');

        return view('workspace::operations.customer', ['customer' => $customer, 'organization' => $org, 'row' => $row, 'subscriptions' => $subscriptions, 'receipts' => $receipts, 'payments' => $payments, 'health' => $health, 'reasons' => $reasons, 'finance' => $finance, 'canEdit' => bouncer()->hasPermission('workspace.edit'), 'trend' => $finance ? CustomerLedger::cashByMonth(null, $customer->currency ?: 'USD', 12, $id) : collect()]);
    }

    public function save(int $id, CustomerRepository $customers)
    {
        $customer = $customers->findOrFail($id);
        $org = DB::table('organizations')->find($customer->organization_id);
        $this->ensureOwnerVisible($org->user_id);
        $data = request()->validate([
            'customer_type' => ['sometimes', 'required', Rule::in(CustomerLedger::TYPES)],
            'lifecycle' => ['sometimes', 'required', Rule::in(CustomerLedger::LIFECYCLES)],
            'started_at' => 'sometimes|nullable|date_format:Y-m-d',
            'renews_at' => 'sometimes|nullable|date_format:Y-m-d',
            'notes' => 'sometimes|nullable|string|max:5000',
            'mrr' => ['sometimes', 'nullable', 'regex:/^\s*[$€£]?\s*[0-9][0-9,]*(\.[0-9]{1,2})?\s*$/'],
            'currency' => ['sometimes', 'required', 'regex:/^[A-Z]{3}$/'],
        ], ['mrr.regex' => 'Enter MRR as an amount, like 1500 or 1,500.00.']);
        if (array_key_exists('mrr', $data) || array_key_exists('currency', $data)) {
            abort_unless(bouncer()->hasPermission('workspace.finance'), 403, 'Finance permission is required to change MRR.');
        }
        if (array_key_exists('mrr', $data)) {
            $data['mrr_minor'] = CustomerLedger::toMinor($data['mrr']);
            unset($data['mrr']);
        }
        $customer->update($data);
        AttributionService::audit('customer.updated', 'customer', $id, array_diff_key($data, ['notes' => 1]));
        if (request()->expectsJson()) {
            $row = CustomerLedger::present(CustomerLedger::query(null)->where('c.id', $id)->first());

            return response()->json(['ok' => true, 'mrr' => CustomerLedger::money($row->effective_mrr_minor, $row->currency), 'mrr_source' => $row->mrr_source, 'lifecycle' => $customer->lifecycle, 'started_at' => $customer->started_at?->format('Y-m-d')]);
        }

        return back()->with('success', 'Customer saved. Stripe subscription state was not changed.');
    }

    public function storePayment(int $id, CustomerRepository $customers)
    {
        $customer = $customers->findOrFail($id);
        $this->ensureOwnerVisible(DB::table('organizations')->where('id', $customer->organization_id)->value('user_id'));
        $data = request()->validate([
            'amount' => ['required', 'regex:/^\s*[$€£]?\s*[0-9][0-9,]*(\.[0-9]{1,2})?\s*$/'],
            'paid_at' => 'required|date_format:Y-m-d|before_or_equal:'.now()->addDay()->toDateString(),
            'method' => ['nullable', Rule::in(CustomerLedger::METHODS)],
            'note' => 'nullable|string|max:255',
        ], ['amount.regex' => 'Enter the amount collected, like 1500 or 1,500.00.']);
        $minor = CustomerLedger::toMinor($data['amount']);
        if (! $minor) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above zero.']);
        }
        $paymentId = DB::table('workspace_customer_payments')->insertGetId(['customer_id' => $id, 'amount_minor' => $minor, 'currency' => $customer->currency ?: 'USD', 'paid_at' => $data['paid_at'], 'method' => $data['method'] ?? null, 'note' => $data['note'] ?? null, 'user_id' => $this->currentUser()->id, 'created_at' => now(), 'updated_at' => now()]);
        if (! $customer->started_at) {
            $customer->update(['started_at' => DB::table('workspace_customer_payments')->where('customer_id', $id)->min('paid_at')]);
        }
        AttributionService::audit('customer.payment_logged', 'customer', $id, ['payment_id' => $paymentId, 'amount_minor' => $minor]);

        return back()->with('success', CustomerLedger::money($minor, $customer->currency ?: 'USD').' payment logged for '.DB::table('organizations')->where('id', $customer->organization_id)->value('name').'.');
    }

    public function deletePayment(int $id, int $payment, CustomerRepository $customers)
    {
        $customer = $customers->findOrFail($id);
        $this->ensureOwnerVisible(DB::table('organizations')->where('id', $customer->organization_id)->value('user_id'));
        $row = DB::table('workspace_customer_payments')->where('customer_id', $id)->where('id', $payment)->first();
        abort_unless($row, 404);
        DB::table('workspace_customer_payments')->where('id', $payment)->delete();
        AttributionService::audit('customer.payment_deleted', 'customer', $id, ['payment_id' => $payment, 'amount_minor' => $row->amount_minor, 'paid_at' => $row->paid_at]);

        return back()->with('success', 'Payment removed.');
    }

    public function export()
    {
        $finance = bouncer()->hasPermission('workspace.finance');
        $header = array_merge(['Customer', 'Lifecycle', 'Type', 'Customer since', 'Renews'], $finance ? ['MRR', 'Currency', 'MRR source', 'Cash collected', 'Last payment'] : [], ['Owner', 'Notes']);
        $template = request()->boolean('template');
        $query = CustomerLedger::query($this->authorizedUserIds())->orderBy('o.name');
        $cell = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : $v;
        AttributionService::audit('customers.exported', 'customer', 0, ['template' => $template, 'finance_columns' => $finance]);

        return response()->streamDownload(function () use ($header, $template, $query, $finance, $cell) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $header, ',', '"', '');
            if ($template) {
                fputcsv($out, array_merge(['Example Co (replace me)', 'active', 'managed', now()->subMonths(3)->toDateString(), ''], $finance ? ['1500.00', 'USD', '', '4500.00', ''] : [], ['', '']), ',', '"', '');
            } else {
                $query->chunk(500, function ($rows) use ($out, $finance, $cell) {
                    foreach ($rows as $r) {
                        $r = CustomerLedger::present($r);
                        $values = array_merge([$r->name, $r->lifecycle, $r->customer_type, $r->started?->toDateString(), $r->renews?->toDateString()],
                            $finance ? [$r->effective_mrr_minor === null ? '' : number_format($r->effective_mrr_minor / 100, 2, '.', ''), $r->currency, $r->mrr_source ?? '', number_format($r->cash_minor / 100, 2, '.', ''), $r->last_paid?->toDateString()] : [],
                            [$r->owner_name, $r->notes]);
                        fputcsv($out, array_map($cell, $values), ',', '"', '');
                    }
                });
            }
            fclose($out);
        }, $template ? 'customers-template.csv' : 'customers-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Reads a CSV, matches rows to customers by company name and keeps a preview in the session. */
    public function importPreview()
    {
        request()->validate(['file' => 'required|file|max:5120|mimes:csv,txt']);
        $finance = bouncer()->hasPermission('workspace.finance');
        $handle = fopen(request()->file('file')->getRealPath(), 'r');
        $first = fgets($handle);
        rewind($handle);
        $delimiter = substr_count((string) $first, ';') > substr_count((string) $first, ',') ? ';' : (substr_count((string) $first, "\t") > substr_count((string) $first, ',') ? "\t" : ',');
        $header = fgetcsv($handle, 0, $delimiter, '"', '');
        if (! $header) {
            throw ValidationException::withMessages(['file' => 'The file is empty.']);
        }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $aliases = [
            'name' => ['customer', 'company', 'name', 'account', 'client', 'customer name', 'company name'],
            'lifecycle' => ['lifecycle', 'status', 'stage'],
            'customer_type' => ['type', 'customer type', 'plan type'],
            'started_at' => ['customer since', 'since', 'start date', 'started', 'started at', 'relationship started', 'signed'],
            'renews_at' => ['renews', 'renewal', 'renewal date', 'renews at'],
            'mrr' => ['mrr', 'monthly', 'monthly revenue', 'mrr (usd)', 'monthly recurring revenue'],
            'currency' => ['currency'],
            'cash' => ['cash collected', 'cash', 'collected', 'total collected', 'paid', 'total paid', 'revenue collected'],
            'notes' => ['notes', 'note', 'comments'],
        ];
        $map = [];
        foreach ($header as $i => $h) {
            $key = strtolower(trim((string) $h));
            foreach ($aliases as $field => $names) {
                if (! isset($map[$field]) && in_array($key, $names, true)) {
                    $map[$field] = $i;
                }
            }
        }
        if (! isset($map['name'])) {
            throw ValidationException::withMessages(['file' => 'Add a "Customer" column with the company name. Columns found: '.implode(', ', array_filter($header)).'.']);
        }
        $existing = CustomerLedger::query($this->authorizedUserIds())->get()->map(fn ($r) => CustomerLedger::present($r))->keyBy(fn ($r) => mb_strtolower(trim($r->name)));
        $companies = $this->scopeOwned(app(OrganizationRepository::class)->getModel()->newQuery())->get(['id', 'name'])->keyBy(fn ($o) => mb_strtolower(trim($o->name)));
        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false && count($rows) < 2000) {
            $line++;
            $get = fn ($f) => isset($map[$f]) ? trim((string) ($cells[$map[$f]] ?? '')) : '';
            $name = $get('name');
            if ($name === '' || str_ends_with($name, '(replace me)')) {
                continue;
            }
            $row = ['line' => $line, 'name' => $name, 'changes' => [], 'warnings' => []];
            $key = mb_strtolower($name);
            $customer = $existing[$key] ?? null;
            $row['customer_id'] = $customer?->id;
            $row['organization_id'] = $customer?->organization_id ?? ($companies[$key]->id ?? null);
            $row['action'] = $customer ? 'update' : ($row['organization_id'] ? 'add_customer' : 'create_company');
            $lifecycle = str_replace([' ', '-'], '_', strtolower($get('lifecycle')));
            if ($lifecycle !== '') {
                if (! in_array($lifecycle, CustomerLedger::LIFECYCLES, true)) {
                    $row['warnings'][] = 'Unknown lifecycle "'.$get('lifecycle').'" ignored.';
                } elseif ($customer?->lifecycle !== $lifecycle) {
                    $row['changes']['lifecycle'] = $lifecycle;
                }
            }
            $type = str_replace([' ', '-'], '_', strtolower($get('customer_type')));
            if ($type !== '') {
                if (! in_array($type, CustomerLedger::TYPES, true)) {
                    $row['warnings'][] = 'Unknown type "'.$get('customer_type').'" ignored.';
                } elseif ($customer?->customer_type !== $type) {
                    $row['changes']['customer_type'] = $type;
                }
            }
            foreach (['started_at', 'renews_at'] as $f) {
                if ($get($f) !== '') {
                    try {
                        $d = Carbon::parse($get($f))->toDateString();
                        if (! ($customer && $customer->{$f} && Carbon::parse($customer->{$f})->toDateString() === $d)) {
                            $row['changes'][$f] = $d;
                        }
                    } catch (\Throwable) {
                        $row['warnings'][] = 'Could not read the date "'.$get($f).'".';
                    }
                }
            }
            if ($get('notes') !== '' && $get('notes') !== ($customer->notes ?? null)) {
                $row['changes']['notes'] = mb_substr($get('notes'), 0, 5000);
            }
            if ($finance) {
                if ($get('currency') !== '' && preg_match('/^[A-Za-z]{3}$/', $get('currency')) && strtoupper($get('currency')) !== ($customer->currency ?? 'USD')) {
                    $row['changes']['currency'] = strtoupper($get('currency'));
                }
                if ($get('mrr') !== '') {
                    $mrr = CustomerLedger::toMinor($get('mrr'));
                    if ($mrr === null) {
                        $row['warnings'][] = 'Could not read MRR "'.$get('mrr').'".';
                    } elseif (! ($customer && $customer->effective_mrr_minor === $mrr)) {
                        $row['changes']['mrr_minor'] = $mrr;
                    }
                }
                if ($get('cash') !== '') {
                    $target = CustomerLedger::toMinor($get('cash'));
                    $current = $customer->cash_minor ?? 0;
                    if ($target === null) {
                        $row['warnings'][] = 'Could not read cash collected "'.$get('cash').'".';
                    } elseif ($target > $current) {
                        $row['changes']['payment_minor'] = $target - $current;
                    } elseif ($target < $current) {
                        $row['warnings'][] = 'Cash collected in the file is lower than what is recorded ('.CustomerLedger::money($current).'); payments were not changed.';
                    }
                }
            } elseif ($get('mrr') !== '' || $get('cash') !== '') {
                $row['warnings'][] = 'MRR and cash columns need finance permission and were ignored.';
            }
            if ($row['action'] === 'update' && ! $row['changes']) {
                $row['action'] = 'unchanged';
            }
            $rows[] = $row;
        }
        fclose($handle);
        if (! $rows) {
            throw ValidationException::withMessages(['file' => 'No customer rows were found in the file.']);
        }
        session(['customer_import' => ['token' => Str::random(24), 'file' => mb_substr(request()->file('file')->getClientOriginalName(), 0, 120), 'rows' => $rows, 'columns' => array_keys($map)]]);

        return redirect()->route('admin.workspace.customers.index', ['import' => 1]);
    }

    public function importApply(CustomerRepository $customers)
    {
        $import = session('customer_import');
        if (request('cancel')) {
            session()->forget('customer_import');

            return redirect()->route('admin.workspace.customers.index');
        }
        abort_unless($import && hash_equals($import['token'], (string) request('token')), 410, 'This import preview expired. Upload the file again.');
        $createCompanies = request()->boolean('create_companies');
        $finance = bouncer()->hasPermission('workspace.finance');
        $counts = ['updated' => 0, 'added' => 0, 'companies' => 0, 'payments' => 0, 'skipped' => 0];
        DB::transaction(function () use ($import, $createCompanies, $finance, $customers, &$counts) {
            foreach ($import['rows'] as $row) {
                if ($row['action'] === 'unchanged' || ($row['action'] === 'create_company' && ! $createCompanies)) {
                    $counts['skipped']++;

                    continue;
                }
                $orgId = $row['organization_id'];
                if ($row['action'] === 'create_company') {
                    Event::dispatch('contacts.organization.create.before');
                    $org = app(OrganizationRepository::class)->create(['entity_type' => 'organizations', 'name' => $row['name'], 'user_id' => $this->currentUser()->id]);
                    Event::dispatch('contacts.organization.create.after', $org);
                    $orgId = $org->id;
                    $counts['companies']++;
                } else {
                    $this->ensureOwnerVisible(DB::table('organizations')->where('id', $orgId)->value('user_id'));
                }
                $customer = $customers->getModel()->newQuery()->firstOrCreate(['organization_id' => $orgId], ['customer_type' => 'custom', 'lifecycle' => 'active', 'data' => ['origin' => 'csv_import']]);
                $customer->wasRecentlyCreated ? $counts['added']++ : $counts['updated']++;
                $changes = $row['changes'];
                $payment = $finance ? ($changes['payment_minor'] ?? null) : null;
                unset($changes['payment_minor']);
                if (! $finance) {
                    unset($changes['mrr_minor'], $changes['currency']);
                }
                if ($changes) {
                    $customer->update($changes);
                }
                if ($payment) {
                    DB::table('workspace_customer_payments')->insert(['customer_id' => $customer->id, 'amount_minor' => $payment, 'currency' => $customer->currency ?: 'USD', 'paid_at' => now()->toDateString(), 'method' => 'other', 'note' => 'CSV import: brings cash collected to the file total', 'user_id' => $this->currentUser()->id, 'created_at' => now(), 'updated_at' => now()]);
                    $counts['payments']++;
                }
            }
        });
        session()->forget('customer_import');
        AttributionService::audit('customers.imported', 'customer', 0, $counts + ['file' => $import['file']]);

        return redirect()->route('admin.workspace.customers.index')->with('success', sprintf('Import finished: %d updated, %d added as customers, %d new companies, %d payments logged, %d skipped.', $counts['updated'], $counts['added'], $counts['companies'], $counts['payments'], $counts['skipped']));
    }

    public function create(CustomerRepository $customers)
    {
        $data = request()->validate(['organization_id' => 'required_without:name|nullable|integer|exists:organizations,id', 'name' => 'required_without:organization_id|nullable|string|max:255', 'lifecycle' => ['nullable', Rule::in(CustomerLedger::LIFECYCLES)], 'mrr' => ['nullable', 'regex:/^\s*[$€£]?\s*[0-9][0-9,]*(\.[0-9]{1,2})?\s*$/'], 'started_at' => 'nullable|date_format:Y-m-d']);
        if (empty($data['organization_id'])) {
            $match = $this->scopeOwned(app(OrganizationRepository::class)->getModel()->newQuery())->whereRaw('lower(name) = ?', [mb_strtolower(trim($data['name']))])->first();
            if (! $match) {
                Event::dispatch('contacts.organization.create.before');
                $match = app(OrganizationRepository::class)->create(['entity_type' => 'organizations', 'name' => trim($data['name']), 'user_id' => $this->currentUser()->id]);
                Event::dispatch('contacts.organization.create.after', $match);
            }
            $data['organization_id'] = $match->id;
        }
        $org = DB::table('organizations')->find($data['organization_id']);
        $this->ensureOwnerVisible($org->user_id);
        $customer = $customers->getModel()->newQuery()->firstOrCreate(['organization_id' => $org->id], ['customer_type' => 'custom', 'lifecycle' => $data['lifecycle'] ?? 'active', 'started_at' => $data['started_at'] ?? now()->toDateString(), 'data' => ['origin' => 'manual']]);
        if (($data['mrr'] ?? null) !== null && bouncer()->hasPermission('workspace.finance')) {
            $customer->update(['mrr_minor' => CustomerLedger::toMinor($data['mrr'])]);
        }
        if (request()->boolean('stay')) {
            return back()->with('success', $org->name.' added to customers.');
        }

        return redirect()->route('admin.workspace.customers.show', $customer->id);
    }

    public function billing(ConnectionRepository $connections)
    {
        return view('workspace::operations.billing', ['connections' => $connections->getModel()->newQuery()->where('kind', 'billing')->where('status', '!=', 'disconnected')->get(), 'links' => DB::table('workspace_billing_links')->whereIn('connection_id', $connections->getModel()->newQuery()->where('kind', 'billing')->select('id'))->whereNull('customer_id')->limit(200)->get(), 'collected' => DB::table('workspace_receipts')->where('status', 'collected')->where('paid_at', '>=', now()->subDays(30))->selectRaw('connection_id, sum(amount_minor - refunded_minor) as net, count(*) as n')->groupBy('connection_id')->get()->keyBy('connection_id'), 'organizations' => $this->scopeOwned(app(OrganizationRepository::class)->getModel()->newQuery())->orderBy('name')->get(['id', 'name'])]);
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

    public function connectSquare(ConnectionRepository $connections)
    {
        $data = request()->validate(['access_token' => 'required|string|min:20|max:500', 'environment' => 'required|in:production,sandbox']);
        $merchant = app(SquareBilling::class)->verify($data['access_token'], $data['environment']);
        $connection = $connections->getModel()->newQuery()->where('kind', 'billing')->where('provider', 'square')->where('address', $merchant['id'])->first()
            ?? $connections->getModel()->newInstance(['kind' => 'billing', 'provider' => 'square', 'user_id' => $this->currentUser()->id, 'address' => $merchant['id']]);
        $connection->credentials = ['access_token' => $data['access_token']];
        $connection->data = ['enabled' => true, 'account_id' => $merchant['id'], 'name' => $merchant['name'], 'environment' => $data['environment'], 'initial_sync_complete' => false];
        $connection->status = 'queued';
        $connection->save();
        SyncBilling::dispatch($connection->id)->afterCommit();

        return back()->with('success', 'Square connected ('.$merchant['name'].'). Customers and the last 90 days of payments are syncing now.');
    }

    public function disconnectBilling(int $id, ConnectionRepository $connections)
    {
        $c = $connections->getModel()->newQuery()->where('kind', 'billing')->findOrFail($id);
        $c->update(['status' => 'disconnected', 'credentials' => [], 'data' => array_merge($c->data ?? [], ['enabled' => false])]);

        return back()->with('success', ucfirst($c->provider).' disconnected. Payments already synced stay on your customers.');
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
