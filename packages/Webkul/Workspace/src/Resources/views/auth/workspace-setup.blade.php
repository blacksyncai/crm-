<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#efefed"><title>Setting up your workspace · BlackSync</title><link rel="icon" href="{{ asset('branding/blacksync-icon.svg') }}">
<style>
*{box-sizing:border-box}body{margin:0;min-height:100dvh;display:grid;place-items:center;padding:16px;background:radial-gradient(1200px 600px at 15% -10%,#dfe6e2,transparent 60%),radial-gradient(900px 500px at 110% 110%,#e8e4dc,transparent 60%),#efefed;color:#14202a;font:15px/1.5 ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;-webkit-font-smoothing:antialiased}
.card{width:100%;max-width:440px;padding:36px 32px;background:#fff;border-radius:24px;box-shadow:0 24px 48px -24px #14202a33,0 0 0 1px #14202a0d;text-align:center}
.logo{height:30px;margin-bottom:26px}h1{font-size:22px;letter-spacing:-.01em;margin:0 0 6px}p{color:#5b6670;margin:0}
.bar{height:6px;border-radius:999px;background:#eef0ee;overflow:hidden;margin:24px 0 20px}.bar i{display:block;height:100%;width:8%;border-radius:inherit;background:#14202a;transition:width .8s ease}
ol{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:9px;text-align:left;font-size:14px;color:#8a949c}
ol li::before{content:"";display:inline-block;width:8px;height:8px;border-radius:50%;background:#d5dad7;margin-right:10px;vertical-align:middle}
ol li.done{color:#14202a}ol li.done::before{background:#1f9d63}ol li.on{color:#14202a}ol li.on::before{background:#14202a;animation:p 1s infinite}@keyframes p{50%{opacity:.3}}
.err{margin-top:18px;padding:12px 14px;border-radius:14px;background:#fdeeee;color:#8f1f1f;text-align:left}
.err a{color:inherit}
@media (prefers-reduced-motion:reduce){ol li.on::before{animation:none}.bar i{transition:none}}
</style></head>
<body><main class="card" aria-live="polite">
<img class="logo" src="{{ asset('branding/blacksync-logo.svg') }}" alt="BlackSync">
<h1 id="title">Setting up {{ $tenant->name }}</h1><p id="msg">Your private workspace. Usually ready in under a minute.</p>
<div class="bar" aria-hidden="true"><i id="bar"></i></div>
<ol id="steps"><li class="on">Creating your private workspace</li><li>Adding your pipeline and stages</li><li>Setting up your inbox, tasks and calendar</li><li>Signing you in</li></ol>
<div class="err" id="err" role="alert" hidden></div>
</main>
<script>
(function(){
  const steps=[...document.querySelectorAll('#steps li')],bar=document.getElementById('bar');let at=0;const started=Date.now();
  const show=n=>{at=Math.max(at,Math.min(n,steps.length-1));steps.forEach((li,i)=>{li.className=i<at?'done':(i===at?'on':'')});bar.style.width=Math.max(8,Math.round((at+.5)/steps.length*100))+'%'};
  const tick=setInterval(()=>{const s=(Date.now()-started)/1000;show(s>24?2:s>9?1:0)},700);
  (async function poll(){
    try{
      const r=await fetch(@json(route('admin.workspace.onboarding.status')),{headers:{Accept:'application/json'}});const d=await r.json();
      if(d.ready&&d.url){clearInterval(tick);show(3);bar.style.width='100%';document.getElementById('title').textContent='Your workspace is ready';setTimeout(()=>{window.location=d.url},350);return}
      if(d.message){clearInterval(tick);const e=document.getElementById('err');e.textContent=d.message;e.hidden=false;document.getElementById('steps').hidden=true;document.querySelector('.bar').hidden=true;return}
    }catch(e){}
    setTimeout(poll,2000);
  })();
})();
</script></body></html>
