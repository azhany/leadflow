// Package orchestrator runs the per-event workflow: fetch context, decide
// (System One model when configured, deterministic baseline otherwise),
// propose, commit, and surface the outcome. It never writes business state
// directly — Laravel commits or rejects.
package orchestrator

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"

	"leadflow/worker/internal/consumer"
	"leadflow/worker/internal/laravel"
	"leadflow/worker/internal/policy"
	"leadflow/worker/internal/providers/chat"
	"leadflow/worker/internal/providers/decisions"
	"leadflow/worker/internal/summary"
)

const schemaInbound = "lead-inbound/v1"

type envelope struct {
	SchemaVersion string `json:"schema_version"`
	EventID       string `json:"event_id"`
	TraceID       string `json:"trace_id"`
	Data          struct {
		EventID         string `json:"event_id"`
		ProviderEventID string `json:"provider_event_id"`
		ConversationID  string `json:"conversation_id"`
		BusinessID      string `json:"business_id"`
		Channel         string `json:"channel"`
		TraceID         string `json:"trace_id"`
		ReceivedAt      string `json:"received_at"`
	} `json:"data"`
}

type Logger interface {
	Info(msg string, kv ...any)
	Warn(msg string, kv ...any)
	Error(msg string, kv ...any)
}

// Options carries the provider wiring. Any provider may be nil; the
// orchestrator falls back to deterministic behavior accordingly.
type Options struct {
	DecisionProvider string
	Decisions        *decisions.Client
	Chat             *chat.Client
	Thresholds       policy.ModelThresholds
}

type Orchestrator struct {
	client     *laravel.Client
	log        Logger
	chat       *chat.Client
	decisions  *decisions.Client
	thresholds policy.ModelThresholds
	provider   string
}

// New wires the orchestrator from explicit options.
func New(client *laravel.Client, log Logger, opts Options) *Orchestrator {
	if opts.Thresholds.IntentConfidence == 0 && opts.Thresholds.RequiresHuman == 0 {
		opts.Thresholds = policy.DefaultThresholds
	}
	return &Orchestrator{
		client:     client,
		log:        log,
		chat:       opts.Chat,
		decisions:  opts.Decisions,
		thresholds: opts.Thresholds,
		provider:   opts.DecisionProvider,
	}
}

