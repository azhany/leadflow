<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\FaqEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class FaqEditorialService
{
    /** @return Builder<FaqEntry> */
    public static function entries(): Builder
    {
        return FaqEntry::query()->where('business_id', ConversationService::DEFAULT_BUSINESS_ID);
    }

    public function saveDraft(string $id, int $revision, array $draft, User $user): FaqEntry
    {
        return DB::transaction(function () use ($id, $revision, $draft, $user) {
            $id = strtolower($id);
            if ($revision === 0) {
                $entry = self::entries()->firstOrCreate(['faq_key' => 'admin-'.$id], [
                    'business_id' => ConversationService::DEFAULT_BUSINESS_ID,
                    'slug' => 'faq-'.$id,
                    ...$draft,
                    'draft' => $draft,
                ]);
                // The caller chooses the UUID so a retry cannot create another FAQ.
                if ($entry->wasRecentlyCreated) {
                    return $this->audit($entry->refresh(), $user, 'draft_saved');
                }
                abort_unless($entry->draft === $draft && $entry->status === 'draft', 409, 'FAQ already exists.');

                return $entry;
            }

            $entry = $this->lock($id, $revision);
            $entry->update(['draft' => $draft, 'revision' => $entry->revision + 1]);

            return $this->audit($entry, $user, 'draft_saved');
        }, 3);
    }

    public function publish(string $id, int $revision, User $user): FaqEntry
    {
        return DB::transaction(function () use ($id, $revision, $user) {
            $entry = $this->lock($id, $revision);
            abort_if($entry->draft === null, 409, 'Save a draft before publishing.');
            $entry->update([
                ...$entry->draft,
                'draft' => null,
                'status' => 'approved',
                'active' => true,
                'version' => $entry->version + 1,
                'revision' => $entry->revision + 1,
                'approved_at' => now(),
            ]);

            return $this->audit($entry, $user, 'published');
        }, 3);
    }

    public function withdraw(string $id, int $revision, User $user): FaqEntry
    {
        return DB::transaction(function () use ($id, $revision, $user) {
            $entry = $this->lock($id, $revision);
            abort_unless($entry->active && $entry->status === 'approved', 409, 'FAQ is already unavailable.');
            $entry->update([
                'status' => 'revoked', 'active' => false,
                'version' => $entry->version + 1, 'revision' => $entry->revision + 1,
            ]);

            return $this->audit($entry, $user, 'withdrawn');
        }, 3);
    }

    private function lock(string $id, int $revision): FaqEntry
    {
        $entry = self::entries()->lockForUpdate()->findOrFail($id);
        abort_unless($entry->revision === $revision, 409, 'FAQ changed. Reload and review it.');

        return $entry;
    }

    private function audit(FaqEntry $entry, User $user, string $action): FaqEntry
    {
        AuditEvent::record('admin:'.$user->getKey(), null, 'faq.'.$action, null, [
            'faq_id' => $entry->getKey(), 'version' => $entry->version, 'revision' => $entry->revision,
        ]);

        return $entry;
    }
}
