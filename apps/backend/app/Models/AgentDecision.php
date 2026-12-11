<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $business_id
 * @property string $inbound_event_id
 * @property string $outcome
 * @property int|null $latency_ms
 * @property array<string, mixed>|null $usage
 */
class AgentDecision extends Model
{
    use HasUuids;

    protected $fillable = [
        'business_id',
        'inbound_event_id',
        'model',
        'requested_model',
        'returned_model',
        'request_id',
        'provider',
        'schema_version',
        'prompt_version',
        'policy_version',
        'outcome',
        'reason',
        'faq_key',
        'score',
        'attempt',
        'observed_conversation_version',
        'latency_ms',
        'answers',
        'usage',
    ];

    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'usage' => 'array',
            'score' => 'float',
            'latency_ms' => 'integer',
        ];
    }

    public function inboundEvent(): BelongsTo
    {
        return $this->belongsTo(InboundEvent::class);
    }
}
