<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Workspace\Ai\Mistral;
use Webkul\Workspace\Models\SmartView;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Services\IntelligentLists;

class IntelligentListController extends Controller
{
    public function __construct(private IntelligentLists $lists) {}

    private function fields(): array
    {
        $fields = [];
        foreach (IntelligentLists::TIMES as $key=>$title) {
            $ops = ['never'=>'Not recorded','exists'=>'Recorded','today'=>'Today','older'=>'More than hours ago','within'=>'In past hours','next'=>'In next hours'];
            if (in_array($key,['attempt','sms','mail'])) {
                $ops['unanswered'] = 'No reply or conversation since';
            }
            $fields[$key] = [$title,$ops];
        }
        $equals = ['is'=>'Is','not'=>'Is not'];
        $fields['lead_score'] = ['Lead score',['min'=>'At least','max'=>'At most']];
        $fields['channel'] = ['Channel',$equals,['inbound'=>'Inbound','outbound'=>'Outbound']];
        $fields['lifecycle'] = ['Lifecycle',$equals];
        $fields['tag'] = ['Tag',$equals];
        $fields['pipeline'] = ['Pipeline',$equals,DB::table('lead_pipelines')->orderBy('name')->pluck('name','id')->all()];
        $fields['stage'] = ['Stage',$equals,DB::table('lead_pipeline_stages as s')->join('lead_pipelines as p','p.id','=','s.lead_pipeline_id')
            ->get(['s.id','s.name','p.name as pipeline'])->mapWithKeys(fn ($s)=>[$s->id=>$s->pipeline.' / '.$s->name])->all()];
        return $fields;
    }

    private function checked($input): array
    {
        $fields = $this->fields();
        $data = validator(['list'=>$input], [
            'list'=>'present|array:daily,mode,groups',
            'list.daily'=>'nullable|string|in:'.implode(',',array_keys(IntelligentLists::DAILY)),
            'list.mode'=>'required|in:and,or',
            'list.groups'=>'present|array|list|max:5',
            'list.groups.*'=>'array:mode,rules',
            'list.groups.*.mode'=>'required|in:and,or',
            'list.groups.*.rules'=>'required|array|list|min:1|max:8',
            'list.groups.*.rules.*'=>'array:field,op,value',
            'list.groups.*.rules.*.field'=>'required|string|in:'.implode(',',array_keys($fields)),
            'list.groups.*.rules.*.op'=>'required|string',
            'list.groups.*.rules.*.value'=>'nullable|string|max:120',
        ])->validate()['list'];
        foreach ($data['groups'] as $group) {
            foreach ($group['rules'] as $rule) {
                $field = $fields[$rule['field']];
                $op = $rule['op'];
                $value = $rule['value'] ?? '';
                if (! isset($field[1][$op])
                    || (isset($field[2]) && ! isset($field[2][$value]))
                    || (in_array($op,['is','not']) && trim($value)==='')
                    || (in_array($op,['within','next','older']) && (! ctype_digit($value) || $value<1 || $value>87600))
                    || (in_array($op,['min','max']) && (! ctype_digit($value) || $value>100))) {
                    throw ValidationException::withMessages(['definition'=>'Check the condition and value for '.$field[0].'.']);
                }
            }
        }
        return $data;
    }

    private function definition(): array
    {
        $raw = request()->input('definition');
        if ($raw !== null) {
            abort_unless(is_string($raw) && strlen($raw)<=12000,422);
            return $this->checked(json_decode($raw,true));
        }
        return $this->checked(['mode'=>'and','daily'=>request('daily'),'groups'=>[]]);
    }

    public function callableIds()
    {
        abort_unless(bouncer()->hasPermission('workspace.edit'),403);
        $q = $this->lists->facts($this->authorizedUserIds(), $this->currentUser()->id)->whereNull('blocked');
        return $this->lists->apply($q,$this->definition())->select('f.id');
    }

