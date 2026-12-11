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
	"leadflow/worker/internal/policy"
	"leadflow/worker/internal/providers/decisions"
	"leadflow/worker/internal/telemetry"
)

type fakeLaravel struct {
	t             *testing.T
	mu            sync.Mutex
	status        string
	owner         string
	version       int64
	faqs          []map[string]any
	evidence      map[string]any
	commitResult  map[string]any
	commitStatus  int
	commitCalls   int
	lastProposal  map[string]any
	contextStatus int
	faqStatus     int
	lastSearchReq map[string]any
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
		evidence:      map[string]any{"sufficient": true, "threshold": 0.5, "best_score": 1.0, "ambiguous": false, "reason": nil},
		faqs: []map[string]any{
			{
				"faq_id":     "018f0a3c-7b2d-7c20-9e8f-5a6b7c8d9e01",
				"faq_key":    "hours-saturday",
				"slug":       "opening-hours",
				"version":    1,
				"language":   "en",
				"question":   "Are you open on Saturdays?",
				"answer":     "We are open Monday to Saturday, 9:00 AM to 5:00 PM. We are closed on Sundays.",
				"score":      1.0,
				"matched_by": "full_text",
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

	mux.HandleFunc("GET /api/internal/v1/events/{eventId}/context", func(w http.ResponseWriter, r *http.Request) {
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

	mux.HandleFunc("POST /api/internal/v1/faq/search", func(w http.ResponseWriter, r *http.Request) {
		if f.faqStatus != http.StatusOK {
			http.Error(w, `{"error":"boom"}`, f.faqStatus)
			return
		}
		body, _ := io.ReadAll(r.Body)
		var req map[string]any
		_ = json.Unmarshal(body, &req)
		f.mu.Lock()
		f.lastSearchReq = req
		f.mu.Unlock()
		writeJSON(w, http.StatusOK, map[string]any{
			"schema_version": "faq-search/v1",
			"business_id":    "biz-demo",
			"mode":           "full_text",
			"latency_ms":     3,
			"evidence":       f.evidence,
			"candidates":     faqs,
		})
	})

	mux.HandleFunc("POST /api/internal/v1/conversations/{conversationId}/actions", func(w http.ResponseWriter, r *http.Request) {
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
	return New(client, telemetry.NewLogger("error"), Options{DecisionProvider: "deterministic", Thresholds: policy.DefaultThresholds})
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

func bookingDecisionsServer(t *testing.T) *httptest.Server {
	t.Helper()
	return httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/api/alpha/decisions" {
			http.Error(w, `{"error":"not found"}`, http.StatusNotFound)
			return
		}
		w.Header().Set("Content-Type", "application/json")
		fmt.Fprint(w, `{
			"id": "gen-dec-test-100",
			"model": "typesafe/jev-1.14-20261014",
			"provider": "TypeSafe",
			"answers": {
				"intent": {"type": "choice", "choice": "BOOKING_REQUEST", "probabilities": {"FAQ_QUERY": 0.02, "BOOKING_REQUEST": 0.94, "CUSTOM_QUOTE": 0.02, "HUMAN_REQUEST": 0.01, "COMPLAINT": 0.005, "OTHER": 0.005}, "confidence": 0.94},
				"requires_human": {"type": "noul", "noul": 0.93, "confidence": 0.93},
				"urgency": {"type": "score", "score": 1.2, "probabilities": {"0": 0.2, "1": 0.6, "2": 0.2}, "confidence": 0.6}
			},
			"usage": {"input_tokens": 190, "output_tokens": 0, "cost": 0.0000081}
		}`)
	}))
}

func failingDecisionsServer(t *testing.T) *httptest.Server {
	t.Helper()
	return httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		http.Error(w, `{"error":"boom"}`, http.StatusInternalServerError)
	}))
}

func TestModelPathBookingHandoff(t *testing.T) {
	fake := newFakeLaravel(t)
	lar := httptest.NewServer(fake.handler())
	defer lar.Close()
	dec := bookingDecisionsServer(t)
	defer dec.Close()

	client := laravel.NewClient(lar.URL, "test-token", 5_000_000_000)
	decisionsClient := decisions.NewClient(dec.URL, "test-key", "typesafe/jev-1.14", 2_000_000_000)
	o := New(client, telemetry.NewLogger("error"), Options{DecisionProvider: "openrouter", Decisions: decisionsClient, Thresholds: policy.DefaultThresholds})

	if err := o.Handle(context.Background(), testDelivery("prov-model-1")); err != nil {
		t.Fatalf("handle: %v", err)
	}

	prop := fake.proposalSnapshot()
	if prop["action"] != "CREATE_HANDOFF" {
		t.Fatalf("expected CREATE_HANDOFF, got %v", prop["action"])
	}
	if prop["reason"] != "BOOKING_REQUEST" {
		t.Fatalf("expected BOOKING_REQUEST, got %v", prop["reason"])
	}
	dm, ok := prop["decision"].(map[string]any)
	if !ok {
		t.Fatalf("missing decision metadata in proposal: %v", prop)
	}
	if dm["returned_model"] != "typesafe/jev-1.14-20261014" || dm["request_id"] != "gen-dec-test-100" {
		t.Fatalf("decision metadata wrong: %v", dm)
	}
	if dm["input_tokens"] == nil {
		t.Fatalf("usage tokens missing: %v", dm)
	}
}

