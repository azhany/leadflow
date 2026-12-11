// Package laravel implements the authenticated internal API client between the
// Go worker and the Laravel control plane. Laravel owns business state; the
// worker only submits proposals and reads context.
package laravel

import (
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"time"

	"leadflow/worker/internal/telemetry"
)

const (
	SchemaContext = "internal-context/v1"
	SchemaFAQ     = "faq-search/v1"

	ActionSendFAQReply  = "SEND_FAQ_REPLY"
	ActionCreateHandoff = "CREATE_HANDOFF"
	ActionRecordIgnored = "RECORD_IGNORED"

	maxBodyBytes = 1 << 20 // 1 MiB
)

type HistoryEntry struct {
	Direction  string `json:"direction"`
	Body       string `json:"body"`
	ReceivedAt string `json:"received_at"`
}

type Context struct {
	SchemaVersion string `json:"schema_version"`
	Event         struct {
		EventID         string `json:"event_id"`
		ProviderEventID string `json:"provider_event_id"`
		BusinessID      string `json:"business_id"`
		Channel         string `json:"channel"`
		Status          string `json:"status"`
		TraceID         string `json:"trace_id"`
		ReceivedAt      string `json:"received_at"`
	} `json:"event"`
	Conversation struct {
		ID          string `json:"id"`
		BusinessID  string `json:"business_id"`
		CustomerRef string `json:"customer_ref"`
		Status      string `json:"status"`
		Owner       string `json:"owner"`
		Version     int64  `json:"version"`
	} `json:"conversation"`
	History []HistoryEntry `json:"history"`
}

// FAQEvidence is the control plane's evidence-sufficiency verdict for one
// retrieval query. Only Sufficient=true may accompany an automatic reply;
// anything else fails closed to a sales handoff (STORY-020).
type FAQEvidence struct {
	Sufficient bool    `json:"sufficient"`
	Threshold  float64 `json:"threshold"`
	BestScore  float64 `json:"best_score"`
	Ambiguous  bool    `json:"ambiguous"`
	Reason     string  `json:"reason"`
}

type FAQCandidate struct {
	ID        string  `json:"faq_id"`
	FAQKey    string  `json:"faq_key"`
	Slug      string  `json:"slug"`
	Version   int     `json:"version"`
	Language  string  `json:"language"`
	Question  string  `json:"question"`
	Answer    string  `json:"answer"`
	Score     float64 `json:"score"`
	MatchedBy string  `json:"matched_by"`
}

type FAQCandidates struct {
	SchemaVersion string         `json:"schema_version"`
	BusinessID    string         `json:"business_id"`
	Mode          string         `json:"mode"`
	LatencyMs     int64          `json:"latency_ms"`
	Evidence      FAQEvidence    `json:"evidence"`
	Candidates    []FAQCandidate `json:"candidates"`
}

// FAQSearchRequest is the worker-side shape of POST /api/internal/v1/faq/search.
// business_id is derived from the event context and sent as a cross-check;
// the server remains the authority on business scope.
type FAQSearchRequest struct {
	EventID    string
	BusinessID string
	Query      string
	Language   string // "en"|"ms" or "" for no single-language filter
	Mode       string // "full_text" (vector/hybrid pending STORY-021/022)
	Limit      int
}

type DecisionMeta struct {
	RequestedModel string         `json:"requested_model,omitempty"`
	ReturnedModel  string         `json:"returned_model,omitempty"`
	Provider       string         `json:"provider,omitempty"`
	RequestID      string         `json:"request_id,omitempty"`
	SchemaVersion  string         `json:"schema_version,omitempty"`
	LatencyMs      int64          `json:"latency_ms,omitempty"`
	InputTokens    int            `json:"input_tokens,omitempty"`
	OutputTokens   int            `json:"output_tokens,omitempty"`
	Cost           float64        `json:"cost,omitempty"`
	Answers        map[string]any `json:"answers,omitempty"`
}

type ActionProposal struct {
	SourceEventID               string        `json:"source_event_id"`
	ExpectedConversationVersion *int64        `json:"expected_conversation_version,omitempty"`
	Action                      string        `json:"action"`
	Reason                      string        `json:"reason,omitempty"`
	FAQKey                      string        `json:"faq_key,omitempty"`
	FAQID                       string        `json:"faq_entry_id,omitempty"`
	FAQVersion                  int           `json:"faq_version,omitempty"`
	Summary                     string        `json:"summary,omitempty"`
	SuggestedNextAction         string        `json:"suggested_next_action,omitempty"`
	Model                       string        `json:"model,omitempty"`
	Provider                    string        `json:"provider,omitempty"`
	PolicyVersion               string        `json:"policy_version,omitempty"`
	Score                       float64       `json:"score,omitempty"`
	Decision                    *DecisionMeta `json:"decision,omitempty"`
}

