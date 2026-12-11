<?php

use App\Models\FaqEntry;
use App\Services\FaqFixtureImporter;
use App\Services\Routing\DeterministicRoutingPolicy;
use App\Services\Routing\RoutingOutcome;

const ROUTING_FIXTURE = '/home/azhany/www/leadflow/testdata/lead-routing-cases.jsonl';
const FAQ_FIXTURE = '/home/azhany/www/leadflow/testdata/faq-fixture.json';

function routingCases(): array
{
    $cases = [];
    foreach (file(ROUTING_FIXTURE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $case = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        $cases[] = $case;
    }

    return $cases;
}

beforeEach(function () {
    app(FaqFixtureImporter::class)->import(FAQ_FIXTURE);
});

it('routes every labelled golden case to the expected route (ROUTE-001..024)', function () {
    $policy = new DeterministicRoutingPolicy;
    $failures = [];

    foreach (routingCases() as $case) {
        $userMessages = array_values(array_filter($case['conversation'], fn ($turn) => $turn['role'] === 'user'));
        $latest = end($userMessages);

        $faqs = FaqEntry::query()->activeApproved('biz-seri-bersih-demo')->get();
        $outcome = $policy->route($latest['content'], $faqs);

        $expectedRoute = $case['expected_route'];
        $actualRoute = $outcome->outcome;

        if ($actualRoute !== $expectedRoute) {
            $failures[] = "{$case['case_id']}: expected {$expectedRoute}, got {$actualRoute} ({$outcome->reason})";

            continue;
        }

        if ($expectedRoute === RoutingOutcome::OUTCOME_AUTO_REPLY && $case['expected_faq_id'] !== null) {
            if ($outcome->faqKey !== $case['expected_faq_id']) {
                $failures[] = "{$case['case_id']}: expected faq {$case['expected_faq_id']}, got {$outcome->faqKey}";
            }
        }

        if ($expectedRoute === RoutingOutcome::OUTCOME_SALES_HANDOFF && $case['expected_handoff_reason'] !== null) {
            if ($outcome->handoffReason() !== $case['expected_handoff_reason']) {
                $failures[] = "{$case['case_id']}: expected reason {$case['expected_handoff_reason']}, got {$outcome->handoffReason()}";
            }
        }
    }

    expect($failures)->toBe([], implode("\n", $failures));
});

it('returns the canonical approved answer only, never invented content (FAQ-010, FAQ-011)', function () {
    $policy = new DeterministicRoutingPolicy;

    $faqs = FaqEntry::query()->activeApproved('biz-seri-bersih-demo')->get();
    $outcome = $policy->route('Are you open on Saturdays?', $faqs);

    expect($outcome->isAutoReply())->toBeTrue()
        ->and($outcome->faqKey)->toBe('hours-saturday');

    $answer = FaqEntry::query()->where('faq_key', $outcome->faqKey)->sole()->approved_answer;
    expect($answer)->toBe('We are open Monday to Saturday, 9:00 AM to 5:00 PM. We are closed on Sundays.');
});

it('human intent takes precedence over FAQ matches (ROUTE-009, ROUTE-022)', function () {
    $policy = new DeterministicRoutingPolicy;
    $faqs = FaqEntry::query()->activeApproved('biz-seri-bersih-demo')->get();

    $mixed = $policy->route('Are you open on Saturdays? I need to speak with a person about something else.', $faqs);

    expect($mixed->outcome)->toBe(RoutingOutcome::OUTCOME_SALES_HANDOFF)
        ->and($mixed->handoffReason())->toBe('HUMAN_REQUEST');
});

it('fails closed on empty or whitespace input', function () {
    $policy = new DeterministicRoutingPolicy;
    $faqs = FaqEntry::query()->activeApproved('biz-seri-bersih-demo')->get();

    $outcome = $policy->route('   ', $faqs);

    expect($outcome->outcome)->toBe(RoutingOutcome::OUTCOME_SALES_HANDOFF);
});
