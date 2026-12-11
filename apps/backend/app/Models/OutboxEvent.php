<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $aggregate_type
 * @property string $aggregate_id
 * @property string $event_type
 * @property string $schema_version
 * @property array $payload
 * @property string $status
 * @property int $attempts
 */
class OutboxEvent extends Model
{
    use HasUuids;

    protected $fillable = [
        'aggregate_type',
        'aggregate_id',
        'event_type',
        'schema_version',
        'payload',
        'status',
        'attempts',
        'next_attempt_at',
        'published_at',
        'claimed_by',
        'claimed_at',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'next_attempt_at' => 'datetime',
            'published_at' => 'datetime',
            'claimed_at' => 'datetime',
        ];
    }
}
