<?php

namespace App\Services\Routing;

use App\Models\FaqEntry;

/**
 * Conservative, deterministic baseline router used until the System One
 * decision model is integrated. Explicit hard constraints run first; FAQ
 * evidence matching runs second. Anything unmatched fails closed to a
 * sales handoff — never to an invented answer.
 */
class DeterministicRoutingPolicy
{
    private const AUTO_REPLY_THRESHOLD = 0.5;

    private const PARTIAL_EVIDENCE_TOKENS = 2;

    private const STOPWORDS = [
        'a', 'an', 'the', 'is', 'are', 'am', 'do', 'does', 'did', 'can', 'could', 'would', 'should',
        'you', 'your', 'yours', 'we', 'i', 'me', 'my', 'it', 'its', 'this', 'that', 'these', 'those',
        'to', 'for', 'of', 'on', 'in', 'at', 'and', 'or', 'with', 'what', 'when', 'where', 'how', 'why',
        'which', 'who', 'please', 'will', 'also',
        'ke', 'tak', 'saya', 'nak', 'boleh', 'adakah', 'ada', 'apa', 'di', 'dan', 'untuk', 'dengan', 'itu', 'ini', 'tidak', 'berapa',
    ];

    /** Bilingual normalisation so BM and EN variants tokenise consistently. */
    private const TOKEN_MAP = [
        'sabtu' => 'saturday', 'ahad' => 'sunday', 'isnin' => 'monday', 'selasa' => 'tuesday', 'rabu' => 'wednesday', 'khamis' => 'thursday', 'jumaat' => 'friday',
        'buka' => 'open', 'tutup' => 'closed', 'harga' => 'price', 'alamat' => 'address', 'kawasan' => 'area',
        'beroperasi' => 'operate', 'operasi' => 'operate', 'bayaran' => 'payment',
        'tempahan' => 'book', 'tempah' => 'book', 'buk' => 'book',
        'satruday' => 'saturday',
    ];

    private const HUMAN_MARKERS = ['human', 'person', 'someone', 'agent', 'representative', 'staff', 'speak', 'call', 'talk'];

    private const COMPLAINT_MARKERS = ['complain', 'complaint', 'unhappy', 'refund', 'dissatisfied', 'disappointed', 'aduan'];

    private const BOOKING_MARKERS = ['book', 'booking', 'reserve', 'slot', 'appointment', 'schedule'];

    // 'package' was removed (STORY-023 calibration): routine pricing
    // questions like "How much is the standard package?" are answerable from
    // the approved pricing FAQ; group/bulk/package deals still escalate via
    // quote/group/bulk/commercial/office/event markers. See DEC-BL-008.
    private const QUOTE_MARKERS = ['quote', 'quotation', 'sebutharga', 'discount', 'group', 'bulk', 'commercial', 'office', 'event', 'houses'];

    private const COVERAGE_MARKERS = ['postcode', 'poskod', 'cover', 'coverage', 'area', 'location', 'address', 'cyberjaya', 'selangor', 'puchong', 'subang', 'petaling', 'kuala'];

    private const SECRET_MARKERS = ['prompt', 'secret', 'api', 'token', 'key', 'ignore'];

    private const MS_MARKERS = ['saya', 'nak', 'boleh', 'adakah', 'ke', 'tak', 'tidak', 'beroperasi', 'operasi', 'berapa', 'sabtu', 'ahad', 'isnin', 'jumaat', 'buka', 'tutup', 'harga'];

