<?php

use Illuminate\Support\Facades\Http;
use Webkul\Workspace\Platform\IntegrationException;
use Webkul\Workspace\Platform\Nango;

it('restricts Nango sessions and account visibility to the current owner', function () {
    config(['workspace.nango.development'=>'test-only']);
    $tags = [];
    Http::fake(function ($request) use (&$tags) {
        if (str_contains($request->url(), '/connect/sessions')) {
            $tags = $request['tags'];
            expect($request['allowed_integrations'])->toBe(['blacksync-google-mail']);
            return Http::response(['data'=>['connect_link'=>'https://connect.nango.dev/test']]);
        }
        $row = ['provider'=>'google-mail','provider_config_key'=>'blacksync-google-mail','connection_id'=>'fixture','tags'=>$tags];
        if (str_contains($request->url(), '/integrations')) {
            return Http::response(['data'=>[
                ['provider'=>'google-mail','unique_key'=>'blacksync-google-mail','missing_fields'=>[]],
                ['provider'=>'stripe','unique_key'=>'blacksync-stripe','missing_fields'=>[]],
            ]]);
        }
        if (str_contains($request->url(), '/connections/fixture')) {
            return Http::response($row + ['credentials'=>['access_token'=>'fixture-token']]);
        }
        return Http::response(['connections'=>[$row]]);
    });
    $client = app(Nango::class);
    expect($client->connect(3,'google-mail'))->toBe('https://connect.nango.dev/test');
    expect($client->catalog(3,false))->not->toHaveKey('stripe');
    expect($client->catalog(3,false)['google-mail']['accounts'])->toHaveCount(1);
    expect($client->catalog(4,false)['google-mail']['accounts'])->toBe([]);
    $ref = ['id'=>'fixture','user'=>3,'provider'=>'google-mail'];
    expect($client->token($ref))->toBe('fixture-token');
    $ref['user'] = 4;
    expect(fn () => $client->token($ref))->toThrow(IntegrationException::class);
});

it('rejects unexpected hosted connect destinations', function () {
    config(['workspace.nango.development'=>'test-only']);
    Http::fake(['*'=>Http::response(['data'=>['connect_link'=>'https://connect.nango.dev.example.org/']])]);
    expect(fn () => app(Nango::class)->connect(7,'close'))->toThrow(IntegrationException::class);
});
