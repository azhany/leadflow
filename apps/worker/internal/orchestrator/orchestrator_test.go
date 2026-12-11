package orchestrator

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/http/httptest"
	"sync"
	"testing"

	"leadflow/worker/internal/consumer"
	"leadflow/worker/internal/laravel"
	"leadflow/worker/internal/telemetry"
)

type fakeLaravel struct {
	t             *testing.T
	mu            sync.Mutex
	status        string
	owner         string
	version       int64
	faqs          []map[string]any
	commitResult  map[string]any
	commitStatus  int
	commitCalls   int
	lastProposal  map[string]any
	contextStatus int
	faqStatus     int
}

func newFakeLaravel(t *testing.T) *fakeLaravel {
	return &fakeLaravel{
		t:             t,
		status:        "OPEN",
		owner:         "BOT",
		version:       7,
		commitStatus:  http.StatusOK,
		commitResult:  map[string]any{"result": "committed", "action": "SEND_FAQ_REPLY"},
		contextStatus: http.StatusOK,
		faqStatus:     http.StatusOK,
		faqs: []map[string]any{
			{
				"id":              "faq-1",
				"faq_key":         "hours-saturday",
				"question":        "Are you open on Saturdays?",
				"approved_answer": "We are open Monday to Saturday, 9:00 AM to 5:00 PM. We are closed on Sundays.",
				"language":        "en",
				"version":         1,
			},
		},
	}
}

func (f *fakeLaravel) commitCallsCount() int {
	f.mu.Lock()
	defer f.mu.Unlock()
	return f.commitCalls
}

func (f *fakeLaravel) proposalSnapshot() map[string]any {
	f.mu.Lock()
	defer f.mu.Unlock()
	snapshot := map[string]any{}
	for k, v := range f.lastProposal {
		snapshot[k] = v
	}
	return snapshot
}

func (f *fakeLaravel) handler() http.Handler {
	return f.handlerWithHistory([]map[string]any{
		{"direction": "inbound", "body": "Are you open on Saturdays?", "received_at": "2026-12-11T10:00:00+08:00"},
	}, f.faqs)
}

func (f *fakeLaravel) handlerWithHistory(history []map[string]any, faqs []map[string]any) http.Handler {
	mux := http.NewServeMux()

	mux.HandleFunc("GET /internal/v1/events/{eventId}/context", func(w http.ResponseWriter, r *http.Request) {
		if r.Header.Get("Authorization") != "Bearer test-token" {
			http.Error(w, `{"error":"unauthorized"}`, http.StatusUnauthorized)
			return
		}
		if f.contextStatus != http.StatusOK {
			http.Error(w, `{"error":"boom"}`, f.contextStatus)
			return
		}
		writeJSON(w, http.StatusOK, map[string]any{
			"schema_version": "internal-context/v1",
			"event": map[string]any{
				"event_id":          "evt-internal-1",
				"provider_event_id": r.PathValue("eventId"),
				"business_id":       "biz-demo",
				"channel":           "simulated",
				"status":            "received",
				"trace_id":          "trace-1",
				"received_at":       "2026-12-11T10:00:00+08:00",
			},
			"conversation": map[string]any{
				"id":           "conv-1",
				"business_id":  "biz-demo",
				"customer_ref": "+60123456789",
				"status":       f.status,
				"owner":        f.owner,
				"version":      f.version,
			},
			"history": history,
		})
	})

	mux.HandleFunc("POST /internal/v1/faq/search", func(w http.ResponseWriter, r *http.Request) {
		if f.faqStatus != http.StatusOK {
			http.Error(w, `{"error":"boom"}`, f.faqStatus)
			return
		}
		writeJSON(w, http.StatusOK, map[string]any{
			"schema_version": "faq-search/v1",
			"business_id":    "biz-demo",
			"candidates":     faqs,
		})
	})

	mux.HandleFunc("POST /internal/v1/conversations/{conversationId}/actions", func(w http.ResponseWriter, r *http.Request) {
		body, _ := io.ReadAll(r.Body)
		var proposal map[string]any
		if err := json.Unmarshal(body, &proposal); err != nil {
			http.Error(w, `{"error":"bad json"}`, http.StatusBadRequest)
			return
		}
		f.mu.Lock()
		f.commitCalls++
		f.lastProposal = proposal
		f.mu.Unlock()
		if f.commitStatus != http.StatusOK {
			writeJSON(w, f.commitStatus, f.commitResult)
			return
		}
		writeJSON(w, http.StatusOK, f.commitResult)
	})

	return mux
}

func writeJSON(w http.ResponseWriter, status int, body any) {
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(status)
	_ = json.NewEncoder(w).Encode(body)
}

func testDelivery(eventID string) consumer.Delivery {
	env := map[string]any{
		"schema_version": "lead-inbound/v1",
		"event_id":       "evt-internal-1",
		"trace_id":       "trace-1",
		"data": map[string]any{
			"event_id":          "evt-internal-1",
			"provider_event_id": eventID,
			"conversation_id":   "conv-1",
			"business_id":       "biz-demo",
			"channel":           "simulated",
			"trace_id":          "trace-1",
			"received_at":       "2026-12-11T10:00:00+08:00",
		},
	}
	body, _ := json.Marshal(env)
	return consumer.Delivery{Body: body}
}

func newOrchestrator(t *testing.T, srv *httptest.Server) *Orchestrator {
	t.Helper()
	client := laravel.NewClient(srv.URL, "test-token", 5_000_000_000) // 5s
	return New(client, telemetry.NewLogger("error"))
}

