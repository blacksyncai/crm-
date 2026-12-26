<?php

namespace Webkul\Workspace\Services;

use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Platform\CallOutcomes;

class IntelligentLists
{
    public const DAILY = [
        'fresh' => ['Fresh leads', 'Created in the last 7 days without outreach or a booking.'],
        'speed' => ['Speed to lead', 'Inbound in the last 24 hours, waiting at least 5 minutes for outreach.'],
        'trying' => ['Attempting contact', 'Outbound call without a confirmed conversation, reply or booking.'],
        'hot' => ['Hot leads', 'Interested or qualified, without a future meeting.'],
        'today' => ['Follow up today', 'Next follow-up scheduled today.'],
        'late' => ['Overdue', 'The follow-up time has passed.'],
        'silent' => ['No response', 'Last outreach at least 3 days ago, without a later reply, conversation or booking.'],
        'meetings' => ['Appointments today', 'Linked meetings scheduled today.'],
        'missed' => ['No shows', 'Recorded no-show without a later meeting.'],
        'revive' => ['Reactivation', 'Last recorded communication at least 30 days ago.'],
    ];

    public const TIMES = [
        'created_at'=>'Created', 'attempt'=>'Last call made', 'talk'=>'Last conversation',
        'reply'=>'Last inbound message', 'sms'=>'Last SMS sent', 'mail'=>'Last email sent',
        'sms_in'=>'Last SMS received', 'mail_in'=>'Last email received',
        'touch'=>'Last communication', 'next_follow_up_at'=>'Next follow-up',
        'booking'=>'Next meeting', 'miss'=>'Last no-show',
    ];

