<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CrowDeskSetting extends Model
{
    protected $table = 'crowdesk_settings';

    protected $guarded = [];

    protected $hidden = ['api_token', 'purchase_token'];

    protected function casts(): array
    {
        return [
            'api_token' => 'encrypted',
            'purchase_token' => 'encrypted',
        ];
    }

    public static function current(): ?self
    {
        try {
            return Schema::hasTable('crowdesk_settings') ? static::first() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
