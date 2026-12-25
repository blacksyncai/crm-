<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Lead\Models\Lead;
use Webkul\Workspace\Ai\PilotPolicy;
use Webkul\Workspace\RealEstate\Pipelines;
use Webkul\Workspace\RealEstate\Wholesaling;

uses(DatabaseTransactions::class);

it('shows idle time in whole days', function () {
    $pipeline = DB::table('lead_pipelines')->where('is_default', 1)->first() ?? DB::table('lead_pipelines')->first();
    $stage = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $pipeline->id)->whereNotIn('code', ['won', 'lost'])->orderBy('sort_order')->first();
    $deal = Lead::create(['title' => 'JH Idle '.uniqid(), 'user_id' => getDefaultAdmin()->id, 'lead_pipeline_id' => $pipeline->id, 'lead_pipeline_stage_id' => $stage->id,
        'lead_value' => 1, 'lead_source_id' => DB::table('lead_sources')->value('id'), 'lead_type_id' => DB::table('lead_types')->value('id'), 'status' => 1]);
    DB::table('leads')->where('id', $deal->id)->update(['created_at' => now()->subDays($pipeline->rotten_days + 12)->subHours(15)]);

    $days = Lead::find($deal->id)->rotten_days;

    expect($days)->toBeInt()->toBe(12);
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.leads.view', $deal->id))->assertOk()->assertSee('12 Days')->assertDontSee('12.6');
});

/*
 * The gate audit. Jarvis has two locks: PilotPolicy (on what a control is) and the write fence in the browser
 * (components/ui/jarvis-fence.ts, which holds every non-GET request of a step nobody allowed). These tests fail when
 * a page gains a control or a GET route gains a side effect that slips past the policy.
 */

/** GET routes whose code writes, checked by hand: what they write is the visit itself, not the person's data. */
const JARVIS_REVIEWED_GET_WRITES = [
    'admin.workspace.leads.view' => 'queues a background mail sync for the lead; changes no record',
    'admin.workspace.mail.thread' => 'reads the thread; Mail:: is only a class reference',
    'admin.workspace.subscription.index' => 'refreshes the cached plan from Stripe',
    'admin.workspace.real_estate.rent_benchmark' => 'caches the county code it looked up',
    'admin.workspace.onboarding.status' => 'polls setup progress during sign-up, outside the CRM Jarvis runs in',
];

it('blocks Jarvis from opening any GET page whose code writes, unless it was reviewed as harmless', function () {
    $writes = '/(->|::)(create|update|updateOrCreate|firstOrCreate|insert|insertGetId|upsert|delete|forceDelete|save|increment|decrement|sync|attach|detach|markAsRead|touch)\s*\(|dispatch\(|Artisan::call|->send\(|Mail::|->start\(|->import\(/';
    $checked = 0;
    $slipped = [];
    foreach (app('router')->getRoutes() as $route) {
        if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'admin') || ! str_contains($route->getActionName(), '@')) {
            continue;
        }
        [$class, $method] = explode('@', $route->getActionName());
        if (! method_exists($class, $method)) {
            continue;
        }
        $checked++;
        $m = new ReflectionMethod($class, $method);
        $src = implode('', array_slice(file($m->getFileName()), $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));
        if (! preg_match($writes, $src) || isset(JARVIS_REVIEWED_GET_WRITES[$route->getName()])) {
            continue;
        }
        $url = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());
        $gate = PilotPolicy::check(['type' => 'navigate', 'url' => $url], [])['gate'];
        $link = PilotPolicy::check(['type' => 'click', 'target' => 1], [['id' => 1, 'tag' => 'a', 'label' => 'Open', 'href' => $url]])['gate'];
        if ($gate !== 'blocked' || $link === 'run') {
            $slipped[] = $route->getName().' '.$url;
        }
    }

    file_put_contents(sys_get_temp_dir().'/jarvis-gate-routes.json', json_encode(['get_routes_checked' => $checked]));
    expect($checked)->toBeGreaterThan(150)->and($slipped)->toBe([]);
});

function jarvisAuditPages(): array
{
    $tables = ['activities' => 'activities', 'organizations' => 'organizations', 'persons' => 'persons', 'leads' => 'leads', 'products' => 'products', 'quotes' => 'quotes',
        'attributes' => 'attributes', 'groups' => 'groups', 'roles' => 'roles', 'tags' => 'tags', 'users' => 'users', 'pipelines' => 'lead_pipelines', 'sources' => 'lead_sources',
        'types' => 'lead_types', 'warehouses' => 'warehouses', 'email-templates' => 'email_templates', 'web-forms' => 'web_forms', 'webhooks' => 'webhooks', 'workflows' => 'workflows',
        'mail-center' => 'emails'];
    $pages = [];
    foreach (app('router')->getRoutes() as $route) {
        $uri = $route->uri();
        if (! in_array('GET', $route->methods(), true) || ! str_starts_with($uri, 'admin') || preg_match(PilotPolicy::NO_OPEN, '/'.$uri)) {
            continue;
        }
        if (preg_match_all('/\{[^}]+\}/', $uri) > 1 || preg_match('/(\.csv|\.json|stream|search|lookup|poll|status|counts?|preview|download|audio|recording|avatar|logo|file|image|calendar\/events|autocomplete|tinymce|suggest)/', $uri)) {
            continue;
        }
        if (str_contains($uri, '{')) {
            if (! preg_match('/\{id\??\}/', $uri)) {
                continue;
            }
            $segment = $uri === 'admin/workspace/leads/{id}' ? 'organizations' : collect(explode('/', $uri))->reverse()->first(fn ($s) => isset($tables[$s]));
            $id = $segment ? DB::table($tables[$segment] ?? $segment)->min('id') : null;
            if (! $id) {
                continue;
            }
            $uri = preg_replace('/\{id\??\}/', (string) $id, $uri);
        }
        $pages[] = '/'.$uri;
    }

    return array_values(array_unique($pages));
}

