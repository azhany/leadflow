<?php

/*
|--------------------------------------------------------------------------
| FAQ retrieval configuration (STORY-020)
|--------------------------------------------------------------------------
|
| Evidence-gated retrieval: PostgreSQL full-text search gates candidates and
| a calibrated evidence threshold plus tie/ambiguity policy decides whether
| the retrieved corpus supports an automatic reply. Anything below the
| threshold is a sales handoff, never a guessed answer.
|
| Thresholds are configuration, not constants: defaults here are placeholders
| and must be calibrated from the labelled dataset via evaluation/ before
| they are relied on (docs/EVALUATION.md §5).
*/

return [

    // Retrieval mode requested by callers. Only 'full_text' is implemented
    // until the optional vector path lands (STORY-021/022); 'vector' and
    // 'hybrid' are rejected by the endpoint until then.
    'mode' => env('FAQ_RETRIEVAL_MODE', 'full_text'),

    // Minimum normalized evidence score (query-token overlap with the
    // question + approved answer) required for an automatic reply.
    // Placeholder default; calibrate via the evaluation harness.
    'evidence_threshold' => (float) env('FAQ_EVIDENCE_THRESHOLD', 0.5),

    // Two candidates within this score margin (both above the threshold) are
    // treated as ambiguous and hand off instead of guessing (FAQ-006).
    'tie_margin' => (float) env('FAQ_TIE_MARGIN', 0.05),

    'default_limit' => (int) env('FAQ_SEARCH_LIMIT', 5),

    'max_limit' => 10,

    // PostgreSQL text-search configuration used by the full-text index.
    // 'english' stems English inflections; Malay tokens pass through as
    // lexemes and the bilingual normalization layer maps BM terms.
    'fts_config' => env('FAQ_FTS_CONFIG', 'english'),

];