// Handle implements consumer.MessageHandler.
func (o *Orchestrator) Handle(ctx context.Context, d consumer.Delivery) error {
	env, err := parseEnvelope(d.Body)
	if err != nil {
		return consumer.PermanentError{Reason: "invalid_envelope: " + err.Error()}
	}

	eventID := env.Data.ProviderEventID
	if eventID == "" {
		eventID = env.Data.EventID
	}

	ctxReq, err := o.client.GetContext(ctx, eventID)
	if err != nil {
		var apiErr *laravel.APIError
		if errors.As(err, &apiErr) && apiErr.Status >= 400 && apiErr.Status < 500 {
			return consumer.PermanentError{Reason: fmt.Sprintf("context_fetch_4xx: %d", apiErr.Status)}
		}
		return consumer.RetryableError{Reason: "context_fetch: " + err.Error()}
	}

	conversationID := ctxReq.Conversation.ID
	log := func(msg string, kv ...any) {
		base := []any{"trace_id", env.TraceID, "event_id", eventID, "conversation_id", conversationID, "attempts", d.Attempts}
		o.log.Info(msg, append(base, kv...)...)
	}

	latest := latestInboundBody(ctxReq.History)
	if latest == "" {
		log("no inbound messages in context; recording ignored")
		return o.commitIgnored(ctx, conversationID, eventID, ctxReq)
	}

	// Not bot-owned: record the ignore through the authoritative endpoint and ack.
	if ctxReq.Conversation.Status != "OPEN" || ctxReq.Conversation.Owner != "BOT" {
		log("conversation not bot-owned; recording ignored", "status", ctxReq.Conversation.Status, "owner", ctxReq.Conversation.Owner)
		return o.commitIgnored(ctx, conversationID, eventID, ctxReq)
	}

	candidates, err := o.client.SearchFAQ(ctx, eventID, latest)
	if err != nil {
		var apiErr *laravel.APIError
		if errors.As(err, &apiErr) && apiErr.Status >= 400 && apiErr.Status < 500 {
			return consumer.PermanentError{Reason: fmt.Sprintf("faq_search_4xx: %d", apiErr.Status)}
		}
		return consumer.RetryableError{Reason: "faq_search: " + err.Error()}
	}

	faqs := make([]policy.FAQCandidate, 0, len(candidates.Candidates))
	for _, c := range candidates.Candidates {
		faqs = append(faqs, policy.FAQCandidate{
			FAQKey:         c.FAQKey,
			Language:       c.Language,
			Question:       c.Question,
			ApprovedAnswer: c.ApprovedAnswer,
		})
	}

	outcome, decisionMeta := o.decide(ctx, ctxReq, latest, faqs, d.Attempts)

	version := ctxReq.Conversation.Version
	proposal := laravel.ActionProposal{
		SourceEventID:               eventID,
		ExpectedConversationVersion: &version,
		PolicyVersion:               outcome.PolicyVersion,
		Model:                       decisionMeta.RequestedModel,
		Provider:                    decisionMeta.Provider,
		Score:                       outcome.Score,
		Decision:                    decisionMeta,
	}

	if outcome.Outcome == policy.OutcomeAutoReply {
		proposal.Action = laravel.ActionSendFAQReply
		proposal.FAQKey = outcome.FAQKey
		proposal.Reason = outcome.Reason
	} else {
		reason := handoffReason(outcome.Reason)
		history := make([]summary.Message, 0, len(ctxReq.History))
		for _, h := range ctxReq.History {
			history = append(history, summary.Message{Direction: h.Direction, Body: h.Body})
		}
		var provider summary.Provider
		if o.chat != nil {
			provider = chatSummaryAdapter{c: o.chat}
		}
		summaryText, nextAction, summaryMeta := summary.Generate(ctx, provider, outcome.Reason, history)
		proposal.Action = laravel.ActionCreateHandoff
		proposal.Reason = reason
		proposal.Summary = summaryText
		proposal.SuggestedNextAction = nextAction
		if proposal.Decision != nil {
			if proposal.Decision.Answers == nil {
				proposal.Decision.Answers = map[string]any{}
			}
			for k, v := range summaryMeta {
				proposal.Decision.Answers[k] = v
			}
		}
		delete(summaryMeta, "summary_reject_reason")
		log("handoff summary generated", "source", summaryMeta["summary_source"])
	}

	res, err := o.client.CommitAction(ctx, conversationID, proposal)
	if err != nil {
		var apiErr *laravel.APIError
		if errors.As(err, &apiErr) && apiErr.Status >= 400 && apiErr.Status < 500 && apiErr.Status != 409 {
			return consumer.PermanentError{Reason: fmt.Sprintf("action_commit_4xx: %d", apiErr.Status)}
		}
		return consumer.RetryableError{Reason: "action_commit: " + err.Error()}
	}

	switch res.Result {
	case "committed", "already_completed", "ignored_sales_owned":
		log("action committed", "result", res.Result, "action", res.Action)
		return nil
	case "stale_version":
		// Stale work must not be retried; the authoritative owner moved on.
		log("stale version rejected by control plane; acking without effect", "result", res.Result)
		return nil
	default:
		return consumer.RetryableError{Reason: "action_commit_unexpected_result: " + res.Result}
	}
}

// decide selects the routing decision and the decision metadata to persist.
// The model path fails closed to a sales handoff on any provider problem; the
// deterministic baseline never calls a model.
func (o *Orchestrator) decide(ctx context.Context, ctxReq *laravel.Context, latest string, faqs []policy.FAQCandidate, _ int) (policy.Outcome, *laravel.DecisionMeta) {
	deterministicMeta := func(version string) *laravel.DecisionMeta {
		return &laravel.DecisionMeta{
			RequestedModel: "deterministic",
			ReturnedModel:  "deterministic",
			Provider:       "none",
			SchemaVersion:  version,
		}
	}

	if o.provider != "openrouter" || o.decisions == nil {
		outcome := policy.Route(latest, faqs)
		return outcome, deterministicMeta(outcome.PolicyVersion)
	}

	history := make([]string, 0, len(ctxReq.History))
	for _, h := range ctxReq.History {
		history = append(history, h.Direction+": "+h.Body)
	}
	state := policy.DecisionRequestState(latest, history, ctxReq.Conversation.Status, ctxReq.Conversation.Owner)

	d, err := o.decisions.Decide(ctx, state)
	if err != nil {
		kind := decisions.FailureKind(err)
		if kind == "unauthorized" || kind == "circuit_open" {
			o.log.Error("decision provider unavailable; configuration or provider alert", "kind", kind, "error", err)
		} else {
			o.log.Warn("decision provider failed; failing closed to handoff", "kind", kind, "error", err)
		}
		meta := deterministicMeta(policy.ModelPolicyVersion)
		meta.RequestedModel = o.decisions.Model()
		meta.Answers = map[string]any{"decision_failure_kind": kind}
		return policy.Outcome{Outcome: policy.OutcomeSalesHandoff, Reason: "ai_provider_failure", PolicyVersion: policy.ModelPolicyVersion}, meta
	}

	outcome := policy.DecideWithModel(latest, faqs, d, o.thresholds)
	answers := map[string]any{}
	for name, p := range d.IntentProbabilities {
		answers["intent_prob_"+name] = p
	}
	answers["intent"] = d.Intent
	answers["requires_human"] = d.RequiresHuman
	if d.Urgency != 0 {
		answers["urgency"] = d.Urgency
	}
	return outcome, &laravel.DecisionMeta{
		RequestedModel: d.RequestedModel,
		ReturnedModel:  d.ReturnedModel,
		Provider:       d.Provider,
		RequestID:      d.RequestID,
		SchemaVersion:  d.SchemaVersion,
		LatencyMs:      d.Latency.Milliseconds(),
		InputTokens:    d.Usage.InputTokens,
		OutputTokens:   d.Usage.OutputTokens,
		Cost:           d.Usage.Cost,
		Answers:        answers,
	}
}

