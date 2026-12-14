<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CustomerSession extends Model
{
    use HasUuids;

    public const CHANNEL = 'simulated_web_chat';

    public $timestamps = false;

    protected $fillable = ['conversation_id', 'token_digest', 'expires_at'];

    protected $hidden = ['token_digest'];

    protected $casts = ['expires_at' => 'immutable_datetime'];
}
