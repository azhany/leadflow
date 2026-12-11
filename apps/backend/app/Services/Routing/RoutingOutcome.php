<?php

namespace App\Services\Routing;

/**
 * Immutable result of deterministic (or decision-model assisted) routing.
 *
 * outcome: AUTO_REPLY | SALES_HANDOFF
 * reason:  faq_match | booking_request | custom_quote | human_request | complaint
 *          | unsupported_question | uncertain_intent | ai_provider_failure
 * handoffReason mirrors reason for handoffs (UPPER_SNAKE for storage).
 */
final class RoutingOutcome
{
    public const OUTCOME_AUTO_REPLY = 'AUTO_REPLY';

    public const OUTCOME_SALES_HANDOFF = 'SALES_HANDOFF';

    public const POLICY_VERSION = 'deterministic-policy/v1';

    public function __construct(
        public readonly string $outcome,
        public readonly string $reason,
        public readonly ?string $faqKey,
        public readonly ?string $faqLanguage,
        public readonly float $score,
        public readonly string $policyVersion = self::POLICY_VERSION,
    ) {}

    public function isAutoReply(): bool
    {
        return $this->outcome === self::OUTCOME_AUTO_REPLY;
    }

    public function handoffReason(): ?string
    {
        if ($this->outcome !== self::OUTCOME_SALES_HANDOFF) {
            return null;
        }

        return match ($this->reason) {
            'booking_request' => 'BOOKING_REQUEST',
            'custom_quote' => 'CUSTOM_QUOTE',
            'human_request' => 'HUMAN_REQUEST',
            'complaint' => 'COMPLAINT',
            'ai_provider_failure' => 'AI_PROVIDER_FAILURE',
            'invalid_decision' => 'INVALID_DECISION',
            'unsupported_question' => 'UNSUPPORTED_QUESTION',
            default => 'UNCERTAIN_INTENT',
        };
    }
}
