<?php

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(fn () => config(['app.debug' => false]));

function renderError(Throwable $e, bool $json = false)
{
    $request = Request::create('/admin/workspace/leads', 'POST', [], [], [], $json ? ['HTTP_ACCEPT' => 'application/json'] : []);

    return app(ExceptionHandler::class)->render($request, $e);
}

it('shows a refused page with its real status and reason instead of a blanket 500', function () {
    $response = renderError(new HttpException(422, 'Choose a contact at Acme first.'));

    expect($response->getStatusCode())->toBe(422)
        ->and($response->getContent())->toContain('Choose a contact at Acme first.')->toContain('Check the details');
});

it('explains rate limits in plain words and keeps Retry-After', function () {
    $response = renderError(new HttpException(429, 'Too Many Attempts.', null, ['Retry-After' => 30]));

    expect($response->getStatusCode())->toBe(429)
        ->and($response->headers->get('Retry-After'))->toBe('30')
        ->and($response->getContent())->toContain('Slow down a little')->not->toContain('Too Many Attempts.');
});

it('keeps JSON errors as JSON', function () {
    $response = renderError(new HttpException(422, 'That lead no longer exists.'), true);

    expect($response->getStatusCode())->toBe(422)->and($response->getData(true)['message'])->toBe('That lead no longer exists.');
});

it('still hides unexpected failures behind a 500', function () {
    $response = renderError(new RuntimeException('secret detail'));

    expect($response->getStatusCode())->toBe(500)->and($response->getContent())->not->toContain('secret detail');
});
