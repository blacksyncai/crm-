<?php

namespace Webkul\Workspace\Http\Controllers\Settings;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Webkul\Workspace\Http\Controllers\CalComController;
use Webkul\Workspace\Http\Controllers\CalendarAppsController;
use Webkul\Workspace\Http\Controllers\Controller;
use Webkul\Workspace\Jobs\SyncCalendar;
use Webkul\Workspace\Jobs\SyncMailbox;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Models\Integration;
use Webkul\Workspace\Platform\CalCom;
use Webkul\Workspace\Platform\Calendly;
use Webkul\Workspace\Platform\GoogleDrive;
use Webkul\Workspace\Platform\IntegrationException;
use Webkul\Workspace\Platform\Nango;
use Webkul\Workspace\Sync\Providers;
use Webkul\Workspace\Sync\SyncManager;
use Webkul\Workspace\Tenancy\Tenancy;

class NangoController extends Controller
{
    public function __construct(private Nango $nango) {}

    private function apps(): array
    {
        abort_unless($this->nango->secret(), 404);

        return $this->nango->catalog($this->currentUser()->id, bouncer()->hasPermission('workspace.settings'));
    }

    public function index()
    {
        abort_unless($this->nango->secret(), 404);
        try {
            $apps = $this->apps();
            $uid = $this->currentUser()->id;
            $linked = Connection::where('user_id',$uid)->whereIn('kind',['ingestion','mailbox','calendar',GoogleDrive::KIND])
                ->where('status','!=','disconnected')->get();
            if (bouncer()->hasPermission('workspace.settings')) {
                $linked = $linked->toBase()->concat(Integration::where('created_by',$uid)->get());
            }
            foreach ($linked as $record) {
                $ref = rescue(fn () => $record->credentials['nango'] ?? null, null, false);
                if (!$ref || !isset($apps[$ref['provider']])) {
                    continue;
                }
                foreach ($apps[$ref['provider']]['accounts'] as $index=>$row) {
                    if ($ref['id'] === $row['id']) {
                        $apps[$ref['provider']]['accounts'][$index]['sync'] = $record->status;
                    }
                }
            }
        } catch (\Throwable) {
            $apps = null;
        }

        return response()->view('workspace::settings.nango', compact('apps'))->header('Cache-Control','private, no-store');
    }

    public function connect(string $provider)
    {
        abort_unless($this->apps()[$provider]['ready'] ?? false, 403);
        try {
            $url = $this->nango->connect($this->currentUser()->id,$provider);
            return redirect()->away($url,303,['Cache-Control'=>'no-store','Referrer-Policy'=>'no-referrer']);
        } catch (\Throwable) {
            return $this->failed();
        }
    }

    private function failed()
    {
        return redirect()->route('admin.workspace.hub.nango')->with('error','Could not verify access. Check app permissions and reconnect, then try again.');
    }

    public function enable(string $provider)
    {
        $app = $this->apps()[$provider] ?? null;
        abort_unless($app && in_array($provider,Nango::SYNC,true),403);
        $id = request()->validate(['connection'=>'required|string|max:255'])['connection'];
        abort_unless(collect($app['accounts'])->contains(fn ($row)=>$row['id']===$id && $row['healthy']),403);
        $user = $this->currentUser()->id;
        $ref = ['provider'=>$provider,'id'=>$id,'user'=>$user];
        $lock = 'nango:'.hash('sha256',app(Tenancy::class)->key().':'.$user.':'.$provider);
        try {
            return Cache::lock($lock,90)->block(2,function () use ($ref,$provider,$user) {
                if (Providers::has($provider)) {
                    $credentials = ['nango'=>$ref];
                    $name = Providers::make($provider,$credentials)->test();
                    $existing = Integration::where('provider',$provider)->get()
                        ->first(fn ($item)=>($item->credentials['nango'] ?? null)===$ref || $item->name===$name);
                    if ($existing) {
                        return redirect()->route('admin.workspace.settings.integrations.index')->with('error','A matching CRM already exists. Manage it here to avoid duplicate imports.');
                    }
                    $integration = Integration::create(['provider'=>$provider,'name'=>$name,'credentials'=>$credentials,
                        'auto_sync'=>true,'status'=>'idle','user_id'=>$user,'created_by'=>$user]);
                    app(SyncManager::class)->start($integration,$user,true);
                    return redirect()->route('admin.workspace.settings.integrations.index')->with('success','Import queued. Review the sync history here.');
                }
                $token = $this->nango->token($ref);
                if (in_array($provider,['cal-com-v2','calendly'],true)) {
                    return $this->booking($ref,$token);
                }
                return $this->googleOrOutlook($ref,$token);
            });
        } catch (\Throwable) {
            return $this->failed();
        }
    }

