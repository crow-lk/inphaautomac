<?php

namespace App\Services;

use App\Models\SmsPackagePurchase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SmsPurchaseConfirmation
{
    public function refresh(SmsPackagePurchase $purchase): void
    {
        $purchase->refresh();
        if ($purchase->payment_status !== 'pending'
            || ($purchase->metadata['payment_mode'] ?? null) !== 'link') {
            return;
        }

        $data = app(CrowDeskClient::class)->purchaseConfirmation($purchase);
        if (($data['status'] ?? null) === 'cancelled') {
            SmsPackagePurchase::whereKey($purchase->id)->where('payment_status', 'pending')
                ->update(['payment_status' => 'cancelled']);

            return;
        }
        if (($data['status'] ?? null) !== 'paid') {
            return;
        }
        $paymentId = (string) ($data['payment_id'] ?? '');
        if ($paymentId === ''
            || (int) ($data['package_id'] ?? 0) !== $purchase->provider_package_id
            || (int) ($data['sms_count'] ?? 0) !== $purchase->sms_count
            || (string) ($data['currency'] ?? '') !== $purchase->currency
            || (int) round((float) ($data['amount'] ?? -1) * 100) !== (int) round((float) $purchase->price * 100)) {
            throw new RuntimeException('CrowDesk confirmation does not match the pending SMS purchase.');
        }

        DB::transaction(function () use ($purchase, $paymentId): void {
            $locked = SmsPackagePurchase::lockForUpdate()->findOrFail($purchase->id);
            if ($locked->payment_status !== 'pending') {
                return;
            }
            if (SmsPackagePurchase::where('payment_id', $paymentId)->exists()) {
                throw new RuntimeException('SMS payment ID is already used.');
            }
            $locked->activate($paymentId, 'payhere-link');
            $locked->update(['crowdesk_synced_at' => now()]);
        });

        app(SmsPurchaseDelivery::class)->deliver($purchase);
    }
}
