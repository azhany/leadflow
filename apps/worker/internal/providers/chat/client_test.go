package chat

import (
	"context"
	"errors"
	"fmt"
	"net/http"
	"net/http/httptest"
	"testing"
	"time"

	"encoding/json"
)

func okResponse(summary, next string) string {
	inner, _ := json.Marshal(map[string]string{"summary": summary, "suggested_next_action": next})
	outer, _ := json.Marshal(map[string]any{
		"id":    "chatcmpl-test-1",
		"model": "pinned-chat-model",
		"choices": []map[string]any{
			{"message": map[string]string{"content": string(inner)}},
		},
		"usage": map[string]any{"prompt_tokens": 120, "completion_tokens": 40, "cost": 0.0001},
	})
	return string(outer)
}

func TestCompleteValid(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/api/v1/chat/completions" {
			http.Error(w, "not found", http.StatusNotFound)
			return
		}
		w.Header().Set("Content-Type", "application/json")
		fmt.Fprint(w, okResponse("Customer asked to book.", "Sales to confirm availability."))
	}))
	defer srv.Close()

	c := NewClient(srv.URL, "key", "pinned-chat-model", 5*time.Second)
	res, err := c.Complete(context.Background(), "prompt", 256)
	if err != nil {
		t.Fatalf("complete: %v", err)
	}
	if res.Summary == "" || res.PromptVersion != PromptVersion {
		t.Fatalf("result: %+v", res)
	}
	if res.InputTokens != 120 || res.OutputTokens != 40 {
		t.Fatalf("usage: %+v", res)
	}
}

func TestCompleteBadContentFails(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		fmt.Fprint(w, `{"id":"x","model":"m","choices":[{"message":{"content":"not json"}}],"usage":{}}`)
	}))
	defer srv.Close()

	c := NewClient(srv.URL, "key", "model", 5*time.Second)
	if _, err := c.Complete(context.Background(), "prompt", 256); !errors.Is(err, ErrMalformed) {
		t.Fatalf("expected ErrMalformed, got %v", err)
	}
}

func TestCompleteStatusClassification(t *testing.T) {
	cases := []struct {
		status int
		want   error
	}{
		{http.StatusUnauthorized, ErrUnauthorized},
		{http.StatusForbidden, ErrUnauthorized},
		{http.StatusTooManyRequests, ErrRateLimited},
		{http.StatusInternalServerError, ErrProviderError},
		{http.StatusServiceUnavailable, ErrProviderError},
	}
	for _, tc := range cases {
		t.Run(fmt.Sprint(tc.status), func(t *testing.T) {
			srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
				http.Error(w, "boom", tc.status)
			}))
			defer srv.Close()
			c := NewClient(srv.URL, "key", "model", 5*time.Second)
			if _, err := c.Complete(context.Background(), "prompt", 256); !errors.Is(err, tc.want) {
				t.Fatalf("status %d: expected %v, got %v", tc.status, tc.want, err)
			}
		})
	}
}

func TestCompleteTimeout(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		time.Sleep(300 * time.Millisecond)
		fmt.Fprint(w, okResponse("s", "n"))
	}))
	defer srv.Close()

	c := NewClient(srv.URL, "key", "model", 50*time.Millisecond)
	if _, err := c.Complete(context.Background(), "prompt", 256); !errors.Is(err, ErrTimeout) {
		t.Fatalf("expected ErrTimeout, got %v", err)
	}
}
