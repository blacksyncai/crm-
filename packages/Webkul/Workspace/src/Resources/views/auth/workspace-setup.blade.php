<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Setting up your workspace · BlackSync</title><link rel="icon" href="{{ asset('branding/blacksync-icon.svg') }}">
<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:radial-gradient(at 10% 0%,#e1e6e1,transparent 60%),#efefed;color:#182129;font:15px system-ui,sans-serif}.card{max-width:460px;padding:36px;background:#fff;border-radius:18px;box-shadow:0 10px 40px #0001;text-align:center}.spin{width:34px;height:34px;margin:0 auto 18px;border:3px solid #f0d8c8;border-top-color:#d2522b;border-radius:50%;animation:s 1s linear infinite}@keyframes s{to{transform:rotate(360deg)}}p{color:#5b6670}</style></head>
<body><div class="card"><img src="{{ asset('branding/blacksync-logo.svg') }}" alt="BlackSync" style="height:28px;margin-bottom:22px"><div class="spin" id="spin"></div>
<h1 style="font-size:22px;margin:0 0 8px">Setting up {{ $tenant->name }}</h1><p id="msg">Creating your private CRM workspace. This usually takes under a minute.</p></div>
<script>
(async function poll(){
  try {
    const r = await fetch(@json(route('admin.workspace.onboarding.status')), {headers:{Accept:'application/json'}});
    const d = await r.json();
    if (d.ready && d.url) { window.location = d.url; return; }
    if (d.message) { document.getElementById('msg').textContent = d.message; document.getElementById('spin').hidden = true; return; }
  } catch (e) {}
  setTimeout(poll, 2500);
})();
</script></body></html>
