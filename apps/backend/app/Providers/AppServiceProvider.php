<?php

namespace App\Providers;

use App\Services\Messaging\EventPublisher;
use App\Services\Messaging\RabbitMqPublisher;
use App\Services\Retrieval\FaqRetriever;
use App\Services\Retrieval\FaqSearchService;
use App\Services\Retrieval\HybridCandidateMerger;
use App\Services\Retrieval\LexicalFaqRetriever;
use App\Services\Retrieval\PostgresFullTextFaqRetriever;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(EventPublisher::class, RabbitMqPublisher::class);

        // Evidence-gated retrieval (STORY-020): PostgreSQL full-text search
        // where available, driver-independent lexical baseline otherwise.
        $this->app->bind(FaqRetriever::class, function () {
            $pgReady = DB::connection()->getDriverName() === 'pgsql'
                && Schema::hasColumn('faq_entries', 'search_vector');

            return $pgReady
                ? new PostgresFullTextFaqRetriever(new LexicalFaqRetriever)
                : new LexicalFaqRetriever;
        });

        // Explicit wiring so the nullable vector slot stays null until
        // STORY-021 provides a vector retriever (container auto-resolution
        // would otherwise inject the lexical retriever into both slots).
        $this->app->bind(FaqSearchService::class, function ($app) {
            $vectorRetriever = null; // STORY-021: FAQ_VECTOR_ENABLED wiring

            return new FaqSearchService(
                $app->make(FaqRetriever::class),
                $vectorRetriever,
                new HybridCandidateMerger,
            );
        });
    }

    public function boot(): void
    {
        //
    }
}
