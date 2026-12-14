<?php

namespace App\Models;

use App\Enums\ConversationOwner;
use App\Enums\ConversationStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $business_id
 * @property string $customer_ref
 * @property string $channel
 * @property ConversationStatus $status
 * @property ConversationOwner $owner
 * @property int $version
 */
class Conversation extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'business_id',
        'customer_ref',
        'channel',
        'status',
        'owner',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'status' => ConversationStatus::class,
            'owner' => ConversationOwner::class,
            'version' => 'integer',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('received_at')->orderBy('created_at')->orderBy('id');
    }

    public function handoffs(): HasMany
    {
        return $this->hasMany(SalesHandoff::class);
    }

    public function canBotAct(): bool
    {
        return $this->status === ConversationStatus::Open && $this->owner === ConversationOwner::Bot;
    }
}
