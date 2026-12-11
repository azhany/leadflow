// Package chat implements a minimal OpenRouter Chat Completions client for
// generative summary use only. It never authorises customer-facing facts;
// output is parsed as untrusted JSON and validated by the caller.
package chat

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"strings"
	"time"
)

const PromptVersion = "summary-prompt/v1"

var (
	ErrUnauthorized  = fmt.Errorf("chat: unauthorized")
	ErrRateLimited   = fmt.Errorf("chat: rate limited")
	ErrProviderError = fmt.Errorf("chat: provider error")
	ErrTimeout       = fmt.Errorf("chat: timeout")
	ErrTransport     = fmt.Errorf("chat: transport error")
	ErrMalformed     = fmt.Errorf("chat: malformed response")
)

type Client struct {
	baseURL string
	apiKey  string
	model   string
	http    *http.Client
}

func NewClient(baseURL, apiKey, model string, timeout time.Duration) *Client {
	return &Client{
		baseURL: strings.TrimRight(baseURL, "/"),
		apiKey:  apiKey,
		model:   model,
		http:    &http.Client{Timeout: timeout},
	}
}

// Result is the validated structured summary returned by the model.
type Result struct {
	Summary             string
	SuggestedNextAction string
	RequestedModel      string
	ReturnedModel       string
	Provider            string
	PromptVersion       string
	Latency             time.Duration
	InputTokens         int
	OutputTokens        int
	Cost                float64
}

// Complete issues a single, bounded summary request.
func (c *Client) Complete(ctx context.Context, prompt string, maxTokens int) (*Result, error) {
	start := time.Now()
	body, err := json.Marshal(map[string]any{
		"model":       c.model,
		"messages":    []map[string]string{{"role": "user", "content": prompt}},
		"temperature": 0,
		"max_tokens":  maxTokens,
		"response_format": map[string]string{
			"type": "json_object",
		},
	})
	if err != nil {
		return nil, ErrMalformed
	}

	req, err := http.NewRequestWithContext(ctx, http.MethodPost, c.baseURL+"/api/v1/chat/completions", bytes.NewReader(body))
	if err != nil {
		return nil, ErrMalformed
	}
	req.Header.Set("Authorization", "Bearer "+c.apiKey)
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("Accept", "application/json")

	resp, err := c.http.Do(req)
	if err != nil {
		var urlErr *url.Error
		if errors.As(err, &urlErr) && urlErr.Timeout() {
			return nil, ErrTimeout
		}
		if ctx.Err() == context.DeadlineExceeded {
			return nil, ErrTimeout
		}
		return nil, ErrTransport
	}
	defer resp.Body.Close()

	respBody, err := io.ReadAll(io.LimitReader(resp.Body, 4<<20))
	if err != nil {
		return nil, ErrMalformed
	}

	switch {
	case resp.StatusCode == http.StatusOK:
	case resp.StatusCode == http.StatusUnauthorized, resp.StatusCode == http.StatusForbidden:
		return nil, ErrUnauthorized
	case resp.StatusCode == http.StatusTooManyRequests:
		return nil, ErrRateLimited
	case resp.StatusCode >= 500:
		return nil, ErrProviderError
	default:
		return nil, ErrProviderError
	}

	var raw struct {
		ID      string `json:"id"`
		Model   string `json:"model"`
		Choices []struct {
			Message struct {
				Content string `json:"content"`
			} `json:"message"`
		} `json:"choices"`
		Usage struct {
			PromptTokens     int     `json:"prompt_tokens"`
			CompletionTokens int     `json:"completion_tokens"`
			Cost             float64 `json:"cost"`
		} `json:"usage"`
	}
	if err := json.Unmarshal(respBody, &raw); err != nil {
		return nil, ErrMalformed
	}
	if len(raw.Choices) == 0 || strings.TrimSpace(raw.Choices[0].Message.Content) == "" {
		return nil, ErrMalformed
	}

	var parsed struct {
		Summary             string `json:"summary"`
		SuggestedNextAction string `json:"suggested_next_action"`
	}
	if err := json.Unmarshal([]byte(raw.Choices[0].Message.Content), &parsed); err != nil {
		return nil, ErrMalformed
	}
	parsed.Summary = strings.TrimSpace(parsed.Summary)
	parsed.SuggestedNextAction = strings.TrimSpace(parsed.SuggestedNextAction)
	if parsed.Summary == "" {
		return nil, ErrMalformed
	}

	providerID := ""
	if raw.Model != "" {
		providerID = raw.Model
	}
	return &Result{
		Summary:             parsed.Summary,
		SuggestedNextAction: parsed.SuggestedNextAction,
		RequestedModel:      c.model,
		ReturnedModel:       raw.Model,
		Provider:            providerID,
		PromptVersion:       PromptVersion,
		Latency:             time.Since(start),
		InputTokens:         raw.Usage.PromptTokens,
		OutputTokens:        raw.Usage.CompletionTokens,
		Cost:                raw.Usage.Cost,
	}, nil
}
