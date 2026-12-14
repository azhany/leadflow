<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $body
 * @property string $direction
 * @property array<string, mixed>|null $metadata
 * @property int|null $chat_position
 */
class Message extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'conversation_id',
        'direction',
        'body',
        'channel',
        'source_event_id',
        'received_at',
        'metadata',
        'chat_position',
    ];

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'metadata' => 'array',
            'chat_position' => 'integer',
        ];
    }

    /** Caller must hold the conversation row lock through commit. */
    public static function nextChatPosition(string $conversationId): int
    {
        return (int) self::query()->where('conversation_id', $conversationId)->max('chat_position') + 1;
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