    public function index()
    {
        $uid = $this->currentUser()->id;
        $saved = SmartView::query()->where('entity','intelligent')
            ->where(fn ($q)=>$q->where('user_id',$uid)->orWhere('filters->shared',true))
            ->orderBy('name')->get();
        $selected = request('list') ? $saved->firstWhere('id',(int) request('list')) : null;
        abort_if(request('list') && ! $selected,404);
        $definition = $selected && ! request()->has('definition') ? $this->checked($selected->filters['definition']) : $this->definition();
        $daily = IntelligentLists::DAILY;
        $facts = $this->lists->facts($this->authorizedUserIds(), $this->currentUser()->id);
        $totals = clone $facts;
        $totals->selectRaw('count(*) as total');
        foreach ($this->lists->daily() as $key=>[$sql,$bindings]) {
            $totals->selectRaw("count(case when ($sql) then 1 end) as count_$key",$bindings);
        }
        $counts = (array) $totals->first();
        if (request()->header('X-List-Counts') === '1') {
            return response()->json($counts)->header('Cache-Control','private, no-store');
        }
        $query = $this->lists->apply($facts,$definition);
        $query->leftJoin('users as u','u.id','=','f.user_id')->select('f.*','u.name as owner_name');
        $sort = in_array(request('sort'),['name','created_at','touch','next_follow_up_at','booking'],true) ? request('sort') : match ($definition['daily'] ?? '') {
            'meetings'=>'booking','late','today'=>'next_follow_up_at','trying','silent','revive'=>'touch',default=>'created_at'
        };
        $rows = $query->orderBy('f.'.$sort,$sort==='created_at'?'desc':'asc')->orderBy('f.id')->paginate(40)->withQueryString();
        $fields = $this->fields();
        $accounts = bouncer()->hasPermission('workspace.edit') ? app(NativeAccountController::class)->visible(app(ConnectionRepository::class))
            ->where('status','!=','disconnected')->get()->filter(fn ($c)=>($c->data['account_type'] ?? '')==='internal' && $c->user_id==$uid && !empty($c->data['allow_write'])) : collect();
        $ai = app(Mistral::class)->configured();
        return view('workspace::leads.intelligent',compact('daily','counts','rows','fields','saved','selected','uid','definition','sort','accounts','ai'));
    }

    public function save()
    {
        abort_unless(bouncer()->hasPermission('workspace.smart_views'),403);
        $data = request()->validate(['name'=>'required|string|max:100','list'=>'nullable|integer','shared'=>'nullable|boolean']);
        $view = !empty($data['list']) ? SmartView::where('entity','intelligent')->where('user_id',$this->currentUser()->id)->findOrFail($data['list']) : new SmartView;
        $view->fill(['entity'=>'intelligent','name'=>$data['name'],'user_id'=>$this->currentUser()->id,'is_pinned'=>true,
            'filters'=>['definition'=>$this->definition(),'shared'=>request()->boolean('shared')]])->save();
        return redirect()->route('admin.workspace.intelligent.index',['list'=>$view->id]);
    }

    public function suggest(Mistral $ai)
    {
        abort_unless(bouncer()->hasPermission('workspace.smart_views') && $ai->configured(),403);
        $prompt = request()->validate(['prompt'=>'required|string|max:500'])['prompt'];
        $schema = $this->fields();
        unset($schema['pipeline'][2],$schema['stage'][2]);
        try {
            $draft = $ai->json([
                ['role'=>'system','content'=>'Translate to a CRM filter JSON object only. Format {"mode":"and","groups":[{"mode":"or","rules":[{"field":"attempt","op":"older","value":"72"}]}]}. Modes and/or. Hours as strings, min/max for scores. Use only fields and operators in '.json_encode($schema).'. For pipeline and stage use exact names as value. Omit value if unnecessary. Return {} if unsupported.'],
                ['role'=>'user','content'=>$prompt],
            ]);
            $fields = $this->fields();
            foreach ($draft['groups'] as &$group) {
                foreach ($group['rules'] as &$rule) {
                    if (in_array($rule['field'],['pipeline','stage'],true)) {
                        $options = $fields[$rule['field']][2];
                        $matches = array_keys(array_filter($options,fn ($v)=>strcasecmp($v,$rule['value'])===0 || str_ends_with(strtolower($v),' / '.strtolower($rule['value']))));
                        $rule['value'] = count($matches)===1 ? (string) $matches[0] : '';
                    }
                }
            }
            if (empty($draft['groups'])) {
                throw new \InvalidArgumentException;
            }
            return response()->json($this->checked($draft));
        } catch (\Throwable $e) {
            return response()->json(['message'=>'Could not match that request. Try a shorter description or build the rules below.'],422);
        }
    }
}
