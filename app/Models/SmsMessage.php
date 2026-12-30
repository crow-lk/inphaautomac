<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsMessage extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'allocations' => 'array',
            'provider_response' => 'array',
            'sent_at' => 'datetime',
        ];
    }
}
