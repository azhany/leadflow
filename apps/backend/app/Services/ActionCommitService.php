<?php

namespace App\Services;

use App\Enums\ConversationOwner;
use App\Enums\ConversationStatus;
use App\Models\AgentDecision;
use App\Models\AuditEvent;
use App\Models\Conversation;
use App\Models\CustomerSession;
use App\Models\FaqEntry;
use App\Models\InboundEvent;
use App\Models\Message;
use App\Models\OutboundMessage;
use App\Models\SalesHandoff;
use App\Models\SimulatedDelivery;
use App\Services\Routing\DeterministicRoutingPolicy;
use App\Services\Routing\RoutingOutcome;
use Illuminate\Support\Facades\DB;

/**
 * Decides and commits the authoritative effect of one inbound event.
 * Single transaction: row lock on the conversation, ownership re-check,
 * idempotent action writes, audit trail. Never calls external providers.
 *
 * Two entry points share the same guarded commit path:
 *  - process(): Sprint-1 inline deterministic baseline (Laravel-side decision)
 *  - commitProposal(): Go worker submits a proposal; Laravel re-validates everything
 */
class ActionCommitService
{
    private const NEXT_ACTIONS = [
        'BOOKING_REQUEST' => 'Sales to contact the customer to confirm appointment details and availability.',
        'CUSTOM_QUOTE' => 'Sales to qualify the requirement and prepare a custom quotation.',
        'HUMAN_REQUEST' => 'Sales to respond to the customer\'s request to speak with a person.',
        'COMPLAINT' => 'Sales to review the complaint history and contact the customer.',
        'UNSUPPORTED_QUESTION' => 'Sales to confirm service coverage/scope and reply, or advise the customer accordingly.',
        'UNCERTAIN_INTENT' => 'Sales to review the conversation and clarify what the customer needs.',
        'AI_PROVIDER_FAILURE' => 'Sales to review the conversation; the automated assistant was unavailable.',
        'INVALID_DECISION' => 'Sales to review the conversation; the automated assistant could not decide safely.',
    ];

    public function __construct(
        private readonly ConversationTransitionService $transitions,
        private readonly DeterministicRoutingPolicy $policy,
    ) {}

    /**
     * Sprint-1 inline path: deterministic decide + commit in one transaction.
     */
    public function process(InboundEvent $event): ActionCommitResult
    {
        return DB::transaction(function () use ($event) {
            [$locked, $lockedEvent] = $this->lockEventAndConversation($event);

            if ($lockedEvent->status === 'processed') {
                return $this->priorResult($locked, $lockedEvent);
            }

            if (! $this->isBotOwned($locked)) {
                return $this->ignoreSalesOwned($locked, $lockedEvent);
            }

            $latestUserMessage = $this->latestUserMessage($locked, $lockedEvent);
            $faqs = FaqEntry::query()->activeApproved($locked->business_id)->get();

            $started = hrtime(true);
            $outcome = $this->policy->route($latestUserMessage, $faqs);
            $latencyMs = (int) ((hrtime(true) - $started) / 1_000_000);

            if ($outcome->isAutoReply()) {
                $faq = FaqEntry::query()
                    ->activeApproved($locked->business_id)
                    ->where('faq_key', $outcome->faqKey)
                    ->first();

                if ($faq !== null) {
                    $proposal = new ActionProposal(
                        action: ActionProposal::SEND_FAQ_REPLY,
                        faqKey: $faq->faq_key,
                        model: 'deterministic',
                        provider: 'none',
                        policyVersion: RoutingOutcome::POLICY_VERSION,
                        score: $outcome->score,
                        decisionReason: $outcome->reason,
                    );

                    return $this->commitProposalLocked($locked, $lockedEvent, $proposal, $latencyMs);
                }

                $outcome = new RoutingOutcome(RoutingOutcome::OUTCOME_SALES_HANDOFF, 'unsupported_question', null, null, 0.0);
            }

            $proposal = new ActionProposal(
                action: ActionProposal::CREATE_HANDOFF,
                reason: $outcome->handoffReason(),
                model: 'deterministic',
                provider: 'none',
                policyVersion: RoutingOutcome::POLICY_VERSION,
                score: $outcome->score,
                decisionReason: $outcome->reason,
            );

            return $this->commitProposalLocked($locked, $lockedEvent, $proposal, $latencyMs);
        });
    }

