<?php

namespace App\Services;

use App\Models\SmsPackagePurchase;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;

class SmsPurchaseDelivery
{
    public function deliver(SmsPackagePurchase $purchase): void
    {
        DB::transaction(function () use ($purchase) {
            $purchase = SmsPackagePurchase::lockForUpdate()->findOrFail($purchase->id);
            if ($purchase->payment_status !== 'paid') {
                return;
            }
            if (! $purchase->confirmed_at && $purchase->user) {
                Notification::make()->title('SMS package purchase confirmed')->success()
                    ->body("Order {$purchase->order_id}: {$purchase->package_name}, {$purchase->sms_count} SMS credits activated. Paid {$purchase->currency} {$purchase->price}. Payment reference: {$purchase->payment_id}.")
                    ->sendToDatabase($purchase->user);
                $purchase->update(['confirmed_at' => now()]);
            }
        });
        $purchase->refresh();
        if ($purchase->payment_status !== 'paid' || $purchase->crowdesk_synced_at || $purchase->payment_method === 'payhere-simulate') {
            return;
        }
        app(CrowDeskClient::class)->recordPurchase($purchase);
        $purchase->update(['crowdesk_synced_at' => now()]);
    }
}