func (o *Orchestrator) commitIgnored(ctx context.Context, conversationID, eventID string, ctxReq *laravel.Context) error {
	version := ctxReq.Conversation.Version
	proposal := laravel.ActionProposal{
		SourceEventID:               eventID,
		ExpectedConversationVersion: &version,
		Action:                      laravel.ActionRecordIgnored,
		PolicyVersion:               policy.PolicyVersion,
		Model:                       "deterministic",
		Provider:                    "none",
	}
	res, err := o.client.CommitAction(ctx, conversationID, proposal)
	if err != nil {
		var apiErr *laravel.APIError
		if errors.As(err, &apiErr) && apiErr.Status >= 400 && apiErr.Status < 500 && apiErr.Status != 409 {
			return consumer.PermanentError{Reason: fmt.Sprintf("record_ignored_4xx: %d", apiErr.Status)}
		}
		return consumer.RetryableError{Reason: "record_ignored: " + err.Error()}
	}
	o.log.Info("ignored outcome committed", "event_id", eventID, "result", res.Result)
	return nil
}

// chatSummaryAdapter adapts the OpenRouter chat client to the summary
// Provider interface.
type chatSummaryAdapter struct{ c *chat.Client }

func (a chatSummaryAdapter) Complete(ctx context.Context, prompt string, maxTokens int) (summary.SummaryResult, error) {
	res, err := a.c.Complete(ctx, prompt, maxTokens)
	if err != nil {
		return summary.SummaryResult{}, err
	}
	return summary.SummaryResult{
		Summary:             res.Summary,
		SuggestedNextAction: res.SuggestedNextAction,
		PromptVersion:       res.PromptVersion,
		RequestedModel:      res.RequestedModel,
		ReturnedModel:       res.ReturnedModel,
		Provider:            res.Provider,
		LatencyMs:           res.Latency.Milliseconds(),
		InputTokens:         res.InputTokens,
		OutputTokens:        res.OutputTokens,
		Cost:                res.Cost,
	}, nil
}

func parseEnvelope(body []byte) (*envelope, error) {
	var env envelope
	if err := json.Unmarshal(body, &env); err != nil {
		return nil, err
	}
	if env.SchemaVersion != schemaInbound {
		return nil, fmt.Errorf("unsupported schema_version %q", env.SchemaVersion)
	}
	if env.Data.ProviderEventID == "" && env.Data.EventID == "" {
		return nil, fmt.Errorf("missing event reference")
	}
	return &env, nil
}

func latestInboundBody(history []laravel.HistoryEntry) string {
	for i := len(history) - 1; i >= 0; i-- {
		if history[i].Direction == "inbound" {
			return history[i].Body
		}
	}
	return ""
}

func handoffReason(reason string) string {
	switch reason {
	case "booking_request":
		return "BOOKING_REQUEST"
	case "custom_quote":
		return "CUSTOM_QUOTE"
	case "human_request":
		return "HUMAN_REQUEST"
	case "complaint":
		return "COMPLAINT"
	case "unsupported_question":
		return "UNSUPPORTED_QUESTION"
	case "ai_provider_failure":
		return "AI_PROVIDER_FAILURE"
	default:
		return "UNCERTAIN_INTENT"
	}
}