    /**
     * Worker path: validate and commit an externally proposed action.
     */
    public function commitProposal(InboundEvent $event, ActionProposal $proposal): ActionCommitResult
    {
        return DB::transaction(function () use ($event, $proposal) {
            [$locked, $lockedEvent] = $this->lockEventAndConversation($event);

            if ($lockedEvent->status === 'processed') {
                return $this->priorResult($locked, $lockedEvent);
            }

            if (! $this->isBotOwned($locked)) {
                return $this->ignoreSalesOwned($locked, $lockedEvent);
            }

            if ($proposal->expectedConversationVersion !== null && $proposal->expectedConversationVersion !== $locked->version) {
                AuditEvent::record('internal_api', (string) $locked->getKey(), 'action.stale_rejected', null, [
                    'expected_version' => $proposal->expectedConversationVersion,
                    'actual_version' => $locked->version,
                    'action' => $proposal->action,
                ], ['source_event_id' => $lockedEvent->provider_event_id]);

                return new ActionCommitResult(ActionCommitResult::STALE_VERSION, $proposal->action, null, null, $locked->version, $proposal->reason);
            }

            return $this->commitProposalLocked($locked, $lockedEvent, $proposal, 0);
        });
    }

    /**
     * Shared commit path. Caller holds a transaction and the row locks.
     */
    private function commitProposalLocked(Conversation $locked, InboundEvent $lockedEvent, ActionProposal $proposal, int $latencyMs): ActionCommitResult
    {
        if ($proposal->action === ActionProposal::RECORD_IGNORED) {
            $this->recordDecision($lockedEvent, 'ignored_sales_owned', $proposal->decisionReason, null, $proposal->score, $locked->version, $proposal->policyVersion, $latencyMs, $proposal->model, $proposal->provider, $proposal->decision);
            $this->markProcessed($lockedEvent);

            return new ActionCommitResult(ActionCommitResult::IGNORED_SALES_OWNED, null, null, null, $locked->version, null);
        }

        if ($proposal->action === ActionProposal::SEND_FAQ_REPLY) {
            $faq = $proposal->faqKey === null
                ? null
                : FaqEntry::query()->activeApproved($locked->business_id)->where('faq_key', $proposal->faqKey)->sharedLock()->first();

            $staleEvidence = $faq !== null
                && (($proposal->faqId !== null && $proposal->faqId !== (string) $faq->getKey())
                    || ($proposal->faqVersion !== null && $proposal->faqVersion !== $faq->version));

            if ($faq !== null && ! $staleEvidence) {
                return $this->commitFaqReply($locked, $lockedEvent, $faq, $proposal, $latencyMs);
            }

            // Proposed FAQ no longer approved/active, or its evidence changed
            // since retrieval (deactivated/edited mid-flight): fail closed to
            // a handoff — never reply from stale evidence (STORY-020 AC-04).
            AuditEvent::record('internal_api', (string) $locked->getKey(), 'action.faq_evidence_rejected', null, [
                'faq_key' => $proposal->faqKey,
                'faq_entry_id' => $proposal->faqId,
                'proposed_faq_version' => $proposal->faqVersion,
                'current_faq_version' => $faq?->version,
                'faq_still_approved_active' => $faq !== null,
            ], ['source_event_id' => $lockedEvent->provider_event_id]);

            $proposal = new ActionProposal(
                action: ActionProposal::CREATE_HANDOFF,
                reason: 'UNSUPPORTED_QUESTION',
                summary: $proposal->summary,
                suggestedNextAction: $proposal->suggestedNextAction,
                model: $proposal->model,
                provider: $proposal->provider,
                policyVersion: $proposal->policyVersion,
                score: $proposal->score,
                decisionReason: $faq === null ? 'faq_no_longer_approved' : 'faq_evidence_stale',
            );
        }

        return $this->commitHandoff($locked, $lockedEvent, $proposal, $latencyMs);
    }

