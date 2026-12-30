<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsPackagePurchase extends Model
{
    protected $guarded = [];

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'purchased_at' => 'datetime',
            'activated_at' => 'datetime',
            'expires_at' => 'datetime',
            'low_balance_notified_at' => 'datetime',
            'critical_balance_notified_at' => 'datetime',
            'empty_balance_notified_at' => 'datetime',
            'expiry_notified_at' => 'datetime',
            'metadata' => 'array',
            'confirmed_at' => 'datetime',
            'crowdesk_synced_at' => 'datetime',
        ];
    }

    public function activate(string $paymentId, string $method = 'payhere'): void
    {
        if ($this->payment_status === 'paid') {
            return;
        }

        $now = now();
        $this->forceFill([
            'remaining_sms' => $this->sms_count,
            'status' => 'active',
            'payment_status' => 'paid',
            'payment_id' => $paymentId,
            'payment_method' => $method,
            'purchased_at' => $now,
            'activated_at' => $now,
            'expires_at' => $this->validity_days ? $now->copy()->addDays($this->validity_days) : null,
        ])->save();
    }
}
