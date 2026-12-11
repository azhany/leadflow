package policy

import (
	"testing"

	"leadflow/worker/internal/providers/decisions"
)

func bookingDecision(intentConfidence float64, requiresHuman float64) *decisions.Decision {
	return &decisions.Decision{
		Intent:              "BOOKING_REQUEST",
		IntentConfidence:    intentConfidence,
		RequiresHuman:       requiresHuman,
		IntentProbabilities: map[string]float64{"BOOKING_REQUEST": intentConfidence},
	}
}

func faqDecision(confidence float64, requiresHuman float64) *decisions.Decision {
	return &decisions.Decision{
		Intent:              "FAQ_QUERY",
		IntentConfidence:    confidence,
		RequiresHuman:       requiresHuman,
		IntentProbabilities: map[string]float64{"FAQ_QUERY": confidence},
	}
}

func saturdayFAQs() []FAQCandidate {
	return []FAQCandidate{{
		FAQKey:         "hours-saturday",
		Language:       "en",
		Question:       "Are you open on Saturdays?",
		ApprovedAnswer: "We are open Monday to Saturday, 9:00 AM to 5:00 PM. We are closed on Sundays.",
	}}
}

// Hard constraints outrank model output (human precedence).
func TestHardConstraintBeatsModel(t *testing.T) {
	out := DecideWithModel("please speak to a person", saturdayFAQs(), faqDecision(0.99, 0.01), DefaultThresholds)
	if out.Outcome != OutcomeSalesHandoff || out.Reason != "human_request" {
		t.Fatalf("hard constraint lost: %+v", out)
	}
}

// Explicit booking intent wins over FAQ evidence (ROUTE-009).
// Note: the message deliberately avoids deterministic booking markers so the
// model path (not the hard constraint) is exercised.
func TestBookingIntentHandsOff(t *testing.T) {
	out := DecideWithModel("I would like to come in on Saturday", saturdayFAQs(), bookingDecision(0.93, 0.9), DefaultThresholds)
	if out.Outcome != OutcomeSalesHandoff || out.Reason != "booking_request" {
		t.Fatalf("booking not handled: %+v", out)
	}
}

// requires_human at or above threshold overrides a high FAQ_QUERY probability.
func TestRequiresHumanOverridesFAQ(t *testing.T) {
	out := DecideWithModel("are you open on Saturdays?", saturdayFAQs(), faqDecision(0.95, 0.5), DefaultThresholds)
	if out.Outcome != OutcomeSalesHandoff || out.Reason != "uncertain_intent" {
		t.Fatalf("requires_human not honored: %+v", out)
	}
}

// Below the intent confidence threshold fails closed (DEC-017).
func TestLowConfidenceFAQFailsClosed(t *testing.T) {
	out := DecideWithModel("what time are you open?", saturdayFAQs(), faqDecision(0.4, 0.01), DefaultThresholds)
	if out.Outcome != OutcomeSalesHandoff || out.Reason != "uncertain_intent" {
		t.Fatalf("low confidence did not fail closed: %+v", out)
	}
}

// At exactly the threshold the comparison is inclusive (>=) — pinned comparator semantics.
func TestThresholdComparatorInclusive(t *testing.T) {
	out := DecideWithModel("are you open on Saturdays?", saturdayFAQs(), faqDecision(0.5, 0.1), ModelThresholds{IntentConfidence: 0.5, RequiresHuman: 0.5})
	if out.Outcome != OutcomeAutoReply {
		t.Fatalf("inclusive threshold rejected: %+v", out)
	}
}

// FAQ evidence gate still applies under the model path.
func TestFAQEvidenceGateUnderModel(t *testing.T) {
	out := DecideWithModel("what time are you open?", nil, faqDecision(0.9, 0.1), DefaultThresholds)
	if out.Outcome != OutcomeSalesHandoff {
		t.Fatalf("missing evidence did not fail closed: %+v", out)
	}
}

// Provider failure fails closed to AI_PROVIDER_FAILURE (fail-closed rule).
func TestModelFailureFailsClosed(t *testing.T) {
	out := DecideWithModel("anything", saturdayFAQs(), nil, DefaultThresholds)
	if out.Outcome != OutcomeSalesHandoff || out.Reason != "ai_provider_failure" {
		t.Fatalf("provider failure did not fail closed: %+v", out)
	}
}

func TestOtherIntentWithHumanSignal(t *testing.T) {
	d := &decisions.Decision{Intent: "OTHER", IntentConfidence: 0.8, RequiresHuman: 0.9, IntentProbabilities: map[string]float64{"OTHER": 0.8}}
	out := DecideWithModel("hello there", saturdayFAQs(), d, DefaultThresholds)
	if out.Reason != "human_request" {
		t.Fatalf("OTHER with human signal: %+v", out)
	}
}

// Jev and Clef Flash decisions with the same content route equivalently (DEC-019).
// The message avoids hard-constraint markers so the model path is exercised.
func TestJevClefFlashParity(t *testing.T) {
	jexample := bookingDecision(0.93, 0.95)
	cfexample := bookingDecision(0.91, 0.88)
	a := DecideWithModel("I would like to come in this weekend", saturdayFAQs(), jexample, DefaultThresholds)
	b := DecideWithModel("I would like to come in this weekend", saturdayFAQs(), cfexample, DefaultThresholds)
	if a.Outcome != b.Outcome || a.Reason != b.Reason {
		t.Fatalf("parity broken: %+v vs %+v", a, b)
	}
}
