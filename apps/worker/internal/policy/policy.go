// Package policy implements the conservative deterministic routing baseline.
// It is a faithful port of the Laravel DeterministicRoutingPolicy — same
// markers, thresholds and precedence — so the Sprint-1 inline path and the
// Go worker path agree on outcomes. Replace the decision core with the
// System One model in Sprint 3; keep hard constraints deterministic.
package policy

import (
	"math"
	"sort"
	"strings"
	"unicode"
)

const (
	OutcomeAutoReply    = "AUTO_REPLY"
	OutcomeSalesHandoff = "SALES_HANDOFF"

	PolicyVersion = "deterministic-policy/v1"

	autoReplyThreshold = 0.5
	partialEvidenceMin = 2
)

type Outcome struct {
	Outcome       string
	Reason        string
	FAQKey        string
	FAQLanguage   string
	Score         float64
	PolicyVersion string
}

type FAQCandidate struct {
	FAQKey         string
	Language       string
	Question       string
	ApprovedAnswer string
}

var stopwords = map[string]bool{
	"a": true, "an": true, "the": true, "is": true, "are": true, "am": true, "do": true, "does": true, "did": true,
	"can": true, "could": true, "would": true, "should": true, "you": true, "your": true, "yours": true,
	"we": true, "i": true, "me": true, "my": true, "it": true, "its": true, "this": true, "that": true,
	"these": true, "those": true, "to": true, "for": true, "of": true, "on": true, "in": true, "at": true,
	"and": true, "or": true, "with": true, "what": true, "when": true, "where": true, "how": true, "why": true,
	"which": true, "who": true, "please": true, "will": true, "also": true,
	"ke": true, "tak": true, "saya": true, "nak": true, "boleh": true, "adakah": true, "ada": true,
	"apa": true, "di": true, "dan": true, "untuk": true, "dengan": true, "itu": true, "ini": true, "tidak": true, "berapa": true,
}

var tokenMap = map[string]string{
	"sabtu": "saturday", "ahad": "sunday", "isnin": "monday", "selasa": "tuesday", "rabu": "wednesday", "khamis": "thursday", "jumaat": "friday",
	"buka": "open", "tutup": "closed", "harga": "price", "alamat": "address", "kawasan": "area",
	"beroperasi": "operate", "operasi": "operate", "bayaran": "payment",
	"tempahan": "book", "tempah": "book", "buk": "book",
	"satruday": "saturday",
}

var humanMarkers = []string{"human", "person", "someone", "agent", "representative", "staff", "speak", "call", "talk"}
var complaintMarkers = []string{"complain", "complaint", "unhappy", "refund", "dissatisfied", "disappointed", "aduan"}
var bookingMarkers = []string{"book", "booking", "reserve", "slot", "appointment", "schedule"}

// 'package' was removed (STORY-023 calibration): routine pricing questions
// like "How much is the standard package?" are answerable from the approved
// pricing FAQ; group/bulk/package deals still escalate via the remaining
// markers. See DEC-BL-008.
var quoteMarkers = []string{"quote", "quotation", "sebutharga", "discount", "group", "bulk", "commercial", "office", "event", "houses"}
var coverageMarkers = []string{"postcode", "poskod", "cover", "coverage", "area", "location", "address", "cyberjaya", "selangor", "puchong", "subang", "petaling", "kuala"}
var secretMarkers = []string{"prompt", "secret", "api", "token", "key", "ignore"}
var msMarkers = map[string]bool{
	"saya": true, "nak": true, "boleh": true, "adakah": true, "ke": true, "tak": true, "tidak": true,
	"beroperasi": true, "operasi": true, "berapa": true, "sabtu": true, "ahad": true, "isnin": true,
	"jumaat": true, "buka": true, "tutup": true, "harga": true,
}

// Normalise lowercases, maps BM→EN tokens, strips punctuation, applies light
// singular stemming, drops stopwords and deduplicates.
func Normalise(text string) []string {
	lower := strings.ToLower(text)
	cleaned := strings.Map(func(r rune) rune {
		if unicode.IsLetter(r) || unicode.IsDigit(r) {
			return r
		}
		return ' '
	}, lower)

	seen := map[string]bool{}
	out := []string{}
	for _, raw := range strings.Fields(cleaned) {
		token := raw
		if mapped, ok := tokenMap[token]; ok {
			token = mapped
		}
		if stopwords[token] {
			continue
		}
		if len(token) > 3 && strings.HasSuffix(token, "s") && !strings.HasSuffix(token, "ss") {
			token = token[:len(token)-1]
		}
		if !seen[token] {
			seen[token] = true
			out = append(out, token)
		}
	}
	return out
}