func TestFAQQueryCommitsReply(t *testing.T) {
	fake := newFakeLaravel(t)
	srv := httptest.NewServer(fake.handler())
	defer srv.Close()

	o := newOrchestrator(t, srv)
	if err := o.Handle(context.Background(), testDelivery("prov-1")); err != nil {
		t.Fatalf("handle: %v", err)
	}

	if fake.commitCallsCount() != 1 {
		t.Fatalf("expected 1 commit call, got %d", fake.commitCallsCount())
	}
	proposal := fake.proposalSnapshot()
	if proposal["action"] != laravel.ActionSendFAQReply {
		t.Fatalf("expected SEND_FAQ_REPLY, got %v", proposal["action"])
	}
	if proposal["faq_key"] != "hours-saturday" {
		t.Fatalf("expected hours-saturday, got %v", proposal["faq_key"])
	}
	version, ok := proposal["expected_conversation_version"].(float64)
	if !ok || version != 7 {
		t.Fatalf("expected expected_conversation_version 7, got %v", proposal["expected_conversation_version"])
	}
}

func TestSalesOwnedRecordsIgnoredWithoutCommittingReply(t *testing.T) {
	fake := newFakeLaravel(t)
	fake.status = "SALES_OWNED"
	fake.owner = "SALES"
	fake.commitResult = map[string]any{"result": "ignored_sales_owned"}
	srv := httptest.NewServer(fake.handler())
	defer srv.Close()

	o := newOrchestrator(t, srv)
	if err := o.Handle(context.Background(), testDelivery("prov-2")); err != nil {
		t.Fatalf("handle: %v", err)
	}
	if p := fake.proposalSnapshot(); p["action"] != laravel.ActionRecordIgnored {
		t.Fatalf("expected RECORD_IGNORED, got %v", p["action"])
	}
}

func TestBookingRequestCreatesHandoffProposal(t *testing.T) {
	fake := newFakeLaravel(t)
	fake.commitResult = map[string]any{"result": "committed", "action": "CREATE_HANDOFF"}
	srv := httptest.NewServer(fake.handlerWithHistory([]map[string]any{
		{"direction": "inbound", "body": "Can you book me for this Saturday?", "received_at": "2026-12-11T10:00:00+08:00"},
	}, []map[string]any{}))
	defer srv.Close()

	o := newOrchestrator(t, srv)
	if err := o.Handle(context.Background(), testDelivery("prov-3")); err != nil {
		t.Fatalf("handle: %v", err)
	}
	p := fake.proposalSnapshot()
	if p["action"] != laravel.ActionCreateHandoff {
		t.Fatalf("expected CREATE_HANDOFF, got %v", p["action"])
	}
	if p["reason"] != "BOOKING_REQUEST" {
		t.Fatalf("expected BOOKING_REQUEST, got %v", p["reason"])
	}
	if p["summary"] == "" || p["summary"] == nil {
		t.Fatal("expected deterministic summary in handoff proposal")
	}
}

func TestInvalidEnvelopeIsPermanent(t *testing.T) {
	fake := newFakeLaravel(t)
	srv := httptest.NewServer(fake.handler())
	defer srv.Close()

	o := newOrchestrator(t, srv)
	err := o.Handle(context.Background(), consumer.Delivery{Body: []byte(`{"schema_version":"nope"}`)})
	var p consumer.PermanentError
	if !errors.As(err, &p) {
		t.Fatalf("expected PermanentError, got %v", err)
	}
}

func TestContextFailureIsRetryable(t *testing.T) {
	fake := newFakeLaravel(t)
	fake.contextStatus = http.StatusInternalServerError
	srv := httptest.NewServer(fake.handler())
	defer srv.Close()

	o := newOrchestrator(t, srv)
	err := o.Handle(context.Background(), testDelivery("prov-4"))
	var r consumer.RetryableError
	if !errors.As(err, &r) {
		t.Fatalf("expected RetryableError, got %v", err)
	}
}

func TestFAQSearchFailureIsRetryable(t *testing.T) {
	fake := newFakeLaravel(t)
	fake.faqStatus = http.StatusBadGateway
	srv := httptest.NewServer(fake.handler())
	defer srv.Close()

	o := newOrchestrator(t, srv)
	err := o.Handle(context.Background(), testDelivery("prov-5"))
	var r consumer.RetryableError
	if !errors.As(err, &r) {
		t.Fatalf("expected RetryableError, got %v", err)
	}
}

func TestStaleVersionIsAckedNotRetried(t *testing.T) {
	fake := newFakeLaravel(t)
	fake.commitStatus = http.StatusConflict
	fake.commitResult = map[string]any{"result": "stale_version", "current_version": 8}
	srv := httptest.NewServer(fake.handler())
	defer srv.Close()

	o := newOrchestrator(t, srv)
	if err := o.Handle(context.Background(), testDelivery("prov-6")); err != nil {
		t.Fatalf("stale version must be acknowledged without error, got %v", err)
	}
}

func TestConcurrentHandlingBoundsCommits(t *testing.T) {
	fake := newFakeLaravel(t)
	srv := httptest.NewServer(fake.handler())
	defer srv.Close()

	o := newOrchestrator(t, srv)
	var wg sync.WaitGroup
	for i := 0; i < 8; i++ {
		wg.Add(1)
		go func(i int) {
			defer wg.Done()
			_ = o.Handle(context.Background(), testDelivery(fmt.Sprintf("prov-%d", i)))
		}(i)
	}
	wg.Wait()
	if fake.commitCallsCount() == 0 {
		t.Fatal("expected commits to be attempted")
	}
}
