<?php

namespace Database\Seeders;

use App\Models\FaqEntry;
use App\Services\FaqFixtureImporter;
use Illuminate\Database\Seeder;
use Throwable;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(SalesUserSeeder::class);

        try {
            app(FaqFixtureImporter::class)->import(base_path('../../testdata/faq-fixture.json'));
        } catch (Throwable $e) {
            // FAQ fixture is optional in packaged images; seed it explicitly
            // with `php artisan faq:import` when it is available.
            $this->command->warn('FAQ fixture not imported: '.$e->getMessage());
        }

        if (FaqEntry::query()->exists()) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
