package telemetry

import (
	"bytes"
	"context"
	"log/slog"
	"strings"
	"testing"
)

func TestLoggerRedactsSecretsAndPII(t *testing.T) {
	var buf bytes.Buffer
	log := Writer(&buf, slog.LevelInfo)

	log.Info("provider call",
		"authorization", "Bearer top-secret-token",
		"customer_ref", "+60-12-3456789",
		"body", "customer message",
		"event_id", "evt-1",
	)

	out := buf.String()
	if strings.Contains(out, "top-secret-token") || strings.Contains(out, "+60-12-3456789") || strings.Contains(out, "customer message") {
		t.Fatalf("log leaked sensitive fields: %s", out)
	}
	if !strings.Contains(out, "evt-1") {
		t.Fatalf("log should retain opaque correlation ID: %s", out)
	}
	if !strings.Contains(out, "[redacted]") {
		t.Fatalf("expected redaction marker: %s", out)
	}
}

func TestTraceContextCarriesIDAndW3CTraceparent(t *testing.T) {
	ctx := WithTraceID(context.Background(), "trace-test-0001")
	if got := TraceID(ctx); got != "trace-test-0001" {
		t.Fatalf("unexpected trace id %q", got)
	}

	tp := Traceparent("trace-test-0001")
	if len(strings.Split(tp, "-")) != 4 {
		t.Fatalf("invalid traceparent %q", tp)
	}
	if got := TraceIDFromHeader(tp, ""); len(got) != 32 {
		t.Fatalf("expected 32-char trace id from traceparent, got %q", got)
	}

	direct := NewTraceID()
	if got := TraceIDFromHeader("", direct); got != direct {
		t.Fatalf("direct trace id not preserved")
	}
}
