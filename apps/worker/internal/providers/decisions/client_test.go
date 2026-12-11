package decisions

import (
	"context"
	"errors"
	"fmt"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"
)

const validJevResponse = `{
  "id": "gen-dec-test-001",
  "model": "typesafe/jev-1.14-20261014",
  "provider": "TypeSafe",
  "answers": {
    "intent": {"type": "choice", "choice": "BOOKING_REQUEST", "probabilities": {"FAQ_QUERY": 0.03, "BOOKING_REQUEST": 0.93, "CUSTOM_QUOTE": 0.02, "HUMAN_REQUEST": 0.01, "COMPLAINT": 0.005, "OTHER": 0.005}, "confidence": 0.93},
    "requires_human": {"type": "noul", "noul": 0.95, "confidence": 0.95},
    "urgency": {"type": "score", "score": 1.1, "probabilities": {"0": 0.2, "1": 0.6, "2": 0.2}, "confidence": 0.6}
  },
  "usage": {"input_tokens": 182, "output_tokens": 0, "cost": 0.0000076}
}`

const validClefResponse = `{
  "id": "gen-dec-test-002",
  "model": "cloudflare/clef-flash",
  "provider": "Cloudflare",
  "answers": {
    "intent": {"type": "choice", "choice": "BOOKING_REQUEST", "probabilities": {"FAQ_QUERY": 0.04, "BOOKING_REQUEST": 0.91, "CUSTOM_QUOTE": 0.02, "HUMAN_REQUEST": 0.01, "COMPLAINT": 0.01, "OTHER": 0.01}, "confidence": 0.91},
    "requires_human": {"type": "noul", "noul": 0.88, "confidence": 0.88},
    "urgency": {"type": "score", "score": 1.0, "probabilities": {"0": 0.25, "1": 0.55, "2": 0.2}, "confidence": 0.55}
  },
  "usage": {"input_tokens": 150, "output_tokens": 0, "cost": 0.000005}
}`

func serverReturning(t *testing.T, status int, body string) *httptest.Server {
	t.Helper()
	return httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Header.Get("Authorization") == "" {
			t.Error("missing Authorization header")
		}
		if r.Header.Get("Content-Type") != "application/json" {
			t.Error("missing Content-Type application/json")
		}
		w.WriteHeader(status)
		fmt.Fprint(w, body)
	}))
}

func decide(t *testing.T, status int, body string, allowed ...string) (*Decision, error) {
	t.Helper()
	srv := serverReturning(t, status, body)
	defer srv.Close()
	client := NewClient(srv.URL, "test-key", "typesafe/jev-1.14", 2*time.Second, allowed...)
	return client.Decide(context.Background(), "Customer: can you book me for this Saturday?")
}

func TestValidJevResponseParses(t *testing.T) {
	d, err := decide(t, http.StatusOK, validJevResponse)
	if err != nil {
		t.Fatalf("decide: %v", err)
	}
	if d.Intent != "BOOKING_REQUEST" {
		t.Fatalf("intent: %s", d.Intent)
	}
	if d.RequiresHuman < 0.9 {
		t.Fatalf("requires_human: %v", d.RequiresHuman)
	}
	if d.ReturnedModel != "typesafe/jev-1.14-20261014" {
		t.Fatalf("returned model: %s", d.ReturnedModel)
	}
	if d.RequestedModel != "typesafe/jev-1.14" || d.Provider != "TypeSafe" || d.RequestID == "" {
		t.Fatalf("metadata not recorded: %+v", d)
	}
	if d.Usage.InputTokens != 182 || d.Usage.Cost == 0 {
		t.Fatalf("usage not recorded: %+v", d.Usage)
	}
	if d.SchemaVersion != SchemaVersion {
		t.Fatalf("schema version: %s", d.SchemaVersion)
	}
}

func TestJevClefFlashParity(t *testing.T) {
	for name, fixture := range map[string]string{"jev": validJevResponse, "clef-flash": validClefResponse} {
		t.Run(name, func(t *testing.T) {
			d, err := decide(t, http.StatusOK, fixture)
			if err != nil {
				t.Fatalf("decide: %v", err)
			}
			if d.Intent != "BOOKING_REQUEST" {
				t.Fatalf("intent parity broken: %s", d.Intent)
			}
		})
	}
}

func TestUnknownIntentRejected(t *testing.T) {
	body := strings.Replace(validJevResponse, `"choice": "BOOKING_REQUEST"`, `"choice": "SOMETHING_ELSE"`, 1)

	// probabilities must still sum ~1 for this to reach the taxonomy check
	_, err := decide(t, http.StatusOK, body)
	if FailureKind(err) != "unknown_intent" {
		t.Fatalf("expected unknown_intent, got %v", err)
	}
}