    private function commitFaqReply(Conversation $locked, InboundEvent $event, FaqEntry $faq, ActionProposal $proposal, int $latencyMs): ActionCommitResult
    {
        $idempotencyKey = 'reply:'.$event->provider_event_id;

        $existing = OutboundMessage::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($existing !== null) {
            $this->markProcessed($event);

            return new ActionCommitResult(ActionCommitResult::ALREADY_COMPLETED, 'SEND_FAQ_REPLY', (string) $existing->getKey(), null, $locked->version, 'faq_match');
        }

        $message = OutboundMessage::create([
            'business_id' => $locked->business_id,
            'conversation_id' => $locked->getKey(),
            'source_event_id' => $event->provider_event_id,
            'idempotency_key' => $idempotencyKey,
            'type' => 'faq_reply',
            'body' => $faq->approved_answer,
            'status' => 'committed',
            'faq_entry_id' => $faq->getKey(),
            'metadata' => [
                'faq_key' => $faq->faq_key,
                'faq_version' => $faq->version,
                'policy_version' => $proposal->policyVersion,
            ],
        ]);

        $locked->version = $locked->version + 1;
        $locked->save();
        SimulatedDelivery::queue($message, $locked);

        $this->recordDecision($event, 'AUTO_REPLY', $proposal->decisionReason ?? 'faq_match', $faq->faq_key, $proposal->score, $locked->version, $proposal->policyVersion, $latencyMs, $proposal->model, $proposal->provider, $proposal->decision);
        $this->markProcessed($event);

        AuditEvent::record('bot', (string) $locked->getKey(), 'action.faq_reply', null, [
            'faq_key' => $faq->faq_key,
            'outbound_message_id' => (string) $message->getKey(),
            'version' => $locked->version,
        ], ['source_event_id' => $event->provider_event_id]);

        return new ActionCommitResult(ActionCommitResult::COMMITTED, 'SEND_FAQ_REPLY', (string) $message->getKey(), null, $locked->version, 'faq_match');
    }

    private function commitHandoff(Conversation $locked, InboundEvent $event, ActionProposal $proposal, int $latencyMs): ActionCommitResult
    {
        $existing = SalesHandoff::query()->where('triggering_event_id', $event->getKey())->first();

        if ($existing !== null) {
            $this->markProcessed($event);

            return new ActionCommitResult(ActionCommitResult::ALREADY_COMPLETED, 'CREATE_HANDOFF', null, (string) $existing->getKey(), $locked->version, $proposal->reason);
        }

        $handoffReason = $proposal->reason ?? 'UNCERTAIN_INTENT';

        $messageCount = Message::query()->where('conversation_id', $locked->getKey())->count();
        $latestUserMessage = $this->latestUserMessage($locked, $event);

        $summary = $proposal->summary ?: sprintf(
            'Conversation with customer %s: %d message(s). Latest customer message: "%s".',
            $locked->customer_ref,
            $messageCount,
            mb_substr($latestUserMessage, 0, 280),
        );

        $handoff = SalesHandoff::create([
            'business_id' => $locked->business_id,
            'conversation_id' => $locked->getKey(),
            'triggering_event_id' => $event->getKey(),
            'reason' => $handoffReason,
            'summary' => $summary,
            'suggested_next_action' => $proposal->suggestedNextAction ?: (self::NEXT_ACTIONS[$handoffReason] ?? self::NEXT_ACTIONS['UNCERTAIN_INTENT']),
            'status' => 'open',
            'metadata' => ['policy_version' => $proposal->policyVersion],
        ]);

        $locked = $this->transitions->applyToLocked($locked, ConversationStatus::SalesOwned, ConversationOwner::Sales, 'bot', $handoffReason);

        $this->recordDecision($event, 'CREATE_HANDOFF', $proposal->decisionReason ?? strtolower($handoffReason), null, $proposal->score, $locked->version, $proposal->policyVersion, $latencyMs, $proposal->model, $proposal->provider, $proposal->decision);
        $this->markProcessed($event);

        AuditEvent::record('bot', (string) $locked->getKey(), 'action.handoff_created', null, [
            'handoff_id' => (string) $handoff->getKey(),
            'reason' => $handoffReason,
            'version' => $locked->version,
        ], ['source_event_id' => $event->provider_event_id]);

        return new ActionCommitResult(ActionCommitResult::COMMITTED, 'CREATE_HANDOFF', null, (string) $handoff->getKey(), $locked->version, $handoffReason);
    }

