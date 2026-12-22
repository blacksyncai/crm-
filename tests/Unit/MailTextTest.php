<?php

use Webkul\Workspace\Services\MailText;

it('keeps table rows and safe link destinations readable without retaining executable HTML', function () {
    $html = '<style>.hidden{display:none}</style><p>New signup</p><table><tr><td>Name</td><td>Christopher</td></tr><tr><td>Industry</td><td>Insurance</td></tr></table><p><a href="https://example.test/account/42">Open account</a></p><a href="javascript:alert(1)">Unsafe link</a><script>secret()</script>';
    $text = MailText::plain($html);
    expect($text)->toContain("Name Christopher\n", "Industry Insurance\n", 'Open account (https://example.test/account/42)')->not->toContain('javascript:', 'secret()', '.hidden', '<table>');
});

it('prefers a plain MIME alternative and never uses a text attachment as the email body', function () {
    $encoded = fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $part = ['parts' => [['mimeType' => 'text/plain', 'filename' => 'private.txt', 'body' => ['data' => $encoded('attachment contents')]], ['mimeType' => 'text/html', 'body' => ['data' => $encoded('<p>HTML alternative</p>')]], ['mimeType' => 'text/plain', 'body' => ['data' => $encoded('Actual plain message')]]]];
    expect(MailText::mime($part))->toBe('Actual plain message');
});

it('makes profile email links clickable while escaping message markup', function () {
    $html = MailText::linked('<script>alert(1)</script> Open (https://example.test/account). Email rep@example.test.')->toHtml();
    expect($html)->toContain('&lt;script&gt;', 'href="https://example.test/account"', 'href="mailto:rep@example.test"', 'rel="noopener noreferrer"')->not->toContain('<script>');
});
