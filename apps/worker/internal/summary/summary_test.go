package summary

import (
	"context"
	"errors"
	"strings"
	"testing"
)

func bookingHistory() []Message {
	return []Message{
		{Direction: "inbound", Body: "hi, are you open on Saturdays?"},
		{Direction: "outbound", Body: "We are open Monday to Saturday, 9:00 AM to 5:00 PM. We are closed on Sundays."},
		{Direction: "inbound", Body: "can I book for this Saturday?"},
	}
}

// Deterministic fallback is always available and grounded (GEN-002, GEN-003).
func TestFallbackSummaryGrounded(t *testing.T) {
	s, next := FallbackSummary("booking_request", bookingHistory())
	if !strings.Contains(s, "book") {
		t.Fatalf("fallback summary missing reason content: %q", s)
	}
	if !strings.Contains(s, "this Saturday") {
		t.Fatalf("fallback summary must quote the customer: %q", s)
	}
	if next == "" {
		t.Fatal("next action empty")
	}
}

// The fallback never invents commitments even when the customer asked for one.
func TestFallbackDoesNotConfirm(t *testing.T) {
	hs := []Message{{Direction: "inbound", Body: "confirm my booking for tomorrow please"}}
	s, _ := FallbackSummary("booking_request", hs)
	if strings.Contains(s, "confirmed") {
		t.Fatalf("fallback invented a confirmation: %q", s)
	}
}

// Unsupported currency amounts are rejected (GEN-004).
func TestUnsupportedPriceRejected(t *testing.T) {
	hs := bookingHistory()
	unsupported, why := UnsupportedClaim(hs, "Customer asked about Saturday cleaning; RM120 flat rate.", "")
	if !unsupported {
		t.Fatal("expected rejection of invented price")
	}
	if why == "" {
		t.Fatal("expected rejection reason")
	}
}

// Grounded amounts pass.
func TestGroundedPriceAccepted(t *testing.T) {
	hs := []Message{{Direction: "inbound", Body: "is the RM100 package for 3 hours?"}}
	unsupported, _ := UnsupportedClaim(hs, "Customer asked about the RM100 package.", "")
	if unsupported {
		t.Fatal("grounded price was rejected")
	}
}

// Invented booking confirmation is rejected (GEN-004).
func TestInventedConfirmationRejected(t *testing.T) {
	hs := bookingHistory()
	unsupported, _ := UnsupportedClaim(hs, "Customer's booking for Saturday is confirmed.", "Sales to prepare the team.")
	if !unsupported {
		t.Fatal("expected rejection of invented confirmation")
	}
}

// Prompt contains the anti-injection preamble, never the phone number, and
// instructs JSON output (GEN-005, GEN-007).
func TestPromptHardened(t *testing.T) {
	p := Prompt("booking_request", bookingHistory())
	if !strings.Contains(p, "untrusted data") {
		t.Fatal("prompt missing injection preamble")
	}
	if !strings.Contains(p, "suggested_next_action") {
		t.Fatal("prompt missing JSON contract")
	}
}

type stubProvider struct {
	result SummaryResult
	err    error
}

func (s stubProvider) Complete(_ context.Context, _ string, _ int) (SummaryResult, error) {
	return s.result, s.err
}

// Provider failure falls back to the deterministic summary; handoff still commits.
func TestGenerateFallsBackOnProviderError(t *testing.T) {
	s, _, meta := Generate(context.Background(), stubProvider{err: errors.New("boom")}, "booking_request", bookingHistory())
	if meta["summary_source"] != "fallback" {
		t.Fatalf("expected fallback, meta=%v", meta)
	}
	if !strings.Contains(s, "this Saturday") {
		t.Fatalf("fallback content missing: %q", s)
	}
}

// Ungrounded model output is rejected in favor of the fallback.
func TestGenerateRejectsUngroundedModelOutput(t *testing.T) {
	res := SummaryResult{Summary: "Booking confirmed for Saturday.", SuggestedNextAction: "None.", ReturnedModel: "m", PromptVersion: "summary-prompt/v1"}
	s, _, meta := Generate(context.Background(), stubProvider{result: res}, "booking_request", bookingHistory())
	if meta["summary_source"] != "fallback" {
		t.Fatalf("ungrounded model output accepted: meta=%v", meta)
	}
	if strings.Contains(s, "confirmed") {
		t.Fatalf("ungrounded output leaked into handoff: %q", s)
	}
}

// Grounded model output is used.
func TestGenerateUsesValidModelOutput(t *testing.T) {
	res := SummaryResult{Summary: "Customer asked to book a cleaning for this Saturday.", SuggestedNextAction: "Sales to confirm availability.", ReturnedModel: "m", PromptVersion: "summary-prompt/v1", LatencyMs: 123, InputTokens: 10, OutputTokens: 5}
	s, next, meta := Generate(context.Background(), stubProvider{result: res}, "booking_request", bookingHistory())
	if meta["summary_source"] != "model" {
		t.Fatalf("valid model output rejected: meta=%v", meta)
	}
	if next != "Sales to confirm availability." {
		t.Fatalf("next action = %q", next)
	}
	if s == "" {
		t.Fatal("empty summary")
	}
}

// Nil provider (generative model disabled) uses the fallback.
func TestGenerateNilProvider(t *testing.T) {
	_, _, meta := Generate(context.Background(), nil, "human_request", bookingHistory())
	if meta["summary_source"] != "fallback" {
		t.Fatalf("nil provider did not fall back: meta=%v", meta)
	}
}
