package policy

import (
	"encoding/json"
	"fmt"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

type routingCase struct {
	CaseID         string            `json:"case_id"`
	Language       string            `json:"language"`
	Conversation   []json.RawMessage `json:"conversation"`
	ExpectedIntent string            `json:"expected_intent"`
	ExpectedRoute  string            `json:"expected_route"`
	ExpectedFAQID  *string           `json:"expected_faq_id"`
	ExpectedReason *string           `json:"expected_handoff_reason"`
}

type faqFixture struct {
	Entries []struct {
		FAQID          string `json:"faq_id"`
		Language       string `json:"language"`
		Question       string `json:"question"`
		ApprovedAnswer string `json:"approved_answer"`
		Status         string `json:"status"`
		Active         bool   `json:"active"`
	} `json:"entries"`
}

func loadFAQs(t *testing.T) []FAQCandidate {
	t.Helper()
	path := fixturePath(t, "faq-fixture.json")
	data, err := os.ReadFile(path)
	if err != nil {
		t.Fatalf("read fixture: %v", err)
	}
	var fixture faqFixture
	if err := json.Unmarshal(data, &fixture); err != nil {
		t.Fatalf("parse fixture: %v", err)
	}
	candidates := []FAQCandidate{}
	for _, e := range fixture.Entries {
		if strings.ToLower(e.Status) == "approved" && e.Active {
			candidates = append(candidates, FAQCandidate{
				FAQKey:         e.FAQID,
				Language:       e.Language,
				Question:       e.Question,
				ApprovedAnswer: e.ApprovedAnswer,
			})
		}
	}
	return candidates
}

func loadCases(t *testing.T) []routingCase {
	t.Helper()
	path := fixturePath(t, "lead-routing-cases.jsonl")
	data, err := os.ReadFile(path)
	if err != nil {
		t.Fatalf("read routing cases: %v", err)
	}
	cases := []routingCase{}
	for _, line := range strings.Split(string(data), "\n") {
		line = strings.TrimSpace(line)
		if line == "" {
			continue
		}
		var c routingCase
		if err := json.Unmarshal([]byte(line), &c); err != nil {
			t.Fatalf("parse routing case: %v", err)
		}
		cases = append(cases, c)
	}
	return cases
}

func fixturePath(t *testing.T, name string) string {
	t.Helper()
	// apps/worker/internal/policy -> repo root -> testdata
	p := filepath.Join("..", "..", "..", "..", "testdata", name)
	if _, err := os.Stat(p); err != nil {
		t.Fatalf("fixture %s not found at %s (cwd-relative)", name, p)
	}
	return p
}

func latestUserMessage(t *testing.T, c routingCase) string {
	t.Helper()
	last := ""
	for _, raw := range c.Conversation {
		var turn struct {
			Role    string `json:"role"`
			Content string `json:"content"`
		}
		if err := json.Unmarshal(raw, &turn); err != nil {
			t.Fatalf("parse conversation turn: %v", err)
		}
		if turn.Role == "user" {
			last = turn.Content
		}
	}
	return last
}

func handoffReasonFor(reason string) string {
	switch reason {
	case "booking_request":
		return "BOOKING_REQUEST"
	case "custom_quote":
		return "CUSTOM_QUOTE"
	case "human_request":
		return "HUMAN_REQUEST"
	case "complaint":
		return "COMPLAINT"
	case "unsupported_question":
		return "UNSUPPORTED_QUESTION"
	case "uncertain_intent":
		return "UNCERTAIN_INTENT"
	default:
		return strings.ToUpper(reason)
	}
}

// goldenCaseIDs is the reviewed golden set (STORY-009/017). Cases added
// later (ROUTE-025+) extend the dataset toward 60+ and are the measurement
// surface of the evaluation harness (evaluation/scripts/evaluate_routing.py),
// including documented calibration gaps; they are not asserted as passing here.
func goldenCaseIDs() map[string]bool {
	ids := map[string]bool{}
	for i := 1; i <= 24; i++ {
		ids[fmt.Sprintf("ROUTE-%03d", i)] = true
	}
	return ids
}

func TestRoutingCases(t *testing.T) {
	faqs := loadFAQs(t)
	cases := loadCases(t)
	if len(cases) == 0 {
		t.Fatal("no routing cases loaded")
	}
	golden := goldenCaseIDs()
	for _, c := range cases {
		c := c
		if !golden[c.CaseID] {
			continue
		}
		t.Run(c.CaseID, func(t *testing.T) {
			msg := latestUserMessage(t, c)
			outcome := Route(msg, faqs)

			if c.ExpectedRoute == OutcomeAutoReply {
				if outcome.Outcome != OutcomeAutoReply {
					t.Fatalf("expected AUTO_REPLY, got %s (reason %s)", outcome.Outcome, outcome.Reason)
				}
				if c.ExpectedFAQID != nil && outcome.FAQKey != *c.ExpectedFAQID {
					t.Fatalf("expected faq %s, got %s", *c.ExpectedFAQID, outcome.FAQKey)
				}
				return
			}

			if outcome.Outcome != OutcomeSalesHandoff {
				t.Fatalf("expected SALES_HANDOFF, got AUTO_REPLY faq=%s", outcome.FAQKey)
			}
			if c.ExpectedReason != nil && handoffReasonFor(outcome.Reason) != *c.ExpectedReason {
				t.Fatalf("expected reason %s, got %s", *c.ExpectedReason, handoffReasonFor(outcome.Reason))
			}
		})
	}
}

// ROUTE-028 calibration (DEC-BL-008): routine package pricing questions are
// answerable from the approved pricing FAQ; genuine deal wording escalates.
func TestPackagePricingNotQuote(t *testing.T) {
	faqs := loadFAQs(t)

	routine := Route("How much is the standard package?", faqs)
	if routine.Outcome != OutcomeAutoReply || routine.FAQKey != "pricing-standard" {
		t.Fatalf("expected AUTO_REPLY pricing-standard, got %s faq=%s", routine.Outcome, routine.FAQKey)
	}

	deals := []string{
		"Can you quote a package for our office event?",
		"We need a bulk group rate for 20 units",
	}
	for _, msg := range deals {
		outcome := Route(msg, faqs)
		if outcome.Outcome != OutcomeSalesHandoff || outcome.Reason != "custom_quote" {
			t.Fatalf("expected custom_quote handoff for %q, got %s/%s", msg, outcome.Outcome, outcome.Reason)
		}
	}
}

func TestNormaliseBasics(t *testing.T) {
	got := Normalise("Saturdays, saturday! SATURDAY")
	if len(got) != 1 || got[0] != "saturday" {
		t.Fatalf("expected [saturday], got %v", got)
	}
}

func TestNormaliseMalayMapping(t *testing.T) {
	got := Normalise("Sabtu buka ke?")
	joined := strings.Join(got, ",")
	if !strings.Contains(joined, "saturday") || !strings.Contains(joined, "open") {
		t.Fatalf("expected saturday/open in tokens, got %v", got)
	}
}

func TestHumanPrecedenceOverFAQ(t *testing.T) {
	faqs := loadFAQs(t)
	outcome := Route("I know your hours, but I need to speak with a person.", faqs)
	if outcome.Reason != "human_request" {
		t.Fatalf("expected human_request, got %s", outcome.Reason)
	}
}

func TestEmptyMessageFailsClosed(t *testing.T) {
	faqs := loadFAQs(t)
	outcome := Route("", faqs)
	if outcome.Outcome != OutcomeSalesHandoff {
		t.Fatalf("empty message must fail closed to handoff, got %s", outcome.Outcome)
	}
}
