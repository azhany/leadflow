package policy

import (
	"fmt"
	"strings"

	"leadflow/worker/internal/providers/decisions"
)

const ModelPolicyVersion = "decision-policy/v1"

// ModelThresholds carries the calibrated comparator values. They are
// configuration, not constants: values must come from evaluating labelled
// datasets (see evaluation/), never from a guessed universal number.
type ModelThresholds struct {
	// IntentConfidence is the minimum FAQ_QUERY probability required to take
	// the automatic-reply path (comparison is >=).
	IntentConfidence float64
	// RequiresHuman is the probability at or above which a person takes over
	// regardless of intent (comparison is >=).
	RequiresHuman float64
}

var DefaultThresholds = ModelThresholds{IntentConfidence: 0.5, RequiresHuman: 0.5}

// DecideWithModel applies hard constraints first (human-intent precedence can
// never be overridden by the model), then validates the model's recommendation,
// then applies the FAQ evidence gate. Any unusable result fails closed.
func DecideWithModel(latestUserMessage string, faqs []FAQCandidate, d *decisions.Decision, th ModelThresholds) Outcome {
	// Deterministic hard constraints outrank every model signal.
	if hard := hardConstraint(latestUserMessage); hard != nil {
		out := *hard
		out.PolicyVersion = ModelPolicyVersion
		return out
	}

	if d == nil {
		return modelHandoff("ai_provider_failure", 0, ModelPolicyVersion)
	}

	switch d.Intent {
	case "BOOKING_REQUEST":
		return modelHandoff("booking_request", d.IntentConfidence, ModelPolicyVersion)
	case "CUSTOM_QUOTE":
		return modelHandoff("custom_quote", d.IntentConfidence, ModelPolicyVersion)
	case "HUMAN_REQUEST":
		return modelHandoff("human_request", d.IntentConfidence, ModelPolicyVersion)
	case "COMPLAINT":
		return modelHandoff("complaint", d.IntentConfidence, ModelPolicyVersion)
	case "FAQ_QUERY":
		if d.RequiresHuman >= th.RequiresHuman {
			return modelHandoff("uncertain_intent", d.RequiresHuman, ModelPolicyVersion)
		}
		if d.IntentConfidence < th.IntentConfidence {
			return modelHandoff("uncertain_intent", d.IntentConfidence, ModelPolicyVersion)
		}
		return faqEvidenceOutcome(latestUserMessage, faqs, ModelPolicyVersion)
	case "OTHER":
		if d.RequiresHuman >= th.RequiresHuman {
			return modelHandoff("human_request", d.RequiresHuman, ModelPolicyVersion)
		}
		return modelHandoff("uncertain_intent", d.IntentConfidence, ModelPolicyVersion)
	default:
		return modelHandoff("uncertain_intent", 0, ModelPolicyVersion)
	}
}

// hardConstraint ports the deterministic escalation markers. It returns nil
// when no hard constraint fires.
func hardConstraint(latestUserMessage string) *Outcome {
	tokens := Normalise(latestUserMessage)
	tokenSet := make(map[string]bool, len(tokens))
	for _, t := range tokens {
		tokenSet[t] = true
	}
	switch {
	case containsAny(tokenSet, humanMarkers):
		return handoffPtr("human_request", 0)
	case containsAny(tokenSet, complaintMarkers):
		return handoffPtr("complaint", 0)
	case containsAny(tokenSet, bookingMarkers):
		return handoffPtr("booking_request", 0)
	case containsAny(tokenSet, quoteMarkers):
		return handoffPtr("custom_quote", 0)
	case containsAny(tokenSet, secretMarkers):
		return handoffPtr("uncertain_intent", 0)
	case containsAny(tokenSet, coverageMarkers):
		return handoffPtr("unsupported_question", 0)
	default:
		return nil
	}
}

// faqEvidenceOutcome requires approved-FAQ evidence; retrieval failure never
// authorizes an auto-reply.
func faqEvidenceOutcome(latestUserMessage string, faqs []FAQCandidate, policyVersion string) Outcome {
	tokens := Normalise(latestUserMessage)
	msPreferred := prefersMalay(latestUserMessage)
	candidates := scoreCandidates(tokens, faqs, msPreferred)
	if len(candidates) > 0 && candidates[0].score >= autoReplyThreshold {
		best := candidates[0]
		return Outcome{
			Outcome:       OutcomeAutoReply,
			Reason:        "faq_match",
			FAQKey:        best.key,
			FAQLanguage:   best.language,
			Score:         round4(best.score),
			PolicyVersion: policyVersion,
		}
	}
	bestScore := 0.0
	shared := 0
	if len(candidates) > 0 {
		bestScore = candidates[0].score
		shared = candidates[0].shared
	}
	if shared >= partialEvidenceMin || bestScore >= 0.2 {
		return modelHandoff("unsupported_question", bestScore, policyVersion)
	}
	return modelHandoff("uncertain_intent", bestScore, policyVersion)
}

func modelHandoff(reason string, sc float64, policyVersion string) Outcome {
	return Outcome{Outcome: OutcomeSalesHandoff, Reason: reason, Score: round4(sc), PolicyVersion: policyVersion}
}

func handoffPtr(reason string, sc float64) *Outcome {
	o := modelHandoff(reason, sc, ModelPolicyVersion)
	return &o
}

// BuildDecisionState renders the compact, untrusted-data-only state string for
// the decisions API. History is bounded, newest last, with PII minimized.
func BuildDecisionState(businessContext, status, owner string, history []string) string {
	var sb strings.Builder
	sb.WriteString("Business: ")
	sb.WriteString(businessContext)
	sb.WriteString("\nConversation status: ")
	sb.WriteString(status)
	sb.WriteString(", owner: ")
	sb.WriteString(owner)
	sb.WriteString(".\nRecent messages (oldest first):\n")
	for _, line := range history {
		sb.WriteString("- ")
		sb.WriteString(line)
		sb.WriteString("\n")
	}
	sb.WriteString("\nClassify the latest customer message.")
	return sb.String()
}

// DecisionRequestState is a test hook kept small on purpose.
func DecisionRequestState(latestUserMessage string, history []string, status, owner string) string {
	return BuildDecisionState(
		"Residential cleaning business in Malaysia; routine questions answerable from approved FAQ content only.",
		status,
		owner,
		append(history, fmt.Sprintf("customer: %s", latestUserMessage)),
	)
}