    /**
     * @return array{0: Conversation, 1: InboundEvent}
     */
    private function lockEventAndConversation(InboundEvent $event): array
    {
        /** @var InboundEvent $lockedEvent */
        $lockedEvent = InboundEvent::query()->lockForUpdate()->findOrFail($event->getKey());
        /** @var Conversation $locked */
        $locked = Conversation::query()->lockForUpdate()->findOrFail($lockedEvent->conversation_id);

        return [$locked, $lockedEvent];
    }

    private function isBotOwned(Conversation $locked): bool
    {
        return $locked->status === ConversationStatus::Open && $locked->owner === ConversationOwner::Bot;
    }

    private function ignoreSalesOwned(Conversation $locked, InboundEvent $event): ActionCommitResult
    {
        $this->recordDecision($event, 'ignored_sales_owned', null, null, 0.0, $locked->version, null, 0, null, null);
        $this->markProcessed($event);

        return new ActionCommitResult(ActionCommitResult::IGNORED_SALES_OWNED, null, null, null, $locked->version, null);
    }

    private function priorResult(Conversation $locked, InboundEvent $event): ActionCommitResult
    {
        $reply = OutboundMessage::query()->where('source_event_id', $event->provider_event_id)->first();

        if ($reply !== null) {
            return new ActionCommitResult(ActionCommitResult::ALREADY_COMPLETED, 'SEND_FAQ_REPLY', (string) $reply->getKey(), null, $locked->version, 'faq_match');
        }

        $handoff = SalesHandoff::query()->where('triggering_event_id', $event->getKey())->first();

        if ($handoff !== null) {
            return new ActionCommitResult(ActionCommitResult::ALREADY_COMPLETED, 'CREATE_HANDOFF', null, (string) $handoff->getKey(), $locked->version, $handoff->reason);
        }

        return new ActionCommitResult(ActionCommitResult::ALREADY_COMPLETED, null, null, null, $locked->version, null);
    }

    private function latestUserMessage(Conversation $locked, InboundEvent $event): string
    {
        $query = Message::query()->where('conversation_id', $locked->getKey())->where('direction', 'inbound');
        if ($event->channel === CustomerSession::CHANNEL) {
            return $query->where('source_event_id', $event->provider_event_id)->value('body') ?? '';
        }

        return $query
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->value('body') ?? '';
    }

    private function markProcessed(InboundEvent $event): void
    {
        $event->status = 'processed';
        $event->processed_at = now();
        $event->save();
    }

    private function recordDecision(InboundEvent $event, string $outcome, ?string $reason, ?string $faqKey, float $score, int $observedVersion, ?string $policyVersion, int $latencyMs, ?string $model, ?string $provider, ?array $decision = null): void
    {
        $decision = is_array($decision) ? $decision : [];
        $usage = array_filter([
            'input_tokens' => $decision['input_tokens'] ?? null,
            'output_tokens' => $decision['output_tokens'] ?? null,
            'cost' => $decision['cost'] ?? null,
        ], fn ($v) => $v !== null);

        AgentDecision::create([
            'business_id' => $event->business_id,
            'inbound_event_id' => $event->getKey(),
            'model' => $decision['returned_model'] ?? ($model ?? 'deterministic'),
            'requested_model' => $decision['requested_model'] ?? null,
            'returned_model' => $decision['returned_model'] ?? null,
            'request_id' => $decision['request_id'] ?? null,
            'provider' => $decision['provider'] ?? ($provider ?? 'none'),
            'schema_version' => $decision['schema_version'] ?? null,
            'policy_version' => $policyVersion ?? RoutingOutcome::POLICY_VERSION,
            'outcome' => $outcome,
            'reason' => $reason,
            'faq_key' => $faqKey,
            'score' => $score,
            'attempt' => 1,
            'observed_conversation_version' => $observedVersion,
            'latency_ms' => $latencyMs > 0 ? $latencyMs : ($decision['latency_ms'] ?? null),
            'answers' => $decision['answers'] ?? null,
            'usage' => $usage === [] ? null : $usage,
        ]);
    }
}