    // Only fixed identifiers and CRM outcome codes enter SQL. Rule values are bound separately.
    public function facts(?array $owners, int $viewer)
    {
        $at = now();
        $codes = "'".implode("','", [...CallOutcomes::CONTACTED, 'callback', 'information_requested', 'potential_follow_up', 'transferred', 'no_decision', 'not_qualified'])."'";
        $calls = DB::table('workspace_communications')
            ->whereIn('kind', ['call','sms'])->whereNotNull('organization_id')
            ->selectRaw("organization_id, created_at as happened, kind, direction,
                json_unquote(json_extract(data, '$.outcome.code')) as outcome")
            ->where(fn ($q) => $q->where('kind','call')->orWhereNotIn('status',['failed','undelivered','submitting','canceled']));

        $extra = "case when json_valid(a.additional) then a.additional else '{}' end";
        $result = "json_unquote(json_extract($extra, '$.result'))";
        $links = DB::table('workspace_organization_activities')->select('organization_id','activity_id')
            ->union(DB::table('person_activities as pa')->join('persons as participant','participant.id','=','pa.person_id')
                ->select('participant.organization_id','pa.activity_id')->whereNotNull('participant.organization_id'));
        $activity = DB::query()->fromSub($links, 'oa')
            ->join('activities as a','a.id','=','oa.activity_id')
            ->where(fn ($q) => $q->whereNull('a.comment')->orWhere('a.comment','not like','Cancelled in Google Calendar%'))
            ->whereIn('a.type',['call','meeting'])
            ->where(fn ($q) => $q->where('a.type','meeting')->orWhere('a.is_done',1))
            ->selectRaw("oa.organization_id, coalesce(a.schedule_from,a.created_at), a.type,
                case when json_unquote(json_extract($extra,'$.direction')) = 'inbound' then 'incoming'
                     when json_extract($extra,'$.sales_call') is not null then 'sales' else 'outgoing' end,
                case when $result = 'no_show' then 'no_show'
                     when $result in ('closed','follow_up','not_closed') then 'connected'
                     else json_unquote(json_extract($extra,'$.outcome')) end");

        // Mirror the workspace_mailbox_owner scope even for aggregated timestamps.
        $emails = DB::table('emails as e')->leftJoin('leads as deal','deal.id','=','e.lead_id')
            ->join('persons as p','p.id','=',DB::raw('coalesce(e.person_id,deal.person_id)'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('workspace_mail_links as link')
                ->join('workspace_connections as box','box.id','=','link.connection_id')
                ->whereColumn('link.email_id','e.id')->where('box.user_id','!=',$viewer))
            ->whereNotNull('p.organization_id')->whereRaw("lower(e.folders) not like '%draft%'")
            ->selectRaw("p.organization_id, e.created_at, 'email',
                case when lower(e.folders) like '%sent%' then 'outgoing' else 'incoming' end, null");
        $events = $calls->unionAll($activity)->unionAll($emails);
        $signals = DB::query()->fromSub($events,'ev')->groupBy('organization_id')->select('organization_id')
            ->selectRaw("max(case when kind='call' and direction in ('outgoing','outbound') then happened end) as attempt,
                max(case when kind='call' and outcome in ($codes) then happened end) as talk,
                max(case when kind='call' and outcome in ('interested','qualified') then happened end) as interested,
                max(case when outcome='do_not_call' then happened end) as blocked,
                max(case when kind='sms' and direction='outgoing' then happened end) as sms,
                max(case when kind='email' and direction='outgoing' then happened end) as mail,
                max(case when kind='sms' and direction in ('incoming','inbound') then happened end) as sms_in,
                max(case when kind='email' and direction='incoming' then happened end) as mail_in,
                max(case when kind in ('sms','email') and direction in ('incoming','inbound') then happened end) as reply,
                max(case when direction in ('outgoing','outbound') and kind <> 'meeting' then happened end) as outreach,
                max(case when kind <> 'meeting' then happened end) as touch,
                max(case when outcome='no_show' then happened end) as miss,
                max(case when kind='meeting' then happened end) as latest_meeting,
                min(case when kind='meeting' and happened >= ? then happened end) as booking,
                max(case when kind='meeting' and happened >= ? and happened < ? then happened end) as meeting_today",
                [$at, $at->copy()->startOfDay(), $at->copy()->addDay()->startOfDay()]);
        $base = DB::table('organizations as o')->leftJoin('workspace_lead_profiles as lp','lp.organization_id','=','o.id')
            ->leftJoinSub($signals,'s','s.organization_id','=','o.id')
            ->when($owners !== null, fn ($q) => $q->whereIn('o.user_id',$owners))
            ->select('o.id','o.name','o.created_at','o.user_id','lp.channel','lp.lifecycle','lp.lead_score','lp.next_follow_up_at','s.*');

        return DB::query()->fromSub($base,'f');
    }

    public function daily(): array
    {
        $now = now();
        $open = "blocked is null and (lifecycle is null or lifecycle not in ('lost','customer'))";
        $fresh = "$open and outreach is null and talk is null and booking is null and miss is null";
        return [
            'fresh'=>["$fresh and created_at >= ?",[$now->copy()->subDays(7)]],
            'speed'=>["$fresh and channel='inbound' and created_at between ? and ?",[$now->copy()->subDay(),$now->copy()->subMinutes(5)]],
            'trying'=>["$open and attempt is not null and talk is null and reply is null and booking is null",[]],
            'hot'=>["$open and (lifecycle='qualified' or interested=talk) and booking is null and (miss is null or talk > miss)",[]],
            'today'=>['next_follow_up_at >= ? and next_follow_up_at < ?',[$now->copy()->startOfDay(),$now->copy()->addDay()->startOfDay()]],
            'late'=>['next_follow_up_at < ?',[$now]],
            'silent'=>["$open and outreach <= ? and (reply is null or reply < outreach) and (talk is null or talk < outreach) and booking is null",[$now->copy()->subDays(3)]],
            'meetings'=>['meeting_today is not null',[]],
            'missed'=>["$open and miss is not null and (latest_meeting is null or latest_meeting <= miss)",[]],
            'revive'=>["$open and touch <= ? and booking is null",[$now->copy()->subDays(30)]],
        ];
    }

    public function apply($query, array $definition)
    {
        if ($key = $definition['daily'] ?? '') {
            [$sql,$values] = $this->daily()[$key];
            $query->whereRaw($sql,$values);
        }
        if (empty($definition['groups'])) {
            return $query;
        }
        return $query->where(function ($outer) use ($definition) {
            foreach ($definition['groups'] as $group) {
                $outer->where(function ($inner) use ($group) {
                    foreach ($group['rules'] as $rule) {
                        $inner->where(fn ($q) => $this->condition($q,$rule), null, null, $group['mode']);
                    }
                }, null, null, $definition['mode']);
            }
        });
    }

    private function condition($q, array $rule)
    {
        $field = $rule['field'];
        $value = $rule['value'] ?? '';
        $op = $rule['op'];
        if (isset(self::TIMES[$field])) {
            return match ($op) {
                'never' => $q->whereNull($field),
                'exists' => $q->whereNotNull($field),
                'today' => $q->whereDate($field,now()->toDateString()),
                'older' => $q->where($field,'<',now()->subHours((int) $value)),
                'within' => $q->whereBetween($field,[now()->subHours((int) $value),now()]),
                'next' => $q->whereBetween($field,[now(),now()->addHours((int) $value)]),
                'unanswered' => $q->whereNotNull($field)->where(fn ($r) => $r->whereNull('reply')->orWhereColumn('reply','<',$field))
                    ->where(fn ($r) => $r->whereNull('talk')->orWhereColumn('talk','<',$field)),
            };
        }
        if ($field === 'tag') {
            return $q->whereIn('f.id',DB::table('workspace_lead_labels')->select('organization_id')->where('label',$value),'and',$op==='not');
        }
        if (in_array($field,['pipeline','stage'],true)) {
            $deals = DB::table('leads as l')->join('persons as p','p.id','=','l.person_id')
                ->select('p.organization_id')->whereNotNull('p.organization_id')
                ->where($field === 'pipeline' ? 'l.lead_pipeline_id' : 'l.lead_pipeline_stage_id',$value);
            return $q->whereIn('f.id',$deals,'and',$op==='not');
        }
        if ($field === 'lead_score') {
            return $q->where('lead_score',$op === 'min' ? '>=' : '<=',(int) $value);
        }
        return $q->where($field,$op === 'not' ? '!=' : '=',$value);
    }
}
