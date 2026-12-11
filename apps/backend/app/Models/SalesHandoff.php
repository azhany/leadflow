<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $business_id
 * @property string $conversation_id
 * @property string $triggering_event_id
 * @property string $reason
 * @property string $summary
 * @property string $suggested_next_action
 * @property string $status
 * @property int|null $claimed_by_user_id
 * @property-read Conversation|null $conversation
 * @property-read User|null $claimedBy
 */
class SalesHandoff extends Model
{
    use HasUuids;

    protected $fillable = [
        'business_id',
        'conversation_id',
        'triggering_event_id',
        'reason',
        'summary',
        'suggested_next_action',
        'status',
        'claimed_by_user_id',
        'claimed_at',
        'closed_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'claimed_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function claimedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by_user_id');
    }
}
