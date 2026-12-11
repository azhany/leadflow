<?php

namespace App\Console\Commands;

use App\Services\FaqFixtureImporter;
use Illuminate\Console\Command;
use RuntimeException;

class ImportFaqsCommand extends Command
{
    protected $signature = 'faq:import {path? : Path to the FAQ fixture JSON}';

    protected $description = 'Import approved FAQ entries from a synthetic fixture (idempotent upsert)';

    public function handle(FaqFixtureImporter $importer): int
    {
        $path = $this->argument('path') ?? base_path('../../testdata/faq-fixture.json');

        try {
            $stats = $importer->import($path);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('FAQ import complete — created: %d, updated: %d, unchanged: %d', $stats['created'], $stats['updated'], $stats['unchanged']));

        return self::SUCCESS;
    }
}
