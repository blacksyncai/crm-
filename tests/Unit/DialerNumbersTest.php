<?php

use Webkul\Workspace\Services\DialerNumbers;

it('preserves explicit country codes and rejects ambiguous spreadsheet numbers', function ($input, $expected) {
    expect(DialerNumbers::normalize($input))->toBe($expected);
})->with([
    ['(415) 555-1234', '+14155551234'],
    ['+358 123 4567', '+3581234567'],
    ['0044 20 7946 0958', '+442079460958'],
    ['+1 415 555 1234 ext 9', null],
    ['1.4155551234E+10', null],
    ['++14155551234', null],
]);
