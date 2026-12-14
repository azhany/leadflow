<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $business_id
 * @property string $faq_key
 * @property string $slug
 * @property string|null $category
 * @property string $language
 * @property string $question
 * @property string $approved_answer
 * @property string $status
 * @property bool $active
 * @property array{question: string, approved_answer: string, language: string, category: string|null}|null $draft
 * @property int $revision
 * @property int $version
 * @property Carbon|null $approved_at
 */
class FaqEntry extends Model
{
    use HasUuids;

    protected $fillable = [
        'business_id',
        'faq_key',
        'slug',
        'category',
        'language',
        'question',
        'approved_answer',
        'status',
        'active',
        'version',
        'approved_at',
        'draft',
        'revision',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'draft' => 'array',
            'revision' => 'integer',
            'version' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function scopeActiveApproved(Builder $query, string $businessId, ?string $language = null): Builder
    {
        $query = $query
            ->where('business_id', $businessId)
            ->where('status', 'approved')
            ->where('active', true);

        if ($language !== null) {
            $query->where('language', $language);
        }

        return $query;
    }
}
