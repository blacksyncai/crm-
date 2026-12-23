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

    /** The main CRM's full admins are BlackSync's owners. */
    protected function ensureOwner(): void
    {
        $user = auth()->guard('user')->user();
        abort_unless($this->tenancy->isMain() && $user && $user->role?->permission_type === 'all', 404);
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

        return view('workspace::owner.index', ['tenants' => $tenants, 'industries' => $industries]);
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