    private function booking(array $ref, string $token)
    {
        $user = $ref['user'];
        $cal = $ref['provider']==='cal-com-v2';
        $existing = $cal ? CalComController::mine($user) : CalendarAppsController::calendly($user);
        if ($existing && $existing->status !== 'disconnected') {
            return redirect()->route('admin.workspace.calendar_apps.index')->with('error','Manage the existing booking connection here.');
        }
        $me = app($cal ? CalCom::class : Calendly::class)->verify($token);
        if (isset($me['error']) || (!$cal && empty($me['uri']))) {
            throw new IntegrationException('Invalid booking account.');
        }
        $stage = CalCom::defaultStage();
        $account = $existing ?? new Connection(['kind'=>'ingestion','provider'=>$cal?'cal_com':'calendly','user_id'=>$user,'address'=>(string)Str::uuid()]);
        $account->credentials = ['nango'=>$ref];
        $account->status = 'connected';
        $account->data = ['mode'=>'api','enabled'=>true,'label'=>Nango::APPS[$ref['provider']].' · '.($me['email'] ?? $me['username'] ?? $user),
            'account_email'=>$me['email'] ?? null,'username'=>$me['username'] ?? null,'user_uri'=>$me['uri'] ?? null,
            'scheduling_url'=>$me['scheduling_url'] ?? null,'pipeline_id'=>$stage?->lead_pipeline_id,'stage_id'=>$stage?->id,'followup_minutes'=>60];
        $account->save();

        return redirect()->route('admin.workspace.calendar_apps.index')->with('success','Booking sync enabled. Review the destination pipeline and stage.');
    }

    private function googleOrOutlook(array $ref, string $token)
    {
        [$kind,$url,$field] = match ($ref['provider']) {
            'google-mail'=>['mailbox','https://gmail.googleapis.com/gmail/v1/users/me/profile','emailAddress'],
            'outlook'=>['mailbox','https://graph.microsoft.com/v1.0/me','mail'],
            'google-calendar'=>['calendar','https://www.googleapis.com/calendar/v3/calendars/primary','id'],
            'google-drive'=>[GoogleDrive::KIND,'https://www.googleapis.com/drive/v3/about?fields=user','user.emailAddress'],
        };
        $profile = Http::withToken($token)->withoutRedirecting()->timeout(15)->get($url)->throw();
        $address = $profile->json($field) ?: $profile->json('userPrincipalName');
        if (!filter_var($address,FILTER_VALIDATE_EMAIL)) {
            throw new IntegrationException('Unable to verify identity.');
        }
        $account = Connection::firstOrNew(['kind'=>$kind,'provider'=>$ref['provider']==='outlook'?'microsoft':'google',
            'user_id'=>$ref['user'],'address'=>strtolower($address)]);
        if ($account->exists && $account->status !== 'disconnected') {
            return back()->with('error','This account already exists. Your current connection was kept.');
        }
        $account->credentials = ['nango'=>$ref];
        $account->status = $kind===GoogleDrive::KIND ? 'connected' : 'queued';
        $account->save();
        if ($kind===GoogleDrive::KIND) {
            return redirect()->route('admin.workspace.drive.index')->with('success','Drive connected. Choose what to sync.');
        }
        if ($kind==='calendar') {
            SyncCalendar::dispatch($account->id)->afterCommit();
            return redirect()->route('admin.workspace.calendar.index')->with('success','Calendar sync queued.');
        }
        SyncMailbox::dispatch($account->id)->onQueue('mail-history')->afterCommit();
        return redirect()->route('admin.workspace.mailboxes.index')->with('success','Mailbox sync queued.');
    }
}