// STORY-020: the control plane's evidence verdict is authoritative; an
// insufficient retrieval result fails closed even for routine FAQ wording.
func TestInsufficientEvidenceForcesHandoff(t *testing.T) {
	fake := newFakeLaravel(t)
	fake.evidence = map[string]any{"sufficient": false, "threshold": 0.5, "best_score": 0.2, "ambiguous": false, "reason": "below_threshold"}
	fake.commitResult = map[string]any{"result": "committed", "action": "CREATE_HANDOFF"}
	srv := httptest.NewServer(fake.handler())
	defer srv.Close()

	o := newOrchestrator(t, srv)
	if err := o.Handle(context.Background(), testDelivery("prov-ev-1")); err != nil {
		t.Fatalf("handle: %v", err)
	}

	p := fake.proposalSnapshot()
	if p["action"] != laravel.ActionCreateHandoff {
		t.Fatalf("expected CREATE_HANDOFF, got %v", p["action"])
	}
	if p["reason"] != "UNSUPPORTED_QUESTION" {
		t.Fatalf("expected UNSUPPORTED_QUESTION, got %v", p["reason"])
	}
}

// STORY-020 AC-04: the proposal carries the FAQ identity + version observed
// at retrieval time so Laravel can reject stale evidence at commit.
func TestProposalCarriesFAQEvidenceMetadata(t *testing.T) {
	fake := newFakeLaravel(t)
	srv := httptest.NewServer(fake.handler())
	defer srv.Close()

	o := newOrchestrator(t, srv)
	if err := o.Handle(context.Background(), testDelivery("prov-ev-2")); err != nil {
		t.Fatalf("handle: %v", err)
	}

	p := fake.proposalSnapshot()
	if p["action"] != laravel.ActionSendFAQReply {
		t.Fatalf("expected SEND_FAQ_REPLY, got %v", p["action"])
	}
	if p["faq_entry_id"] != "018f0a3c-7b2d-7c20-9e8f-5a6b7c8d9e01" {
		t.Fatalf("expected faq_entry_id from retrieval, got %v", p["faq_entry_id"])
	}
	if v, ok := p["faq_version"].(float64); !ok || v != 1 {
		t.Fatalf("expected faq_version 1, got %v", p["faq_version"])
	}
}

// The search request is event-scoped: business_id is derived from context
// and Malay wording restricts retrieval to approved ms content.
func TestSearchRequestCarriesScopeAndLanguageHint(t *testing.T) {
	fake := newFakeLaravel(t)
	srv := httptest.NewServer(fake.handlerWithHistory([]map[string]any{
		{"direction": "inbound", "body": "Sabtu buka ke?", "received_at": "2026-12-11T10:00:00+08:00"},
	}, []map[string]any{}))
	defer srv.Close()

	o := newOrchestrator(t, srv)
	if err := o.Handle(context.Background(), testDelivery("prov-ev-3")); err != nil {
		t.Fatalf("handle: %v", err)
	}

	fake.mu.Lock()
	req := fake.lastSearchReq
	fake.mu.Unlock()

	if req == nil {
		t.Fatal("expected a faq search request")
	}
	if req["schema_version"] != "faq-search/v1" || req["business_id"] != "biz-demo" {
		t.Fatalf("unexpected search request: %v", req)
	}
	if req["language"] != "ms" {
		t.Fatalf("expected language hint ms for Malay wording, got %v", req)
	}
	if req["mode"] != "full_text" {
		t.Fatalf("expected mode full_text, got %v", req)
	}
}

func TestModelPathProviderFailureFallsClosed(t *testing.T) {
	fake := newFakeLaravel(t)
	lar := httptest.NewServer(fake.handler())
	defer lar.Close()
	dec := failingDecisionsServer(t)
	defer dec.Close()

	client := laravel.NewClient(lar.URL, "test-token", 5_000_000_000)
	decisionsClient := decisions.NewClient(dec.URL, "test-key", "typesafe/jev-1.14", 2_000_000_000)
	o := New(client, telemetry.NewLogger("error"), Options{DecisionProvider: "openrouter", Decisions: decisionsClient, Thresholds: policy.DefaultThresholds})

	if err := o.Handle(context.Background(), testDelivery("prov-model-2")); err != nil {
		t.Fatalf("handle: %v", err)
	}

	prop := fake.proposalSnapshot()
	if prop["action"] != "CREATE_HANDOFF" || prop["reason"] != "AI_PROVIDER_FAILURE" {
		t.Fatalf("expected AI_PROVIDER_FAILURE handoff, got %v / %v", prop["action"], prop["reason"])
	}
}
