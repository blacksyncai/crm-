@extends('workspace::settings._layout')
@section('title','Connected apps')
@section('settings')
    <header>
        <div>
            <a href="{{ route('admin.workspace.hub.index') }}">← Integrations</a>
            <h1>Connected apps</h1>
            <p>Sign in through Nango, then return here to review access and choose what to sync.</p>
        </div>
        <a class="ws-btn" href="{{ route('admin.workspace.hub.nango') }}">Refresh status</a>
    </header>
    @if(app()->environment('local','development','testing'))
        <p class="ws-muted">Development environment · Use test accounts only.</p>
    @endif
    @if($apps === null)
        <p role="alert">Nango is unavailable. Refresh to retry or use the existing integration settings.</p>
    @elseif(!$apps)
        <p>No apps are configured here yet. Ask your workspace administrator to register the providers in Nango.</p>
    @else
        <div class="ng-apps">
            <input type="search" class="ws-input" placeholder="Search apps" aria-label="Search apps" id="ng-search">
            <span role="status" id="ng-count">{{ count($apps) }} apps</span>
        </div>
        @foreach(['sync'=>'Workspace sync','auth'=>'Authorization only','setup'=>'Developer setup needed'] as $group=>$heading)
            @php
                $cards = collect($apps)->filter(fn ($app,$provider) => (!$app['ready'] ? 'setup' : (in_array($provider,\Webkul\Workspace\Platform\Nango::SYNC,true) ? 'sync' : 'auth')) === $group);
            @endphp
            @if($cards->isNotEmpty())
                <section data-ng-group>
                    <h2>{{ $heading }}</h2>
                    @if($group==='auth')<p>Store an authorization in Nango. These apps have no automatic data transfer here.</p>@endif
                    @if($group==='setup')<p>An administrator must add the provider’s OAuth client ID and secret in Nango.</p>@endif
                    <div class="ng-grid">
                    @foreach($cards as $provider=>$app)
                        <article data-app="{{ $app['name'] }}">
                            <strong>{{ $app['name'] }}</strong>
                            @if(!$app['ready'])
                                <code>blacksync-{{ $provider }}</code>
                            @else
                                @forelse($app['accounts'] as $account)
                                    <div>
                                        <small>Account {{ $loop->iteration }} · {{ $account['healthy'] ? 'Authorized' : 'Needs attention' }}</small>
                                        @if(isset($account['sync']))
                                            <p>CRM status · {{ $account['sync'] }}</p>
                                        @elseif($group==='sync' && $account['healthy'])
                                            <form method="POST" action="{{ route('admin.workspace.hub.nango.enable',$provider) }}">
                                                @csrf
                                                <input type="hidden" name="connection" value="{{ $account['id'] }}">
                                                <button class="ws-btn is-primary is-sm">{{ $provider==='google-drive' ? 'Choose files' : 'Enable sync' }}</button>
                                            </form>
                                        @endif
                                    </div>
                                @empty
                                    <small>Not connected</small>
                                @endforelse
                                <form method="POST" target="_blank" rel="noopener" data-ng-connect action="{{ route('admin.workspace.hub.nango.connect',$provider) }}">
                                    @csrf
                                    <button class="ws-btn is-sm">{{ $app['accounts'] ? 'Connect another account' : 'Connect' }} ↗</button>
                                </form>
                            @endif
                        </article>
                    @endforeach
                    </div>
                </section>
            @endif
        @endforeach
    @endif
    <style>
        .ng-apps{display:flex;align-items:center;gap:14px;margin:18px 0}
        .ng-apps input{max-width:360px}
        .ng-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:12px;margin:14px 0 26px}
        .ng-grid article{padding:18px;background:var(--ws-surface);border:1px solid var(--ws-border);border-radius:16px;display:grid;gap:12px;align-content:start;overflow-wrap:anywhere}
        .ng-grid small{color:var(--ws-muted)}
        .ng-grid [hidden]{display:none}
        .ng-grid div form{margin-top:8px}
    </style>
    <script>
    (() => {
        const search=document.getElementById('ng-search');
        search?.addEventListener('input',()=>{
            let count=0;
            document.querySelectorAll('[data-ng-group]').forEach(group=>{
                group.querySelectorAll('[data-app]').forEach(card=>{
                    card.hidden=!card.dataset.app.toLowerCase().includes(search.value.trim().toLowerCase());
                    if(!card.hidden)count++;
                });
                group.hidden=!group.querySelector('[data-app]:not([hidden])');
            });
            document.getElementById('ng-count').textContent=count+' apps';
        });
        let pending=false;
        document.querySelectorAll('[data-ng-connect]').forEach(form=>form.addEventListener('submit',()=>pending=true));
        window.addEventListener('focus',()=>{if(pending)location.reload()});
    })();
    </script>
@endsection
