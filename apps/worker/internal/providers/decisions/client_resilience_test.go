package decisions

import (
	"context"
	"errors"
	"fmt"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync/atomic"
	"testing"
	"time"
)

func okDecisionBody() string {
	return `{
		"id": "gen-dec-x", "model": "typesafe/jev-1.14", "provider": "Typesafe",
		"answers": {
			"intent": {"type": "choice", "choice": "FAQ_QUERY", "probabilities": {"FAQ_QUERY": 0.9, "OTHER": 0.1}, "confidence": 0.9},
			"requires_human": {"type": "noul", "noul": 0.1, "confidence": 0.1}
		},
		"usage": {"input_tokens": 100, "output_tokens": 20, "cost": 0.00001}
	}`
}

func TestRetryOn429ThenSuccess(t *testing.T) {
	var calls int32
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if atomic.AddInt32(&calls, 1) < 3 {
			http.Error(w, "slow down", http.StatusTooManyRequests)
			return
		}
		w.Header().Set("Content-Type", "application/json")
		fmt.Fprint(w, okDecisionBody())
	}))
	defer srv.Close()

	c := NewClientWithOptions(srv.URL, "key", "typesafe/jev-1.14", 5*time.Second, Options{MaxRetries: 2})
	if _, err := c.Decide(context.Background(), "state"); err != nil {
		t.Fatalf("expected success after retries, got %v", err)
	}
	if got := atomic.LoadInt32(&calls); got != 3 {
		t.Fatalf("expected 3 calls, got %d", got)
	}
}

func Test401NeverRetried(t *testing.T) {
	var calls int32
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		atomic.AddInt32(&calls, 1)
		http.Error(w, "unauthorized", http.StatusUnauthorized)
	}))
	defer srv.Close()

	c := NewClientWithOptions(srv.URL, "key", "typesafe/jev-1.14", 5*time.Second, Options{MaxRetries: 2})
	_, err := c.Decide(context.Background(), "state")
	if FailureKind(err) != "unauthorized" {
		t.Fatalf("expected unauthorized, got %v", err)
	}
	if got := atomic.LoadInt32(&calls); got != 1 {
		t.Fatalf("401 was retried: %d calls", got)
	}
}

func TestRetriesExhaustedOn5xx(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		http.Error(w, "boom", http.StatusInternalServerError)
	}))
	defer srv.Close()

	c := NewClientWithOptions(srv.URL, "key", "typesafe/jev-1.14", 5*time.Second, Options{MaxRetries: 1})
	_, err := c.Decide(context.Background(), "state")
	if FailureKind(err) != "provider_error" {
		t.Fatalf("expected provider_error after exhaustion, got %v", err)
	}
}

func TestBreakerOpensAndBlocks(t *testing.T) {
	var calls int32
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		atomic.AddInt32(&calls, 1)
		http.Error(w, "boom", http.StatusInternalServerError)
	}))
	defer srv.Close()

	c := NewClientWithOptions(srv.URL, "key", "typesafe/jev-1.14", 5*time.Second, Options{MaxRetries: 0, BreakerThreshold: 2, BreakerCooldown: time.Minute})
	for i := 0; i < 2; i++ {
		_, _ = c.Decide(context.Background(), "state")
	}
	callsBefore := atomic.LoadInt32(&calls)
	_, err := c.Decide(context.Background(), "state")
	if FailureKind(err) != "circuit_open" {
		t.Fatalf("expected circuit_open, got %v", err)
	}
	if atomic.LoadInt32(&calls) != callsBefore {
		t.Fatal("breaker open but provider was still called")
	}
}

func TestBreakerClosesAfterCooldown(t *testing.T) {
	var mode int32 = 0 // 0 = failing, 1 = healthy
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if atomic.LoadInt32(&mode) == 0 {
			http.Error(w, "boom", http.StatusInternalServerError)
			return
		}
		w.Header().Set("Content-Type", "application/json")
		fmt.Fprint(w, okDecisionBody())
	}))
	defer srv.Close()

	c := NewClientWithOptions(srv.URL, "key", "typesafe/jev-1.14", 5*time.Second, Options{MaxRetries: 0, BreakerThreshold: 1, BreakerCooldown: 30 * time.Millisecond})
	_, _ = c.Decide(context.Background(), "state")
	if _, err := c.Decide(context.Background(), "state"); FailureKind(err) != "circuit_open" {
		t.Fatalf("expected circuit_open, got %v", err)
	}
	time.Sleep(50 * time.Millisecond)
	atomic.StoreInt32(&mode, 1)
	if _, err := c.Decide(context.Background(), "state"); err != nil {
		t.Fatalf("breaker did not recover after cooldown: %v", err)
	}
}

// Refusal is never retried and never becomes an answer.
func TestRefusalNotRetried(t *testing.T) {
	var calls int32
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		atomic.AddInt32(&calls, 1)
		w.Header().Set("Content-Type", "application/json")
		fmt.Fprint(w, `{"id":"x","model":"m","answers":{"intent":{"type":"refusal"},"requires_human":{"type":"noul","noul":0.5}},"usage":{}}`)
	}))
	defer srv.Close()

	c := NewClientWithOptions(srv.URL, "key", "typesafe/jev-1.14", 5*time.Second, Options{MaxRetries: 2})
	_, err := c.Decide(context.Background(), "state")
	if FailureKind(err) != "refusal" {
		t.Fatalf("expected refusal, got %v", err)
	}
	if got := atomic.LoadInt32(&calls); got != 1 {
		t.Fatalf("refusal was retried: %d calls", got)
	}
}

func TestRetryableClassification(t *testing.T) {
	for kind, retryable := range map[string]bool{
		"rate_limited": true, "provider_error": true, "timeout": true, "transport": true,
		"unauthorized": false, "malformed": false, "refusal": false, "unknown_intent": false, "circuit_open": false,
	} {
		err := &Failure{Kind: kind}
		if Retryable(err) != retryable {
			t.Errorf("Retryable(%q) = %v, want %v", kind, Retryable(err), retryable)
		}
	}
	if !strings.Contains(ErrCircuitOpen.Error(), "circuit_open") {
		t.Errorf("unexpected circuit open error string: %s", ErrCircuitOpen.Error())
	}
	_ = errors.New
}
