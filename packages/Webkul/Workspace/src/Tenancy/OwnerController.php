<?php

namespace Webkul\Workspace\Tenancy;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use Webkul\Workspace\Mail\InvitationMail;
use Webkul\Workspace\Repositories\InvitationRepository;

/**
 * BlackSync owner console: every workspace, a way to create one for a client, and a way to step inside a workspace
 * (as its owner) to set it up before the client is invited, then come back. Main CRM admins only. Sends nothing.
 */
class OwnerController extends Controller
{
    public const RETURN_KEY = 'workspace_owner_return';

    public function __construct(protected Tenancy $tenancy) {}

    /** Only the BlackSync owners listed in workspace.owner_emails, signed in to the main CRM as a full admin. */
    public static function allowed(): bool
    {
        $user = auth()->guard('user')->user();

        return $user && $user->role?->permission_type === 'all' && app(Tenancy::class)->isMain()
            && in_array(mb_strtolower((string) $user->email), (array) config('workspace.owner_emails', []), true);
    }

    protected function ensureOwner(): void
    {
        abort_unless(self::allowed(), 404);
    }

    public function index()
    {
        $this->ensureOwner();
        $industries = require __DIR__.'/../Config/onboarding.php';
        $tenants = $this->tenancy->central()->table('workspace_tenants')->orderByDesc('id')->get()->map(function ($t) use ($industries) {
            $data = json_decode((string) $t->data, true) ?: [];
            $t->industry = $industries[$data['onboarding']['industry'] ?? '']['name'] ?? ($data['onboarding']['custom_industry'] ?? null);
            $t->created_by_owner = ! empty($data['created_by_owner']);
            $t->members = $this->tenancy->central()->table('workspace_tenant_members')->where('tenant_id', $t->id)->pluck('email')->all();
            $t->stats = null;
            if ($t->ready_at && ! in_array($t->status, ['failed', 'deleted'], true)) {
                try {
                    $t->stats = $this->tenancy->run($t, fn () => ['users' => DB::table('users')->where('status', 1)->count(), 'companies' => DB::table('organizations')->count(),
                        'deals' => DB::table('leads')->count(), 'pipelines' => DB::table('lead_pipelines')->orderByDesc('is_default')->pluck('name')->all(),
                        'last_activity' => DB::table('activities')->max('created_at')]);
                } catch (Throwable $e) {
                    Log::warning('Owner console could not read workspace '.$t->slug.': '.$e->getMessage());
                }
            }

            return $t;
        });

        $q = trim((string) request('q'));

        return view('workspace::owner.index', ['tenants' => $tenants, 'industries' => $industries, 'q' => $q, 'results' => mb_strlen($q) >= 2 ? $this->searchAll($q, $tenants) : null]);
    }

