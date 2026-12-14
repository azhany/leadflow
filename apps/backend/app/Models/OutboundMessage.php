<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $business_id
 * @property string $conversation_id
 * @property string $source_event_id
 * @property string $idempotency_key
 * @property string $type
 * @property string $body
 * @property string $status
 * @property array<string, mixed>|null $metadata
 * @property string|null $faq_entry_id
 */
class OutboundMessage extends Model
{
    use HasUuids;

    protected $fillable = [
        'business_id',
        'conversation_id',
        'source_event_id',
        'idempotency_key',
        'type',
        'body',
        'status',
        'faq_entry_id',
        'provider_message_id',
        'metadata',
    ];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
