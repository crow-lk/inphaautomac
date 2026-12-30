<?php

namespace App\Services;

use App\Models\SmsPackagePurchase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SmsManualPurchaseSync
{
    public function sync(): void
    {
        foreach (app(CrowDeskClient::class)->manualPurchases() as $item) {
            if (! is_array($item) || ! str_starts_with((string) ($item['order_id'] ?? ''), 'MANUAL-SMS-')
                || ! filled($item['payment_id'] ?? null) || (int) ($item['sms_count'] ?? 0) < 1
                || (int) ($item['package_id'] ?? 0) < 1 || ! filled($item['purchased_at'] ?? null)) {
                throw new RuntimeException('CrowDesk returned an invalid manual SMS purchase.');
            }
            DB::transaction(function () use ($item): void {
                if (SmsPackagePurchase::where('order_id', $item['order_id'])->exists()) {
                    return;
                }
                if (SmsPackagePurchase::where('payment_id', $item['payment_id'])->exists()) {
                    throw new RuntimeException('SMS payment reference is already used.');
                }
                $purchasedAt = \Illuminate\Support\Carbon::parse($item['purchased_at']);
                SmsPackagePurchase::create([
                    'order_id' => $item['order_id'],
                    'provider_package_id' => $item['package_id'],
                    'package_name' => $item['package_name'],
                    'sms_count' => $item['sms_count'],
                    'remaining_sms' => $item['sms_count'],
                    'price' => $item['amount'],
                    'currency' => $item['currency'],
                    'validity_days' => $item['validity_days'] ?? null,
                    'status' => 'active',
                    'payment_status' => 'paid',
                    'payment_method' => 'manual',
                    'payment_id' => $item['payment_id'],
                    'purchased_at' => $purchasedAt,
                    'activated_at' => $purchasedAt,
                    'expires_at' => filled($item['validity_days'] ?? null) ? $purchasedAt->copy()->addDays($item['validity_days']) : null,
                    'metadata' => ['payment_mode' => 'manual', 'buyer' => ['first_name' => 'CrowDesk']],
                    'crowdesk_synced_at' => now(),
                ]);
            });
        }
    }
}