type ActionResult struct {
	Result  string `json:"result"`
	Action  string `json:"action,omitempty"`
	Version int64  `json:"current_version,omitempty"`
	Err     string `json:"error,omitempty"`
}

// APIError classifies internal API failures. Retryable only for 5xx/network.
type APIError struct {
	Operation string
	Status    int
	Body      string
}

func (e *APIError) Error() string {
	return fmt.Sprintf("%s: status %d", e.Operation, e.Status)
}

func (e *APIError) Retryable() bool {
	return e.Status == 0 || e.Status >= 500
}

type Client struct {
	baseURL      string
	serviceToken string
	serviceID    string
	http         *http.Client
}

func NewClient(baseURL, serviceToken string, timeout time.Duration, serviceID ...string) *Client {
	id := "leadflow-worker"
	if len(serviceID) > 0 && serviceID[0] != "" {
		id = serviceID[0]
	}
	return &Client{
		baseURL:      baseURL,
		serviceToken: serviceToken,
		serviceID:    id,
		http:         &http.Client{Timeout: timeout},
	}
}

func (c *Client) GetContext(ctx context.Context, eventID string) (*Context, error) {
	var out Context
	if err := c.do(ctx, http.MethodGet, "/api/internal/v1/events/"+eventID+"/context", nil, &out); err != nil {
		return nil, err
	}
	if out.Event.ProviderEventID == "" {
		return nil, fmt.Errorf("context: missing event in response")
	}
	return &out, nil
}

func (c *Client) SearchFAQ(ctx context.Context, req FAQSearchRequest) (*FAQCandidates, error) {
	body := map[string]any{
		"schema_version": SchemaFAQ,
		"event_id":       req.EventID,
		"business_id":    req.BusinessID,
		"query":          req.Query,
	}
	if req.Language != "" {
		body["language"] = req.Language
	}
	if req.Mode != "" {
		body["mode"] = req.Mode
	}
	if req.Limit > 0 {
		body["limit"] = req.Limit
	}

	var out FAQCandidates
	if err := c.do(ctx, http.MethodPost, "/api/internal/v1/faq/search", body, &out); err != nil {
		return nil, err
	}
	if out.SchemaVersion != "" && out.SchemaVersion != SchemaFAQ {
		return nil, fmt.Errorf("faq search: unsupported schema_version %q", out.SchemaVersion)
	}
	return &out, nil
}

func (c *Client) CommitAction(ctx context.Context, conversationID string, proposal ActionProposal) (*ActionResult, error) {
	var out ActionResult
	if err := c.do(ctx, http.MethodPost, "/api/internal/v1/conversations/"+conversationID+"/actions", proposal, &out); err != nil {
		return nil, err
	}
	return &out, nil
}

func (c *Client) do(ctx context.Context, method, path string, body any, out any) error {
	var reader io.Reader
	if body != nil {
		buf, err := json.Marshal(body)
		if err != nil {
			return fmt.Errorf("encode %s %s: %w", method, path, err)
		}
		reader = bytes.NewReader(buf)
	}

	req, err := http.NewRequestWithContext(ctx, method, c.baseURL+path, reader)
	if err != nil {
		return fmt.Errorf("build %s %s: %w", method, path, err)
	}
	req.Header.Set("Authorization", "Bearer "+c.serviceToken)
	req.Header.Set("Accept", "application/json")
	req.Header.Set("X-Service-Id", c.serviceID)
	if traceID := telemetry.TraceID(ctx); traceID != "" {
		req.Header.Set("X-Trace-Id", traceID)
		req.Header.Set("traceparent", telemetry.Traceparent(traceID))
	}
	if body != nil {
		req.Header.Set("Content-Type", "application/json")
	}

	resp, err := c.http.Do(req)
	if err != nil {
		return &APIError{Operation: method + " " + path, Status: 0}
	}
	defer resp.Body.Close()

	respBody, err := io.ReadAll(io.LimitReader(resp.Body, maxBodyBytes))
	if err != nil {
		return fmt.Errorf("read %s %s: %w", method, path, err)
	}

	if resp.StatusCode < 200 || resp.StatusCode >= 300 {
		// 409 from the action-commit endpoint carries a structured stale-version
		// payload the worker needs; decode it like a normal response.
		if resp.StatusCode == http.StatusConflict && out != nil {
			if err := json.Unmarshal(respBody, out); err != nil {
				return fmt.Errorf("decode %s %s (409): %w", method, path, err)
			}
			return nil
		}
		return &APIError{Operation: method + " " + path, Status: resp.StatusCode, Body: sanitize(respBody)}
	}

	if out == nil {
		return nil
	}
	if err := json.Unmarshal(respBody, out); err != nil {
		return fmt.Errorf("decode %s %s: %w", method, path, err)
	}
	return nil
}

func sanitize(b []byte) string {
	s := string(b)
	if len(s) > 256 {
		s = s[:256]
	}
	return s
}
