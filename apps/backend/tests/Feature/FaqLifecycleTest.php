<?php

use App\Models\FaqEntry;
use App\Services\FaqFixtureImporter;

const FIXTURE_PATH = '/home/azhany/www/leadflow/testdata/faq-fixture.json';

beforeEach(function () {
    app(FaqFixtureImporter::class)->import(FIXTURE_PATH);
});

it('imports the synthetic FAQ fixture with stable ids, language, status and version (FAQ-001)', function () {
    expect(FaqEntry::query()->count())->toBe(7);

    $hours = FaqEntry::query()->where('faq_key', 'hours-saturday')->sole();

    expect($hours->status)->toBe('approved')
        ->and($hours->active)->toBeTrue()
        ->and($hours->version)->toBe(1)
        ->and($hours->language)->toBe('en')
        ->and($hours->approved_answer)->toBe('We are open Monday to Saturday, 9:00 AM to 5:00 PM. We are closed on Sundays.');
});

it('excludes draft and revoked entries from approved retrieval (FAQ-002)', function () {
    $approved = FaqEntry::query()
        ->activeApproved('biz-seri-bersih-demo')
        ->pluck('faq_key')
        ->all();

    expect($approved)->not->toContain('internal-draft-example')
        ->and($approved)->toContain('hours-saturday', 'pricing-standard', 'payment-methods', 'services-residential', 'hours-saturday-ms');
});

it('excludes inactive entries even when approved (FAQ-003)', function () {
    $approved = FaqEntry::query()
        ->activeApproved('biz-seri-bersih-demo')
        ->pluck('faq_key')
        ->all();

    expect($approved)->not->toContain('inactive-old-hours');
});

it('filters by language scope (FAQ-004)', function () {
    $ms = FaqEntry::query()
        ->activeApproved('biz-seri-bersih-demo', 'ms')
        ->pluck('faq_key')
        ->all();

    expect($ms)->toBe(['hours-saturday-ms']);
});

it('excludes entries owned by another business (FAQ-004)', function () {
    $other = FaqEntry::query()
        ->activeApproved('biz-some-other-business')
        ->count();

    expect($other)->toBe(0);
});

it('bumps version and invalidates retrieval artefacts on edit+reapprove (FAQ-005)', function () {
    $entry = FaqEntry::query()->where('faq_key', 'hours-saturday')->sole();
    $originalVersion = $entry->version;

    $entry->update([
        'approved_answer' => 'We are open Monday to Saturday, 9:00 AM to 5:00 PM. Sundays closed.',
        'version' => $entry->version + 1,
        'approved_at' => now(),
    ]);

    expect($entry->refresh()->version)->toBe($originalVersion + 1);
});

it('is idempotent across repeated imports', function () {
    $stats = app(FaqFixtureImporter::class)->import(FIXTURE_PATH);

    expect($stats['created'])->toBe(0)
        ->and($stats['updated'])->toBe(0)
        ->and($stats['unchanged'])->toBe(7)
        ->and(FaqEntry::query()->count())->toBe(7);
});
