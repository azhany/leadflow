<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InboundEvent extends Model
{
    use HasUuids;

    protected $fillable = [
        'business_id',
        'provider_event_id',
        'provider_message_id',
        'conversation_id',
        'channel',
        'payload_hash',
        'status',
        'trace_id',
        'received_at',
        'processed_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
