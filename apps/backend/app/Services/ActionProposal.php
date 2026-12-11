<?php

namespace App\Services;

/**
 * A worker-proposed action awaiting authoritative validation and commit.
 * Laravel treats every proposal as untrusted: ownership, version, FAQ
 * eligibility and idempotency are all re-checked before effect.
 */
class ActionProposal
{
    public const SEND_FAQ_REPLY = 'SEND_FAQ_REPLY';

    public const CREATE_HANDOFF = 'CREATE_HANDOFF';

    public const RECORD_IGNORED = 'RECORD_IGNORED';

    public function __construct(
        public readonly string $action,
        public readonly ?string $reason = null,
        public readonly ?string $faqKey = null,
        public readonly ?string $faqId = null,
        public readonly ?int $faqVersion = null,
        public readonly ?string $summary = null,
        public readonly ?string $suggestedNextAction = null,
        public readonly ?int $expectedConversationVersion = null,
        public readonly ?string $model = null,
        public readonly ?string $provider = null,
        public readonly ?string $policyVersion = null,
        public readonly float $score = 0.0,
        public readonly ?string $decisionReason = null,
        public readonly ?array $decision = null,
    ) {}
}
