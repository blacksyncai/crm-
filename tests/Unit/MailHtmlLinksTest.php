<?php

use Tests\TestCase;
use Webkul\Workspace\Services\MailHtml;

uses(TestCase::class);

it('links bare URLs in formatted messages while retaining tables and existing anchors', function () {
    $html = app(MailHtml::class)->render('<table><tr><td>Name</td><td>Christopher</td></tr></table><p>Open https://example.test/account/42.</p><a href="https://example.test/original">Original</a>');
    expect($html)->toContain('<table>', 'href="https://example.test/account/42"', 'target="_blank"', 'noopener', 'Christopher');
    expect(substr_count($html, '<a '))->toBe(2);
});

it('does not interpret markup or unsafe schemes while linking formatted email text', function () {
    $html = app(MailHtml::class)->render('<p>&lt;img src=x onerror=alert(1)&gt; https://example.test/?a=1&amp;b=2 javascript:alert(1)</p><script>alert(1)</script>');
    expect($html)->not->toContain('<script', '<img', 'href="javascript:')->toContain('&lt;img', 'https://example.test/?a=1&amp;b=2');
});
