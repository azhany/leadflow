package telemetry

import (
	"context"
	"crypto/rand"
	"crypto/sha1"
	"encoding/hex"
	"regexp"
	"strings"
)

type traceContextKey struct{}

var traceparentPattern = regexp.MustCompile(`^[0-9a-f]{2}-([0-9a-f]{32})-[0-9a-f]{16}-[0-9a-f]{2}$`)

// WithTraceID attaches the correlation trace ID to the context. Downstream
// HTTP clients read it and propagate it to Laravel internal endpoints.
func WithTraceID(ctx context.Context, traceID string) context.Context {
	if traceID == "" {
		return ctx
	}
	return context.WithValue(ctx, traceContextKey{}, traceID)
}

// TraceID returns the context trace ID, or "" when absent.
func TraceID(ctx context.Context) string {
	if ctx == nil {
		return ""
	}
	v, _ := ctx.Value(traceContextKey{}).(string)
	return v
}

// NewTraceID returns a 128-bit hexadecimal trace ID.
func NewTraceID() string {
	b := make([]byte, 16)
	if _, err := rand.Read(b); err != nil {
		return "00000000000000000000000000000000"
	}
	return hex.EncodeToString(b)
}

// Traceparent renders a W3C traceparent header for a trace ID.
func Traceparent(traceID string) string {
	id := strings.ToLower(traceID)
	if !regexp.MustCompile(`^[0-9a-f]{32}$`).MatchString(id) {
		sum := sha1.Sum([]byte(traceID))
		id = hex.EncodeToString(sum[:])[:32]
	}
	span := make([]byte, 8)
	if _, err := rand.Read(span); err != nil {
		span = make([]byte, 8)
	}
	return "00-" + id + "-" + hex.EncodeToString(span) + "-01"
}

// TraceIDFromHeader extracts a trace ID from traceparent or a direct header.
func TraceIDFromHeader(traceparent, direct string) string {
	if m := traceparentPattern.FindStringSubmatch(strings.ToLower(traceparent)); len(m) == 2 {
		return m[1]
	}
	if direct != "" {
		return direct
	}
	return ""
}
