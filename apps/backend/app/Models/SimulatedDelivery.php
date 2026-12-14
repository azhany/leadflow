<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SimulatedDelivery extends Model
{
    protected $primaryKey = 'outbound_message_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['outbound_message_id', 'committed_version', 'next_attempt_at'];

    protected $casts = [
        'next_attempt_at' => 'datetime',
        'delivered_at' => 'datetime',
        'committed_version' => 'integer',
        'attempts' => 'integer',
    ];

    /** @return BelongsTo<OutboundMessage, $this> */
    public function outboundMessage(): BelongsTo
    {
        return $this->belongsTo(OutboundMessage::class);
    }

    public static function queue(OutboundMessage $message, Conversation $conversation): void
    {
        if ($conversation->channel !== CustomerSession::CHANNEL) {
            return;
        }

        self::create([
            'outbound_message_id' => $message->getKey(),
            'committed_version' => $conversation->version,
            'next_attempt_at' => now(),
        ]);
    }
}
