@if($canEdit)
<div class="ws-lead-actionbar">
<button class="ws-btn" data-ws-open="ws-call">@include('workspace::partials.icon',['name'=>'phone','size'=>14]) Call</button>
<button class="ws-btn" data-ws-open="ws-sms">@include('workspace::partials.icon',['name'=>'chat','size'=>14]) SMS</button>
<button class="ws-btn" data-ws-compose="note">Note</button><button class="ws-btn" data-ws-compose="email">Email</button>
<button class="ws-btn" data-ws-compose="lunch">Task</button><button class="ws-btn" data-ws-compose="meeting">Meeting</button>
<button class="ws-btn" data-ws-open="ws-new-ticket">Create ticket</button><button class="ws-btn" data-ws-open="ws-enroll">Workflow</button>
</div>
@endif
