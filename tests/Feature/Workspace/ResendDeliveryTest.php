<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Mail\Transport\ResendTransport;
use Resend\Transporters\HttpTransporter;
use Resend\ValueObjects\ApiKey;
use Resend\ValueObjects\Transporter\BaseUri;
use Resend\ValueObjects\Transporter\Headers;
use Symfony\Component\Mime\Email;

it('delivers system mail over HTTPS with the configured BlackSync sender', function () {
    $history = [];
    $stack = HandlerStack::create(new MockHandler([new Response(200, ['Content-Type' => 'application/json'], json_encode(['id' => 'test-email-id']))]));
    $stack->push(Middleware::history($history));
    $client = new Resend\Client(new HttpTransporter(
        new Client(['handler' => $stack]),
        BaseUri::from('api.resend.com'),
        Headers::withAuthorization(ApiKey::from('re_test_mock_only')),
    ));
    $transport = new ResendTransport($client);
    $message = (new Email)->from('BlackSync CRM <notifications@blacksync.ai>')->to('member@example.test')->subject('Your CRM invitation')->html('<p>Accept your invitation</p>');
    $transport->send($message);
    expect($history)->toHaveCount(1);
    $request = $history[0]['request'];
    expect((string) $request->getUri())->toBe('https://api.resend.com/emails');
    $payload = json_decode((string) $request->getBody(), true);
    expect($payload['from'])->toContain('notifications@blacksync.ai');
    expect($payload['to'])->toBe(['member@example.test']);
    expect($payload['subject'])->toBe('Your CRM invitation');
});
