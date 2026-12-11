// Package orchestrator runs the per-event workflow: fetch context, decide
// (deterministic baseline for now), propose, commit, and surface the outcome.
// It never writes business state directly — Laravel commits or rejects.
package orchestrator

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"strings"

	"leadflow/worker/internal/consumer"
	"leadflow/worker/internal/laravel"
	"leadflow/worker/internal/policy"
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

type Orchestrator struct {
	client *laravel.Client
	log    Logger
}

func New(client *laravel.Client, log Logger) *Orchestrator {
	return &Orchestrator{client: client, log: log}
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

	outcome := policy.Route(latest, faqs)

	version := ctxReq.Conversation.Version
	proposal := laravel.ActionProposal{
		SourceEventID:               eventID,
		ExpectedConversationVersion: &version,
		PolicyVersion:               outcome.PolicyVersion,
		Model:                       "deterministic",
		Provider:                    "none",
		Score:                       outcome.Score,
	}

	if outcome.Outcome == policy.OutcomeAutoReply {
		proposal.Action = laravel.ActionSendFAQReply
		proposal.FAQKey = outcome.FAQKey
		proposal.Reason = outcome.Reason
	} else {
		proposal.Action = laravel.ActionCreateHandoff
		proposal.Reason = handoffReason(outcome.Reason)
		proposal.Summary = deterministicSummary(ctxReq.History)
		proposal.SuggestedNextAction = suggestedNextAction(proposal.Reason)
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

func deterministicSummary(history []laravel.HistoryEntry) string {
	inbound := 0
	latest := ""
	for _, h := range history {
		if h.Direction == "inbound" {
			inbound++
			latest = h.Body
		}
	}
	latest = truncate(latest, 280)
	return fmt.Sprintf("Customer sent %d message(s). Latest: %q.", inbound, latest)
}

func truncate(s string, max int) string {
	rs := []rune(strings.TrimSpace(s))
	if len(rs) <= max {
		return string(rs)
	}
	return string(rs[:max-1]) + "…"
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
	case "uncertain_intent":
		return "UNCERTAIN_INTENT"
	default:
		return "UNCERTAIN_INTENT"
	}
}

func suggestedNextAction(reason string) string {
	switch reason {
	case "BOOKING_REQUEST":
		return "Sales to confirm available slots."
	case "CUSTOM_QUOTE":
		return "Sales to prepare a custom quote."
	case "HUMAN_REQUEST":
		return "Sales to contact the customer directly."
	case "COMPLAINT":
		return "Sales to review the complaint and respond."
	case "UNSUPPORTED_QUESTION":
		return "Sales to answer the unsupported question."
	default:
		return "Sales to review and respond to the customer."
	}
}