    /** Find people and companies by name, email or phone in every workspace, BlackSync's own included. Read only. */
    protected function searchAll(string $q, $tenants): array
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
        $find = fn () => [
            'people' => DB::table('persons as p')->leftJoin('organizations as o', 'o.id', '=', 'p.organization_id')
                ->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('p.emails', 'like', $like)->orWhere('p.contact_numbers', 'like', $like))
                ->orderByDesc('p.id')->limit(10)->get(['p.id', 'p.name', 'p.emails', 'p.contact_numbers', 'o.name as company'])
                ->map(fn ($r) => self::person($r))->all(),
            'companies' => DB::table('organizations')->where('name', 'like', $like)->orderByDesc('id')->limit(5)->get(['id', 'name'])->all(),
        ];
        $groups = [];
        $main = $find();
        if ($main['people'] || $main['companies']) {
            $groups[] = ['name' => 'BlackSync (main)', 'id' => null] + $main;
        }
        foreach ($tenants as $t) {
            if (! $t->stats) {
                continue;
            }
            try {
                $found = $this->tenancy->run($t, $find);
            } catch (Throwable $e) {
                Log::warning('Owner search could not read workspace '.$t->slug.': '.$e->getMessage());

                continue;
            }
            if ($found['people'] || $found['companies']) {
                $groups[] = ['name' => $t->name, 'id' => $t->id] + $found;
            }
        }

        return $groups;
    }

    /** A person row with its first email and phone pulled out of the JSON columns. */
    protected static function person(object $r): object
    {
        $first = fn ($json) => collect(json_decode((string) $json, true) ?: [])->pluck('value')->filter()->first();
        $r->email = $first($r->emails ?? null);
        $r->phone = $first($r->contact_numbers ?? null);
        unset($r->emails, $r->contact_numbers);

        return $r;
    }

    public const TABS = ['overview' => 'Overview', 'team' => 'Team', 'contacts' => 'Contacts', 'companies' => 'Companies', 'deals' => 'Deals', 'activity' => 'Activity'];

    /** One workspace, read only: who is in it, its contacts, companies, deals, pipelines and what happened lately. */
    public function show(int $id)
    {
        $this->ensureOwner();
        $tenant = $this->tenancy->central()->table('workspace_tenants')->find($id) ?? abort(404);
        $tab = array_key_exists((string) request('tab'), self::TABS) ? request('tab') : 'overview';
        $q = trim((string) request('q'));
        $page = max(1, (int) request('page', 1));
        $per = 50;
        $industries = require __DIR__.'/../Config/onboarding.php';
        $data = json_decode((string) $tenant->data, true) ?: [];
        $tenant->industry = $industries[$data['onboarding']['industry'] ?? '']['name'] ?? ($data['onboarding']['custom_industry'] ?? null);
        $tenant->members = $this->tenancy->central()->table('workspace_tenant_members')->where('tenant_id', $tenant->id)->orderBy('id')->get();
        $open = $tenant->ready_at && ! in_array($tenant->status, ['failed', 'deleted', 'provisioning'], true);
        $view = null;
        $error = null;
        if ($open) {
            try {
                $view = $this->tenancy->run($tenant, fn () => $this->readWorkspace($tab, $q, $page, $per));
            } catch (Throwable $e) {
                Log::warning('Owner console could not read workspace '.$tenant->slug.': '.$e->getMessage());
                $error = 'Could not read this workspace right now.';
            }
        }

        return view('workspace::owner.show', compact('tenant', 'tab', 'q', 'page', 'per', 'view', 'error', 'open') + ['tabs' => self::TABS]);
    }

    protected function readWorkspace(string $tab, string $q, int $page, int $per): array
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
        $out = ['counts' => [
            'users' => DB::table('users')->where('status', 1)->count(),
            'contacts' => DB::table('persons')->count(),
            'companies' => DB::table('organizations')->count(),
            'deals' => DB::table('leads')->count(),
            'open_tasks' => DB::table('activities')->where('is_done', 0)->count(),
        ], 'last_activity' => DB::table('activities')->max('created_at')];
        $rows = null;
        $total = 0;
        switch ($tab) {
            case 'overview':
                $out['pipelines'] = DB::table('lead_pipelines')->orderByDesc('is_default')->orderBy('id')->get(['id', 'name', 'is_default'])->map(function ($p) {
                    $p->stages = DB::table('lead_pipeline_stages as s')->leftJoin('leads as l', 'l.lead_pipeline_stage_id', '=', 's.id')
                        ->where('s.lead_pipeline_id', $p->id)->groupBy('s.id', 's.name', 's.sort_order')->orderBy('s.sort_order')
                        ->get(['s.name', DB::raw('COUNT(l.id) as deals'), DB::raw('COALESCE(SUM(l.lead_value), 0) as value')]);

                    return $p;
                });
                // Which apps are hooked up. Kinds and providers only: no addresses' secrets or credentials.
                $out['connections'] = DB::getSchemaBuilder()->hasTable('workspace_connections')
                    ? DB::table('workspace_connections')->orderBy('kind')->get(['kind', 'provider', 'address', 'status', 'synced_at']) : collect();
                break;
            case 'team':
                $rows = DB::table('users as u')->leftJoin('roles as r', 'r.id', '=', 'u.role_id')->orderByDesc('u.status')->orderBy('u.id')
                    ->get(['u.id', 'u.name', 'u.email', 'u.status', 'u.view_permission', 'u.created_at', 'r.name as role']);
                $out['invites'] = DB::getSchemaBuilder()->hasTable('workspace_invitations')
                    ? DB::table('workspace_invitations')->whereNull('accepted_at')->orderByDesc('id')->get(['email', 'expires_at', 'created_at']) : collect();
                break;
            case 'contacts':
                $query = DB::table('persons as p')->leftJoin('organizations as o', 'o.id', '=', 'p.organization_id')->leftJoin('users as u', 'u.id', '=', 'p.user_id')
                    ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('p.emails', 'like', $like)->orWhere('p.contact_numbers', 'like', $like)->orWhere('o.name', 'like', $like)));
                $total = (clone $query)->count();
                $rows = $query->orderByDesc('p.id')->offset(($page - 1) * $per)->limit($per)
                    ->get(['p.id', 'p.name', 'p.emails', 'p.contact_numbers', 'p.job_title', 'p.created_at', 'o.name as company', 'u.name as owner'])->map(fn ($r) => self::person($r));
                break;
            case 'companies':
                $query = DB::table('organizations as o')->when($q !== '', fn ($w) => $w->where('o.name', 'like', $like));
                $total = (clone $query)->count();
                $rows = $query->orderByDesc('o.id')->offset(($page - 1) * $per)->limit($per)
                    ->get(['o.id', 'o.name', 'o.created_at', DB::raw('(SELECT COUNT(*) FROM persons p WHERE p.organization_id = o.id) as people')]);
                break;
            case 'deals':
                $query = DB::table('leads as l')->leftJoin('lead_pipeline_stages as s', 's.id', '=', 'l.lead_pipeline_stage_id')->leftJoin('lead_pipelines as p', 'p.id', '=', 'l.lead_pipeline_id')
                    ->leftJoin('persons as pe', 'pe.id', '=', 'l.person_id')->leftJoin('users as u', 'u.id', '=', 'l.user_id')
                    ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('l.title', 'like', $like)->orWhere('pe.name', 'like', $like)));
                $total = (clone $query)->count();
                $rows = $query->orderByDesc('l.id')->offset(($page - 1) * $per)->limit($per)
                    ->get(['l.id', 'l.title', 'l.lead_value', 'l.created_at', 's.name as stage', 'p.name as pipeline', 'pe.name as person', 'u.name as owner']);
                break;
            case 'activity':
                $rows = DB::table('activities as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->orderByDesc('a.id')->limit(100)
                    ->get(['a.id', 'a.title', 'a.type', 'a.is_done', 'a.schedule_from', 'a.created_at', 'u.name as user']);
                break;
        }

        return $out + ['rows' => $rows, 'total' => $total];
    }

    /** Create a workspace for a client. No invitation or email goes out; invite them from inside when it's ready. */
    public function store(Provisioner $provisioner)
    {
        $this->ensureOwner();
        $industries = require __DIR__.'/../Config/onboarding.php';
        $data = request()->validate([
            'business_name' => 'required|string|max:150', 'owner_email' => 'required|email|max:190', 'owner_name' => 'nullable|string|max:150',
            'industry' => 'required|in:'.implode(',', array_keys($industries)), 'custom_industry' => 'nullable|string|max:100',
        ]);
        $tenant = $provisioner->register($data['business_name'], $data['owner_email'], $data['owner_name'] ?? null, [
            'onboarding' => ['business_name' => $data['business_name'], 'industry' => $data['industry'], 'custom_industry' => $data['custom_industry'] ?? null],
            'created_by_owner' => auth()->guard('user')->user()->email,
        ]);
        ProvisionTenant::dispatch($tenant->id);

        return redirect()->route('admin.workspace.owner')->with('success', $tenant->name.' is being set up. It shows "Ready" in a minute; then open it to work inside. Nothing was sent to '.$tenant->owner_email.'.');
    }

    /**
     * Invite someone into a workspace. By default nothing is emailed: the join link is shown here to copy and send
     * yourself. Ticking "Email the invite" sends BlackSync's standard invitation email.
     */
    public function invite(int $id)
    {
        $this->ensureOwner();
        $tenant = $this->tenancy->central()->table('workspace_tenants')->find($id);
        abort_unless($tenant && $tenant->ready_at && ! in_array($tenant->status, ['failed', 'deleted', 'provisioning'], true), 422, 'That workspace is not ready yet.');
        $data = request()->validate(['email' => 'required|email|max:190', 'role' => 'required|in:admin,member', 'send' => 'nullable|boolean']);
        $email = mb_strtolower(trim($data['email']));
        $member = $this->tenancy->central()->table('workspace_tenant_members')->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($member && (int) $member->tenant_id !== (int) $tenant->id) {
            throw ValidationException::withMessages(['email' => 'This email already belongs to another BlackSync workspace.']);
        }
        $sender = auth()->guard('user')->user()->name;
        $result = $this->tenancy->run($this->tenancy->find($tenant->slug), function () use ($email, $data, $sender) {
            if (DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->where('status', 1)->exists()) {
                return ['url' => route('admin.session.create'), 'existing' => true, 'sent' => false];
            }
            $roles = DB::table('roles')->orderBy('id')->get(['id', 'permission_type']);
            $role = $data['role'] === 'admin' ? $roles->firstWhere('permission_type', 'all') : ($roles->firstWhere('permission_type', '!=', 'all') ?? $roles->first());
            $adminId = DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->where('r.permission_type', 'all')->where('u.status', 1)->orderBy('u.id')->value('u.id');
            $repository = app(InvitationRepository::class);
            $repository->getModel()->newQuery()->where('email', $email)->whereNull('accepted_at')->delete();
            $token = Str::random(48);
            $invitation = $repository->create(['email' => $email, 'role_id' => $role->id, 'view_permission' => 'global', 'token' => hash('sha256', $token),
                'invited_by' => $adminId, 'expires_at' => now()->addDays((int) config('workspace.invitations.expires_days', 7))]);
            $url = route('admin.workspace.join.show', ['token' => $token] + $this->tenancy->query());
            $sent = false;
            if (! empty($data['send'])) {
                try {
                    Mail::send(new InvitationMail($invitation, $url, $sender));
                    $sent = true;
                } catch (Throwable $e) {
                    report($e);
                }
            }

            return ['url' => $url, 'existing' => false, 'sent' => $sent];
        });
        Log::info('Owner console: invite for workspace '.$tenant->slug.($result['sent'] ? ' (emailed)' : ' (link only)'));
        $message = $result['existing']
            ? $email.' already has access to '.$tenant->name.'. They sign in at this link with that email.'
            : ($result['sent'] ? 'Invite emailed to '.$email.'. The link is below too.' : 'Invite made for '.$email.'. Nothing was emailed: copy the link and send it yourself. It works for 7 days.');

        return redirect()->route('admin.workspace.owner')->with('success', $message)->with('invite_link', ['url' => $result['url'], 'workspace' => $tenant->name]);
    }

    /** Step inside a workspace as its owner. A banner inside offers the way back. */
    public function enter(int $id)
    {
        $this->ensureOwner();
        $tenant = $this->tenancy->central()->table('workspace_tenants')->find($id);
        abort_unless($tenant && $tenant->ready_at && ! in_array($tenant->status, ['failed', 'deleted', 'provisioning'], true), 422, 'That workspace is not ready to open.');
        $return = auth()->guard('user')->id();
        $this->tenancy->activate($tenant);
        $userId = DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->where('r.permission_type', 'all')->where('u.status', 1)->orderBy('u.id')->value('u.id')
            ?? abort(422, 'That workspace has no active admin to open it as.');
        auth()->guard('user')->logout();
        request()->session()->regenerate();
        auth()->guard('user')->loginUsingId($userId);
        session()->put(TenantSession::KEY, $tenant->slug);
        session()->put(self::RETURN_KEY, ['user_id' => $return, 'tenant' => $tenant->slug, 'name' => $tenant->name]);
        Log::info('Owner console: user '.$return.' opened workspace '.$tenant->slug.' as user '.$userId);

        return redirect()->route('admin.dashboard.index');
    }

    /** Leave a workspace opened from the owner console and sign back in to BlackSync as yourself. */
    public function leave()
    {
        $back = session(self::RETURN_KEY) ?? abort(404);
        auth()->guard('user')->logout();
        request()->session()->regenerate();
        $this->tenancy->activateMain();
        session()->forget(self::RETURN_KEY);
        $ok = DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->where('u.id', $back['user_id'])->where('u.status', 1)->where('r.permission_type', 'all')->exists();
        if (! $ok) {
            session()->forget(TenantSession::KEY);

            return redirect()->route('admin.session.create');
        }
        auth()->guard('user')->loginUsingId($back['user_id']);
        session()->put(TenantSession::KEY, Tenancy::MAIN);

        return redirect()->route('admin.workspace.owner')->with('success', 'Back in BlackSync.');
    }
}
