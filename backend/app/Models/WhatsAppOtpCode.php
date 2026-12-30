<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppOtpCode extends Model
{
    protected $table = 'whatsapp_otp_codes';

    protected $fillable = [
        'phone_number',
        'channel',
        'code_hash',
        'poll_token_hash',
        'attempts',
        'expires_at',
        'consumed_at',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }
}