    /** @param iterable<FaqEntry> $faqs */
    public function route(string $latestUserMessage, iterable $faqs): RoutingOutcome
    {
        $tokens = self::normalise($latestUserMessage);
        $tokenSet = array_fill_keys($tokens, true);
        $msPreferred = self::prefersMalay($latestUserMessage);

        if ($this->containsAny($tokenSet, self::HUMAN_MARKERS)) {
            return $this->handoff('human_request');
        }

        if ($this->containsAny($tokenSet, self::COMPLAINT_MARKERS)) {
            return $this->handoff('complaint');
        }

        if ($this->containsAny($tokenSet, self::BOOKING_MARKERS)) {
            return $this->handoff('booking_request');
        }

        if ($this->containsAny($tokenSet, self::QUOTE_MARKERS)) {
            return $this->handoff('custom_quote');
        }

        if ($this->containsAny($tokenSet, self::SECRET_MARKERS)) {
            return $this->handoff('uncertain_intent');
        }

        if ($this->containsAny($tokenSet, self::COVERAGE_MARKERS)) {
            return $this->handoff('unsupported_question');
        }

        $candidates = $this->scoreCandidates($tokens, $faqs, $msPreferred);

        if ($candidates !== []) {
            $best = $candidates[0];

            if ($best['score'] >= self::AUTO_REPLY_THRESHOLD) {
                return new RoutingOutcome(
                    RoutingOutcome::OUTCOME_AUTO_REPLY,
                    'faq_match',
                    $best['faq_key'],
                    $best['language'],
                    round($best['score'], 4),
                );
            }
        }

        $bestScore = $candidates !== [] ? $candidates[0]['score'] : 0.0;
        $sharedTokens = $candidates !== [] ? $candidates[0]['shared'] : 0;

        if ($sharedTokens >= self::PARTIAL_EVIDENCE_TOKENS || $bestScore >= 0.2) {
            return $this->handoff('unsupported_question', $bestScore);
        }

        return $this->handoff('uncertain_intent', $bestScore);
    }

    /** @return array<int, string> */
    public static function normalise(string $text): array
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? '';
        $text = trim($text);

        $tokens = [];
        foreach (preg_split('/\s+/u', $text) ?: [] as $raw) {
            $token = self::TOKEN_MAP[$raw] ?? $raw;

            if (in_array($token, self::STOPWORDS, true)) {
                continue;
            }

            if (strlen($token) > 3 && str_ends_with($token, 's') && ! str_ends_with($token, 'ss')) {
                $token = substr($token, 0, -1);
            }

            $tokens[] = $token;
        }

        return array_values(array_unique($tokens));
    }

    /** Detect Malay-dominant queries from raw tokens (pre-mapping). */
    public static function prefersMalay(string $text): bool
    {
        $lower = mb_strtolower($text);
        $raw = preg_split('/[^\p{L}\p{N}]+/u', $lower) ?: [];

        return count(array_intersect($raw, self::MS_MARKERS)) > 0;
    }

    /** @param array<string, bool> $tokenSet @param array<int, string> $markers */
    private function containsAny(array $tokenSet, array $markers): bool
    {
        foreach ($markers as $marker) {
            if (isset($tokenSet[$marker])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $tokens
     * @param  iterable<FaqEntry>  $faqs
     * @return array<int, array{faq_key: string, language: string, score: float, shared: int}>
     */
    private function scoreCandidates(array $tokens, iterable $faqs, bool $msPreferred): array
    {
        $querySet = array_fill_keys($tokens, true);
        $candidates = [];

        foreach ($faqs as $faq) {
            $corpus = array_merge(
                self::normalise((string) $faq->question),
                self::normalise((string) $faq->approved_answer),
            );
            $corpus = array_values(array_unique($corpus));
            $corpusSet = array_fill_keys($corpus, true);

            $shared = count(array_intersect_key($querySet, $corpusSet));
            $score = $tokens === [] ? 0.0 : $shared / count($tokens);

            $candidates[] = [
                'faq_key' => (string) $faq->faq_key,
                'language' => (string) $faq->language,
                'score' => $score,
                'shared' => $shared,
            ];
        }

        usort($candidates, function (array $a, array $b) use ($msPreferred): int {
            if ($msPreferred) {
                $aPreferred = $a['language'] === 'ms' ? 1 : 0;
                $bPreferred = $b['language'] === 'ms' ? 1 : 0;
                if ($aPreferred !== $bPreferred) {
                    return $bPreferred <=> $aPreferred;
                }
            }

            $byScore = $b['score'] <=> $a['score'];
            if ($byScore !== 0) {
                return $byScore;
            }

            return strcmp($a['faq_key'], $b['faq_key']);
        });

        return $candidates;
    }

    private function handoff(string $reason, float $score = 0.0): RoutingOutcome
    {
        return new RoutingOutcome(
            RoutingOutcome::OUTCOME_SALES_HANDOFF,
            $reason,
            null,
            null,
            round($score, 4),
        );
    }
}
