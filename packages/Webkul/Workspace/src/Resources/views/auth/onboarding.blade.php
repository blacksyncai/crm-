<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Business setup · BlackSync</title><link rel="icon" href="{{ asset('branding/blacksync-icon.svg') }}"><style>
*{box-sizing:border-box}[hidden]{display:none!important}body{margin:0;background:radial-gradient(at 10% 0%,#e1e6e1,transparent 60%),#efefed;color:#182129;font:15px system-ui,sans-serif}main{max-width:900px;margin:auto;padding:32px 20px 70px}header{display:flex;justify-content:space-between;align-items:center;gap:20px;margin-bottom:35px}header img{width:180px}h1{font-size:36px;letter-spacing:-1px}p{line-height:1.6;color:#62696d}.panel{background:#fff;border:1px solid #ddd;border-radius:24px;padding:28px;margin:20px 0}.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.choice{border:1px solid #d5d7d5;border-radius:14px;padding:16px;cursor:pointer;display:flex;gap:9px;align-items:center}.choice:has(input:checked){border-color:#121212;background:#f3f3ef;box-shadow:inset 0 0 0 1px #121212}.field{display:block;margin:18px 0;font-weight:600}input[type=text],select{display:block;width:100%;padding:13px;border:1px solid #ccc;border-radius:12px;margin-top:8px;font:inherit;background:#fff}button,.button{display:inline-block;padding:13px 20px;border-radius:999px;border:1px solid #ccc;background:#111;color:#fff;text-decoration:none;font:inherit;cursor:pointer}.secondary{background:#fff;color:#111}a{color:inherit}.notice{padding:18px;border-radius:14px;background:#e8eee6}.error{color:#a12828}.stages{display:flex;flex-wrap:wrap;gap:8px;padding:0;list-style:none}.stages li{padding:9px 13px;border-radius:10px;background:#f0f0ec}.muted{font-size:13px;color:#697178}.split{display:grid;grid-template-columns:1fr 1fr;gap:18px}@media(max-width:650px){.grid{grid-template-columns:1fr 1fr}.split{grid-template-columns:1fr}.panel{padding:20px}h1{font-size:29px}header{align-items:start;flex-direction:column}}
.ob-steps{list-style:none;display:flex;gap:8px;margin:0 0 18px;padding:0;font-size:13px;color:#8a949c}.ob-steps li{display:flex;align-items:center;gap:8px}.ob-steps li+li::before{content:"";width:22px;height:1px;background:#cfd5d2}.ob-steps li.is-done{color:#1f9d63}.ob-steps li.is-on{color:#14202a;font-weight:600}header img{height:30px;width:auto}@media(max-width:600px){h1{font-size:28px!important}.grid{grid-template-columns:1fr 1fr!important}}.guide{display:flex;align-items:center;gap:10px;font-weight:600}
.guide:before{content:"";width:20px;height:20px;border-radius:50%;background:radial-gradient(circle at 35% 28%,white,#70a7ff 32%,#5137bc 82%)}
#answers{display:grid;gap:8px;margin:14px 0}
#answers button{display:flex;justify-content:space-between;gap:12px;text-align:left;border:none;color:inherit;background:#edf2f5;border-radius:14px;overflow-wrap:anywhere}
#answers span{color:#285d87;font-weight:600}
#setup-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:20px}
</style></head><body><main>
<header><img src="{{ asset('branding/blacksync-logo.svg') }}" alt="BlackSync"><span class="muted">{{ $person->email }}</span></header>
<ol class="ob-steps" aria-label="Setup steps"><li class="is-done">Account</li><li class="is-on">Your business</li><li>Workspace</li></ol><h1>Let’s set up your workspace</h1>
<p class="guide">I’m Jarvis. I’ll help you choose a pipeline for your team.</p>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if($pending)<div class="notice"><strong>Start your 30-day free trial</strong><p>No card needed. You get your own private CRM workspace: only you and the teammates you invite can see it. After the trial it's $14 per user per month.</p></div>@endif
@if($errors->any())<div role="alert" class="error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form method="POST" action="{{ route('admin.workspace.onboarding.save') }}" class="panel">@csrf
<div id="answers"></div>
<p id="position" class="muted" aria-live="polite"></p>
<section data-question>
<h2>What’s your business called?</h2>
<label class="field">Business name<input type="text" name="business_name" maxlength="150" required value="{{ old('business_name',$profile?->data['business_name'] ?? '') }}" autocomplete="organization"></label>
</section>
<section data-question>
<h2>Which industry are you in?</h2><div class="grid">@foreach($industries as $key=>$industry)<label class="choice"><input type="radio" name="industry" value="{{ $key }}" required @checked(old('industry',$profile?->data['industry'] ?? 'general-sales')===$key)>{{ $industry['name'] }}</label>@endforeach</div>
<label class="field" id="custom-field">Your industry<input type="text" name="custom_industry" maxlength="100" value="{{ old('custom_industry',$profile?->data['custom_industry'] ?? '') }}"></label>
</section>
<section data-question>
<h2>How does your team work?</h2>
<div class="split"><label class="field">Team size<select name="team_size">@foreach(['1'=>'Just me','2-5'=>'2–5 people','6-10'=>'6–10 people','11+'=>'11+ people'] as $key=>$name)<option value="{{ $key }}" @selected(old('team_size',$profile?->data['team_size'] ?? '1')===(string)$key)>{{ $name }}</option>@endforeach</select></label><label class="field">Where your leads come from<select name="goal">@foreach(['outbound'=>'Outbound sales','inbound'=>'Inbound inquiries / front desk','both'=>'Both'] as $key=>$name)<option value="{{ $key }}" @selected(old('goal',$profile?->data['goal'] ?? 'both')===$key)>{{ $name }}</option>@endforeach</select></label></div>
</section>
<section data-question>
<h2>Which tools do you use today?</h2>
<p class="muted">Optional. Choose any that apply. You can connect accounts or import data later.</p>
<div class="grid">
@foreach(['Google Calendar', 'Gmail', 'Outlook', 'Calendly', 'Another CRM', 'CSV / spreadsheet'] as $tool)
    <label class="choice"><input type="checkbox" name="tools[]" value="{{ $tool }}" @checked(in_array($tool, (array) old('tools', $profile?->data['tools'] ?? []), true))>{{ $tool }}</label>
@endforeach
</div>
</section>
<section data-question>
<h2>Your recommended pipeline</h2><ol class="stages" id="stage-preview"></ol><p class="muted">Suggested stages, not performance predictions. No existing pipeline or lead is changed by saving your setup.</p>
<p id="next-steps"></p>
</section>
<div id="setup-actions">
<button type="button" class="secondary" id="back" hidden>Back</button>
<button type="button" id="next" hidden>Continue</button>
<button type="submit">{{ $pending ? 'Start my free trial' : 'Save my setup' }}</button>
</div>
</form>
@if(!$pending && $profile)
<section class="panel"><h2>{{ $industries[$profile->data['industry']]['name'] ?? 'Your business' }} setup</h2><p>Start with the suggested stages, connect your mailbox, and bring in your leads.</p>
@if(bouncer()->hasPermission('workspace.settings'))<a class="button" href="{{ route('admin.workspace.pipelines.index',['template'=>$profile->data['industry']]) }}#new-pipeline">Review pipeline template</a><p class="muted">Creates a pipeline in this CRM only after you review and press Create pipeline. It does not create a separate business account.</p>@else<p>Ask your administrator to apply your recommended pipeline.</p>@endif
<a class="button secondary" href="{{ route('admin.workspace.mailboxes.index') }}">Connect email</a> <a class="button secondary" href="{{ route('admin.workspace.parallel.index',['source'=>'csv']) }}">Import leads</a>
@if(bouncer()->hasPermission('workspace.team'))<a class="button secondary" href="{{ route('admin.workspace.settings.team.index') }}">Invite teammates</a>@endif
</section>@endif
<p><a href="{{ $pending ? route('admin.workspace.clerk.login') : route('admin.workspace.inbox.index') }}">{{ $pending ? 'Back to sign in' : 'Open CRM' }}</a></p>
</main><script type="application/json" id="industry-templates">{!! json_encode($industries,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script><script>
const templates=JSON.parse(document.getElementById('industry-templates').textContent);function preview(){const key=document.querySelector('[name=industry]:checked').value,t=templates[key],custom=document.querySelector('[name=custom_industry]');document.getElementById('custom-field').hidden=key!=='other';custom.required=key==='other';document.getElementById('stage-preview').replaceChildren(...[...t.stages,t.won,t.lost].map(name=>{const li=document.createElement('li');li.textContent=name;return li}));}document.querySelectorAll('[name=industry]').forEach(el=>el.addEventListener('change',preview));preview();
const form = document.querySelector('form.panel');
const steps = [...form.querySelectorAll('[data-question]')];
const answers = document.getElementById('answers');
const next = document.getElementById('next');
const back = document.getElementById('back');
const finish = form.querySelector('[type=submit]');
const selectedTools = () => [...form.querySelectorAll('[type=checkbox]:checked')].map(el => el.value);
const fields = form.elements;
let at = 0;
function show(index) {
    at = index;
    const review = index === steps.length - 1;
    steps.forEach((step, i) => step.hidden = i !== at);
    document.getElementById('position').textContent = review ? 'Review your setup' : 'Question ' + (at + 1) + ' of 4';
    const tools = selectedTools();
    const industry = fields.industry.value;
    const summary = [
        ['Business', fields.business_name.value],
        ['Industry', industry === 'other' ? fields.custom_industry.value : templates[industry].name],
        ['Team', fields.team_size.selectedOptions[0].text + ' · ' + fields.goal.selectedOptions[0].text],
        ['Tools', tools.join(', ') || 'Skipped']
    ];
    answers.replaceChildren();
    summary.slice(0, at).forEach(([label, value], i) => {
        const button = document.createElement('button');
        button.type = 'button';
        const change = document.createElement('span');
        change.textContent = 'Change';
        button.append(label + ' · ' + value, change);
        button.onclick = () => show(i);
        answers.append(button);
    });
    const actions = [];
    if (tools.some(t => ['Another CRM', 'CSV / spreadsheet'].includes(t))) actions.push('import your leads from CSV');
    if (tools.some(t => ['Gmail', 'Outlook'].includes(t))) actions.push('connect your mailbox');
    if (tools.includes('Google Calendar')) actions.push('connect Google Calendar');
    if (fields.team_size.value !== '1') actions.push('invite your team');
    actions.push(fields.goal.value === 'inbound' ? 'review inbound leads' : 'open Intelligent Lists');
    document.getElementById('next-steps').textContent = 'Suggested next steps · ' + actions.join(' → ');
    next.hidden = review;
    next.textContent = at === 3 ? (tools.length ? 'Review setup' : 'Skip and review') : 'Continue';
    back.hidden = !at;
    finish.hidden = !review;
    const title = steps[at].querySelector('h2');
    title.tabIndex = -1;
    title.focus({preventScroll:true});
}
function advance() {
    const invalid = steps[at].querySelector(':invalid');
    if (invalid) return invalid.reportValidity();
    show(at + 1);
}
next.onclick = advance;
back.onclick = () => show(at - 1);
steps[3].onchange = () => next.textContent = selectedTools().length ? 'Review setup' : 'Skip and review';
form.addEventListener('submit', event => {
    if (at < steps.length - 1) { event.preventDefault(); advance(); }
});
show(0);
</script></body></html>
