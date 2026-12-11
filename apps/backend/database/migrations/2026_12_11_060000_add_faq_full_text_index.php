<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL full-text search index over FAQ question + approved answer
 * (STORY-020). The generated tsvector column keeps the index consistent with
 * content edits; a GIN index serves websearch_to_tsquery lookups.
 *
 * SQLite (unit/feature tests) has no tsvector; the lexical retriever covers
 * those drivers and the Postgres path falls back to it when FTS yields no
 * candidates. Only the pgsql branch touches driver-specific SQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("ALTER TABLE faq_entries ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (
            to_tsvector('english', coalesce(question, '') || ' ' || coalesce(approved_answer, '') || ' ' || coalesce(category, ''))
        ) STORED");
        DB::statement('CREATE INDEX faq_entries_search_vector_idx ON faq_entries USING GIN (search_vector)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS faq_entries_search_vector_idx');
        DB::statement('ALTER TABLE faq_entries DROP COLUMN IF EXISTS search_vector');
    }
};
