<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HubOutboxEvent extends Model
{
    protected $table = 'hub_outbox_events';

    protected $primaryKey = 'event_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['event_id', 'event_type', 'occurred_at', 'payload', 'status', 'attempts', 'last_error', 'next_attempt_at', 'dedupe_key'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'occurred_at' => 'datetime', 'next_attempt_at' => 'datetime'];
    }
}
