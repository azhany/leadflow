package laravel

import (
	"context"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"testing"

	"leadflow/worker/internal/telemetry"
)

func TestClientPropagatesTraceAndServiceIdentity(t *testing.T) {
	var gotTrace, gotTraceparent, gotService string

	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		gotTrace = r.Header.Get("X-Trace-Id")
		gotTraceparent = r.Header.Get("traceparent")
		gotService = r.Header.Get("X-Service-Id")
		w.Header().Set("Content-Type", "application/json")
		_, _ = w.Write([]byte(`{"schema_version":"internal-context/v1","event":{"provider_event_id":"evt-1","event_id":"evt-1"},"conversation":{"id":"c-1","status":"OPEN","owner":"BOT","version":1},"history":[]}`))
	}))
	defer server.Close()

	client := NewClient(server.URL, "test-token", 0)
	ctx := telemetry.WithTraceID(context.Background(), "trace-laravel-client-0001")

	if _, err := client.GetContext(ctx, "evt-1"); err != nil {
		t.Fatalf("GetContext: %v", err)
	}
	if gotTrace != "trace-laravel-client-0001" {
		t.Fatalf("missing trace header: %q", gotTrace)
	}
	if gotTraceparent == "" {
		t.Fatal("missing traceparent header")
	}
	if gotService != "leadflow-worker" {
		t.Fatalf("missing service identity: %q", gotService)
	}
}

func TestClientDecodesStaleVersionConflict(t *testing.T) {
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(http.StatusConflict)
		_ = json.NewEncoder(w).Encode(map[string]any{"result": "stale_version", "current_version": 4})
	}))
	defer server.Close()

	client := NewClient(server.URL, "test-token", 0)
	version := int64(3)
	res, err := client.CommitAction(context.Background(), "c-1", ActionProposal{SourceEventID: "evt-1", Action: ActionCreateHandoff, ExpectedConversationVersion: &version})
	if err != nil {
		t.Fatalf("unexpected error: %v", err)
	}
	if res.Result != "stale_version" || res.Version != 4 {
		t.Fatalf("unexpected result %+v", res)
	}
}