func TestMissingQuestionRejected(t *testing.T) {
	body := `{"id":"x","model":"typesafe/jev-1.14-20261014","provider":"TypeSafe","answers":{"intent":{"type":"choice","choice":"FAQ_QUERY","probabilities":{"FAQ_QUERY":1.0},"confidence":1.0}},"usage":{"input_tokens":10,"output_tokens":0,"cost":0}}`
	_, err := decide(t, http.StatusOK, body)
	if FailureKind(err) != "refusal" {
		t.Fatalf("expected refusal (missing answer), got %v", err)
	}
}

func TestExplicitRefusalRejected(t *testing.T) {
	body := strings.Replace(validJevResponse, `{"type": "noul", "noul": 0.95, "confidence": 0.95}`, `{"type": "refusal"}`, 1)
	_, err := decide(t, http.StatusOK, body)
	if FailureKind(err) != "refusal" {
		t.Fatalf("expected refusal, got %v", err)
	}
}

func TestMalformedProbabilitiesRejected(t *testing.T) {
	body := strings.Replace(validJevResponse, `"FAQ_QUERY": 0.03`, `"FAQ_QUERY": 3.0`, 1)
	_, err := decide(t, http.StatusOK, body)
	if FailureKind(err) != "malformed" {
		t.Fatalf("expected malformed, got %v", err)
	}
}

func TestProbabilitiesNotSummingToOneRejected(t *testing.T) {
	body := strings.Replace(validJevResponse, `"FAQ_QUERY": 0.03`, `"FAQ_QUERY": 0.30`, 1)
	_, err := decide(t, http.StatusOK, body)
	if FailureKind(err) != "malformed" {
		t.Fatalf("expected malformed, got %v", err)
	}
}

func TestNoulOutOfRangeRejected(t *testing.T) {
	body := strings.Replace(validJevResponse, `"noul": 0.95`, `"noul": 1.7`, 1)
	_, err := decide(t, http.StatusOK, body)
	if FailureKind(err) != "malformed" {
		t.Fatalf("expected malformed, got %v", err)
	}
}

func TestTimeoutClassified(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		time.Sleep(300 * time.Millisecond)
		fmt.Fprint(w, validJevResponse)
	}))
	defer srv.Close()

	client := NewClient(srv.URL, "test-key", "typesafe/jev-1.14", 50*time.Millisecond)
	_, err := client.Decide(context.Background(), "test")
	if FailureKind(err) != "timeout" && FailureKind(err) != "transport" {
		t.Fatalf("expected timeout/transport, got %v", err)
	}
	if !Retryable(err) {
		t.Fatalf("timeout must be retryable")
	}
}

func TestRateLimitIsRetryable(t *testing.T) {
	_, err := decide(t, http.StatusTooManyRequests, `{}`)
	if FailureKind(err) != "rate_limited" || !Retryable(err) {
		t.Fatalf("expected retryable rate_limited, got %v", err)
	}
}

func TestServerErrorIsRetryable(t *testing.T) {
	_, err := decide(t, http.StatusInternalServerError, `{}`)
	if FailureKind(err) != "provider_error" || !Retryable(err) {
		t.Fatalf("expected retryable provider_error, got %v", err)
	}
}

func TestUnauthorizedIsPermanent(t *testing.T) {
	for _, status := range []int{http.StatusUnauthorized, http.StatusForbidden} {
		_, err := decide(t, status, `{}`)
		if FailureKind(err) != "unauthorized" {
			t.Fatalf("status %d: expected unauthorized, got %v", status, err)
		}
		if Retryable(err) {
			t.Fatalf("status %d must not be retryable", status)
		}
	}
}

func TestMalformedJSONRejected(t *testing.T) {
	_, err := decide(t, http.StatusOK, `{not json`)
	if FailureKind(err) != "malformed" {
		t.Fatalf("expected malformed, got %v", err)
	}
}

func TestResolvedModelAllowlistEnforced(t *testing.T) {
	_, err := decide(t, http.StatusOK, validJevResponse, "cloudflare/clef-flash")
	if FailureKind(err) != "unknown_model" {
		t.Fatalf("expected unknown_model, got %v", err)
	}

	d, err := decide(t, http.StatusOK, validJevResponse, "typesafe/jev-1.14-20261014")
	if err != nil {
		t.Fatalf("expected decision, got %v", err)
	}
	if d.ReturnedModel != "typesafe/jev-1.14-20261014" {
		t.Fatalf("returned model: %s", d.ReturnedModel)
	}
}

func TestAuthorizationHeaderSent(t *testing.T) {
	called := false
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		called = true
		if got := r.Header.Get("Authorization"); got != "Bearer secret-key-123" {
			t.Errorf("wrong Authorization header: %q", got)
		}
		fmt.Fprint(w, validJevResponse)
	}))
	defer srv.Close()

	client := NewClient(srv.URL, "secret-key-123", "typesafe/jev-1.14", 2*time.Second)
	if _, err := client.Decide(context.Background(), "state"); err != nil {
		t.Fatalf("decide: %v", err)
	}
	if !called {
		t.Fatal("server not called")
	}
}

func TestFailureIsNotRetryableForUnknownKinds(t *testing.T) {
	if Retryable(errors.New("boom")) {
		t.Fatal("plain errors must not be retryable")
	}
}
