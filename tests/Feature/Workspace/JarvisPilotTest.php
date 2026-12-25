<?php

use Illuminate\Support\Facades\Http;
use Webkul\Workspace\Ai\PilotPolicy;

function pilotReply(array $json): array
{
    return ['choices' => [['message' => ['role' => 'assistant', 'content' => json_encode($json)]]], 'usage' => ['total_tokens' => 50]];
}

function pilotPage(): array
{
    return ['path' => '/admin/workspace/leads', 'title' => 'Leads', 'text' => 'Leads 45', 'elements' => [
        ['id' => 1, 'tag' => 'a', 'label' => '6625 Buckingham, Allen Park, MI', 'href' => '/admin/workspace/leads/2'],
        ['id' => 2, 'tag' => 'button', 'label' => 'Send email', 'form' => '/admin/workspace/leads/2/email', 'method' => 'POST', 'submit' => true],
        ['id' => 3, 'tag' => 'input', 'type' => 'search', 'label' => 'Search leads'],
        ['id' => 4, 'tag' => 'input', 'type' => 'password', 'label' => 'Password'],
        ['id' => 5, 'tag' => 'a', 'label' => 'Call', 'href' => 'tel:+13135550100'],
        ['id' => 6, 'tag' => 'button', 'label' => 'Delete lead'],
        ['id' => 7, 'tag' => 'button', 'label' => 'Save notes', 'method' => 'POST', 'submit' => true],
    ]];
}

it('lets Jarvis open pages and type, but makes sending, calling, deleting and saving wait for an OK', function () {
    $e = pilotPage()['elements'];
    expect(PilotPolicy::check(['type' => 'click', 'target' => 1], $e)['gate'])->toBe('run')
        ->and(PilotPolicy::check(['type' => 'type', 'target' => 3, 'text' => 'Buckingham'], $e)['gate'])->toBe('run')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 2], $e))->toMatchArray(['gate' => 'confirm', 'why' => 'This could send a message.'])
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 5], $e)['gate'])->toBe('confirm')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 6], $e)['why'])->toBe('This could delete or change records.')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 7], $e))->toMatchArray(['gate' => 'confirm', 'why' => 'This saves a change.']);
});

it('refuses passwords, unknown controls, other sites, signing out and switching workspaces', function () {
    $e = pilotPage()['elements'];
    expect(PilotPolicy::check(['type' => 'type', 'target' => 4, 'text' => 'x'], $e)['gate'])->toBe('blocked')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 99], $e)['gate'])->toBe('blocked')
        ->and(PilotPolicy::check(['type' => 'navigate', 'url' => 'https://evil.example/admin'], $e)['gate'])->toBe('blocked')
        ->and(PilotPolicy::check(['type' => 'navigate', 'url' => '/admin/logout'], $e)['gate'])->toBe('blocked')
        ->and(PilotPolicy::check(['type' => 'navigate', 'url' => '/admin/workspace/owner/workspaces/1/open'], $e)['gate'])->toBe('blocked')
        ->and(PilotPolicy::check(['type' => 'navigate', 'url' => '/admin/workspace/leads?q=Mead'], $e)['gate'])->toBe('run')
        ->and(PilotPolicy::check(['type' => 'hack'], $e)['gate'])->toBe('blocked');
});

it('returns the next step with the policy decision, whatever the model asks for', function () {
    config(['workspace.ai.key' => 'test-key', 'workspace.ai.url' => 'https://api.mistral.ai/v1']);
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(pilotReply(['say' => 'Opening the Buckingham lead', 'action' => ['type' => 'click', 'target' => 1]]))
        ->push(pilotReply(['say' => 'Sending the email', 'action' => ['type' => 'click', 'target' => 2]]))
        ->push(pilotReply(['say' => 'Done', 'action' => ['type' => 'done', 'text' => 'It is worth $135,284 by the county estimate.']]))]);
    $as = test()->actingAs(getDefaultAdmin(), 'user');

    $as->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Open 6625 Buckingham', 'page' => pilotPage()])->assertOk()
        ->assertJson(['gate' => 'run', 'say' => 'Opening the Buckingham lead', 'action' => ['type' => 'click', 'target' => 1], 'step' => 1]);
    $as->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Email them', 'page' => pilotPage(), 'done' => [['action' => ['type' => 'click', 'target' => 1], 'result' => 'clicked']]])->assertOk()
        ->assertJson(['gate' => 'confirm', 'target' => ['id' => 2, 'label' => 'Send email'], 'step' => 2]);
    $as->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'What is it worth?', 'page' => pilotPage()])->assertOk()
        ->assertJson(['gate' => 'run', 'action' => ['type' => 'done', 'text' => 'It is worth $135,284 by the county estimate.']]);
});

it('stops after the step limit without asking the model', function () {
    config(['workspace.ai.key' => 'test-key', 'workspace.ai.url' => 'https://api.mistral.ai/v1']);
    Http::fake();
    $done = array_fill(0, 15, ['action' => ['type' => 'click', 'target' => 1], 'result' => 'clicked']);
    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Loop', 'page' => pilotPage(), 'done' => $done])->assertOk()
        ->assertJson(['action' => ['type' => 'ask'], 'step' => 16]);
    Http::assertNothingSent();
});

it('shows Jarvis on screen in the CRM layout', function () {
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.leads.index'))->assertOk()->assertSee('pilotUrl', false);
});
