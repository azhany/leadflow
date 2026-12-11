<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'actor',
        'conversation_id',
        'action',
        'before',
        'after',
        'metadata',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public static function record(string $actor, ?string $conversationId, string $action, ?array $before = null, ?array $after = null, ?array $metadata = null): self
    {
        return self::create([
            'actor' => $actor,
            'conversation_id' => $conversationId,
            'action' => $action,
            'before' => $before,
            'after' => $after,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }
}
