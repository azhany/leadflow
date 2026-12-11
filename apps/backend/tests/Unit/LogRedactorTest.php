<?php

use App\Logging\RedactingJsonFormatter;
use App\Support\LogRedactor;
use Monolog\Level;
use Monolog\LogRecord;

it('redacts credential and PII-shaped log context keys', function () {
    $context = LogRedactor::context([
        'authorization' => 'Bearer abc.def.ghi',
        'password' => 'hunter2',
        'customer_ref' => '+60-12-3456789',
        'body' => 'sensitive message',
        'event_id' => 'evt-123',
        'nested' => ['api_key' => 'sk-abcdefghijklmnop', 'status' => 'ok'],
    ]);

    expect($context['authorization'])->toBe('[redacted]')
        ->and($context['password'])->toBe('[redacted]')
        ->and($context['customer_ref'])->toBe('[redacted]')
        ->and($context['body'])->toBe('[redacted]')
        ->and($context['event_id'])->toBe('evt-123')
        ->and($context['nested']['api_key'])->toBe('[redacted]')
        ->and($context['nested']['status'])->toBe('ok');
});

it('redacts secret-shaped substrings in log messages and JSON output', function () {
    $formatter = new RedactingJsonFormatter;
    $line = $formatter->format(new LogRecord(
        datetime: new DateTimeImmutable,
        channel: 'test',
        level: Level::Info,
        message: 'request failed with Bearer abcdefghijklmnop and sk-abcdefghijklmnop',
        context: ['token' => 'value', 'event_id' => 'evt-1'],
    ));

    expect($line)->not->toContain('abcdefghijklmnop')
        ->and($line)->toContain('[redacted]')
        ->and($line)->toContain('evt-1');
});
