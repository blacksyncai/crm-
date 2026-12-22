<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

it('lists the keyboard shortcuts on every workspace page', function () {
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.leads.index'))
        ->assertOk()
        ->assertSee('id="ws-shortcuts"', false)
        ->assertSee('Keyboard shortcuts')
        ->assertSee(route('admin.workspace.tasks.index'), false);
});

it('gives every pipeline card a Move to stage menu for touch and keyboard', function () {
    $response = test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.opportunities.index'))->assertOk();

    if (! str_contains($response->getContent(), 'class="ws-card"')) {
        $this->markTestSkipped('No open opportunities in this database.');
    }
    $response->assertSee('data-ws-move', false)->assertSee('Move to another stage');
});
