package orchestrator

import (
	"context"
	"io"
	"log/slog"
	"testing"

	"leadflow/worker/internal/laravel"
	"leadflow/worker/internal/policy"
	"leadflow/worker/internal/telemetry"
)

func TestFakeFailureModeFailsClosedWithoutProviderCall(t *testing.T) {
	o := New(nil, telemetry.Writer(io.Discard, slog.LevelDebug), Options{
		DecisionProvider: "fake_failure",
	})

	outcome, meta := o.decide(context.Background(), &laravel.Context{}, "Are you open on Saturdays?", nil, 1)

	if outcome.Outcome != policy.OutcomeSalesHandoff {
		t.Fatalf("expected handoff, got %s", outcome.Outcome)
	}
	if outcome.Reason != "ai_provider_failure" {
		t.Fatalf("expected ai_provider_failure, got %s", outcome.Reason)
	}
	if meta == nil {
		t.Fatal("expected decision metadata")
	}
	if meta.Answers["decision_failure_kind"] != "fake_provider_failure" {
		t.Fatalf("expected deterministic failure marker, got %#v", meta.Answers)
	}
}
