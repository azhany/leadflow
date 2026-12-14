<?php

namespace App\Services;

use App\Models\FaqEntry;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FaqFixtureImporter
{
    public const DEFAULT_BUSINESS_ID = 'biz-seri-bersih-demo';

    public static function samplePath(): string
    {
        return base_path('../../testdata/faq-fixture.json');
    }

    /**
     * @return array{created: int, updated: int, unchanged: int}
     */
    public function import(string $fixturePath, bool $missingOnly = false): array
    {
        if (! is_readable($fixturePath)) {
            throw new RuntimeException("Fixture not readable: {$fixturePath}");
        }

        $raw = json_decode((string) file_get_contents($fixturePath), true, flags: JSON_THROW_ON_ERROR);

        $businessId = $raw['business']['business_id'] ?? self::DEFAULT_BUSINESS_ID;
        $entries = $raw['entries'] ?? [];

        if (! is_array($entries)) {
            throw new RuntimeException('Fixture entries must be an array.');
        }

        $stats = ['created' => 0, 'updated' => 0, 'unchanged' => 0];

        DB::transaction(function () use ($entries, $businessId, $missingOnly, &$stats) {
            foreach ($entries as $entry) {
                foreach (['faq_id', 'slug', 'question', 'approved_answer', 'language', 'status'] as $required) {
                    if (! isset($entry[$required]) || ! is_string($entry[$required]) || $entry[$required] === '') {
                        throw new RuntimeException('Fixture entry missing required key: '.$required);
                    }
                }

                $status = strtolower($entry['status']);
                if (! in_array($status, ['draft', 'approved', 'revoked'], true)) {
                    throw new RuntimeException("Unknown FAQ status in fixture: {$entry['status']}");
                }

                $attributes = [
                    'slug' => $entry['slug'],
                    'category' => $entry['category'] ?? null,
                    'language' => $entry['language'],
                    'question' => $entry['question'],
                    'approved_answer' => $entry['approved_answer'],
                    'status' => $status,
                    'active' => (bool) ($entry['active'] ?? false),
                    'version' => max(1, (int) ($entry['version'] ?? 1)),
                ];

                if ($status === 'approved') {
                    $attributes['approved_at'] = now();
                }

                $existing = FaqEntry::query()->firstOrCreate([
                    'business_id' => $businessId, 'faq_key' => $entry['faq_id'],
                ], $attributes);
                if ($existing->wasRecentlyCreated) {
                    $stats['created']++;

                    continue;
                }

                if ($missingOnly) {
                    $stats['unchanged']++;

                    continue;
                }

                $existing = FaqEntry::query()->lockForUpdate()->findOrFail($existing->getKey());
                $changed = $existing->question !== $attributes['question']
                    || $existing->approved_answer !== $attributes['approved_answer']
                    || $existing->status !== $attributes['status']
                    || $existing->active !== $attributes['active']
                    || $existing->language !== $attributes['language']
                    || $existing->slug !== $attributes['slug']
                    || $existing->category !== $attributes['category'];

                if ($changed) {
                    $existing->update([
                        ...$attributes,
                        'version' => $existing->version + 1,
                        'revision' => $existing->revision + 1,
                    ]);
                    $stats['updated']++;
                } else {
                    $stats['unchanged']++;
                }
            }
        });

        return $stats;
    }
}