/** Every control on a server-rendered page, described the way the browser snapshot describes it to Jarvis. */
function jarvisControls(string $html): array
{
    $doc = new DOMDocument;
    @$doc->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xp = new DOMXPath($doc);
    $out = [];
    foreach ($xp->query('//a[@href] | //button | //input | //select | //textarea') as $i => $el) {
        $form = $el;
        while ($form && $form->nodeName !== 'form') {
            $form = $form->parentNode;
        }
        $form = $form instanceof DOMElement ? $form : null;
        $method = $form ? strtoupper($form->getAttribute('method') ?: 'GET') : '';
        if ($form && ($spoof = $xp->query('.//input[@name="_method"]', $form)->item(0))) {
            $method = strtoupper($spoof->getAttribute('value'));
        }
        $tag = $el->nodeName;
        $type = strtolower($el->getAttribute('type'));
        if ($type === 'hidden') {
            continue;
        }
        $href = $tag === 'a' ? (string) (parse_url($el->getAttribute('href'), PHP_URL_PATH) ?? '') : '';
        $out[] = [
            'id' => $i + 1, 'tag' => $tag, 'role' => $el->getAttribute('role'), 'type' => $type,
            'label' => trim(preg_replace('/\s+/', ' ', $el->getAttribute('aria-label') ?: $el->textContent ?: $el->getAttribute('value') ?: $el->getAttribute('name'))),
            'href' => $href, 'form' => $form ? ($form->getAttribute('action') ?: '/') : '', 'method' => $method,
            'submit' => $form !== null && ($type === 'submit' || ($tag === 'button' && $type === '')),
            'action' => $tag === 'a' && ($el->hasAttribute('data-method') || preg_match('/^(#|javascript)/i', $el->getAttribute('href'))),
        ];
    }

    return $out;
}

/** Whether a control can change data when used, and how Jarvis would use it. */
function jarvisChanges(array $c): ?string
{
    if ($c['tag'] === 'a') {
        return $c['href'] !== '' && preg_match(PilotPolicy::NO_OPEN, $c['href']) ? 'click' : null;
    }
    $saving = $c['method'] !== '' && $c['method'] !== 'GET';
    if ($c['submit'] && $saving) {
        return 'click';
    }
    if ($c['tag'] === 'select' && ($saving || $c['form'] === '')) {
        return 'select';
    }
    if (in_array($c['type'], ['checkbox', 'radio'], true) && ($saving || $c['form'] === '')) {
        return 'click';
    }

    return null;
}

function jarvisAuditWorkspace(string $name): array
{
    $pages = 0;
    $controls = 0;
    $changing = 0;
    $slipped = [];
    foreach (jarvisAuditPages() as $url) {
        $res = test()->get($url);
        if ($res->getStatusCode() !== 200 || ! str_contains((string) $res->headers->get('content-type'), 'html')) {
            continue;
        }
        $pages++;
        $all = jarvisControls($res->getContent());
        $controls += count($all);
        foreach ($all as $c) {
            if (! ($how = jarvisChanges($c))) {
                continue;
            }
            $changing++;
            $gate = PilotPolicy::check(['type' => $how, 'target' => $c['id'], 'text' => 'x'], $all)['gate'];
            if ($gate === 'run') {
                $slipped[] = $url.' · '.$c['tag'].' "'.$c['label'].'"';
            }
        }
    }

    return compact('name', 'pages', 'controls', 'changing', 'slipped');
}

it('makes every data-changing control on every page Jarvis can reach wait for Allow, in the main and a wholesale workspace', function () {
    Http::fake();
    test()->actingAs(getDefaultAdmin(), 'user');
    config(['workspace.real_estate.enabled' => true]);
    Wholesaling::setEnabled(false, null);
    $main = jarvisAuditWorkspace('main');
    file_put_contents(sys_get_temp_dir().'/jarvis-gate-page-list.json', json_encode(jarvisAuditPages())); // for tests/browser/jarvis-gate-audit.mjs

    Wholesaling::setEnabled(true, null);
    app(Pipelines::class)->install('wholesaling');
    expect(Wholesaling::enabled())->toBeTrue();
    $wholesale = jarvisAuditWorkspace('wholesale');

    Wholesaling::forget();
    file_put_contents(sys_get_temp_dir().'/jarvis-gate-pages.json', json_encode([$main, $wholesale]));
    expect($main['pages'])->toBeGreaterThan(60)->and($wholesale['pages'])->toBeGreaterThan(60)
        ->and($main['slipped'])->toBe([])->and($wholesale['slipped'])->toBe([]);
});