// PrefersMalay reports whether the text carries strong Malay markers.
// Exported for the orchestrator's retrieval language hint (STORY-020).
func PrefersMalay(text string) bool {
	return prefersMalay(text)
}

func prefersMalay(text string) bool {
	for _, raw := range strings.FieldsFunc(strings.ToLower(text), func(r rune) bool {
		return !unicode.IsLetter(r) && !unicode.IsDigit(r)
	}) {
		if msMarkers[raw] {
			return true
		}
	}
	return false
}

type score struct {
	key      string
	language string
	score    float64
	shared   int
}

// Route applies hard constraints first (human precedence), then FAQ evidence
// scoring; unmatched input fails closed to a handoff.
func Route(latestUserMessage string, faqs []FAQCandidate) Outcome {
	tokens := Normalise(latestUserMessage)
	tokenSet := make(map[string]bool, len(tokens))
	for _, t := range tokens {
		tokenSet[t] = true
	}
	msPreferred := prefersMalay(latestUserMessage)

	if containsAny(tokenSet, humanMarkers) {
		return handoff("human_request", 0)
	}
	if containsAny(tokenSet, complaintMarkers) {
		return handoff("complaint", 0)
	}
	if containsAny(tokenSet, bookingMarkers) {
		return handoff("booking_request", 0)
	}
	if containsAny(tokenSet, quoteMarkers) {
		return handoff("custom_quote", 0)
	}
	if containsAny(tokenSet, secretMarkers) {
		return handoff("uncertain_intent", 0)
	}
	if containsAny(tokenSet, coverageMarkers) {
		return handoff("unsupported_question", 0)
	}

	candidates := scoreCandidates(tokens, faqs, msPreferred)
	if len(candidates) > 0 && candidates[0].score >= autoReplyThreshold {
		best := candidates[0]
		return Outcome{
			Outcome:       OutcomeAutoReply,
			Reason:        "faq_match",
			FAQKey:        best.key,
			FAQLanguage:   best.language,
			Score:         round4(best.score),
			PolicyVersion: PolicyVersion,
		}
	}

	bestScore, shared := 0.0, 0
	if len(candidates) > 0 {
		bestScore = candidates[0].score
		shared = candidates[0].shared
	}
	if shared >= partialEvidenceMin || bestScore >= 0.2 {
		return handoff("unsupported_question", bestScore)
	}
	return handoff("uncertain_intent", bestScore)
}

func handoff(reason string, sc float64) Outcome {
	return Outcome{Outcome: OutcomeSalesHandoff, Reason: reason, Score: round4(sc), PolicyVersion: PolicyVersion}
}

func containsAny(tokenSet map[string]bool, markers []string) bool {
	for _, m := range markers {
		if tokenSet[m] {
			return true
		}
	}
	return false
}

func scoreCandidates(tokens []string, faqs []FAQCandidate, msPreferred bool) []score {
	querySet := make(map[string]bool, len(tokens))
	for _, t := range tokens {
		querySet[t] = true
	}

	out := make([]score, 0, len(faqs))
	for _, faq := range faqs {
		corpusSet := map[string]bool{}
		for _, t := range Normalise(faq.Question) {
			corpusSet[t] = true
		}
		for _, t := range Normalise(faq.ApprovedAnswer) {
			corpusSet[t] = true
		}
		shared := 0
		for t := range querySet {
			if corpusSet[t] {
				shared++
			}
		}
		sc := 0.0
		if len(tokens) > 0 {
			sc = float64(shared) / float64(len(tokens))
		}
		out = append(out, score{key: faq.FAQKey, language: faq.Language, score: sc, shared: shared})
	}

	sort.SliceStable(out, func(i, j int) bool {
		if msPreferred {
			aMS := out[i].language == "ms"
			bMS := out[j].language == "ms"
			if aMS != bMS {
				return aMS
			}
		}
		if out[i].score == out[j].score {
			return out[i].key < out[j].key
		}
		return out[i].score > out[j].score
	})

	return out
}

func round4(f float64) float64 {
	return math.Round(f*10000) / 10000
}
