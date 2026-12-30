<?php

use App\Models\SmsPackagePurchase;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();


Schedule::call(function (): void {
    try {
        app(\App\Services\SmsManualPurchaseSync::class)->sync();
    } catch (\Throwable $exception) {
        report($exception);
    }
})->everyMinute()->name('sms-manual-purchases')->withoutOverlapping();

Schedule::call(function () {
    SmsPackagePurchase::where('status', 'active')->whereNotNull('expires_at')->where('expires_at', '<=', now())->update(['status' => 'expired']);

    SmsPackagePurchase::whereIn('status', ['active', 'exhausted'])->get()->each(function (SmsPackagePurchase $purchase) {
        $percentage = $purchase->sms_count ? ($purchase->remaining_sms / $purchase->sms_count) * 100 : 0;
        $notification = null;
        $column = null;

        if ($purchase->remaining_sms === 0 && ! $purchase->empty_balance_notified_at) {
            [$notification, $column] = ['Your SMS balance is empty. Buy a package to continue sending messages.', 'empty_balance_notified_at'];
        } elseif ($percentage <= 10 && ! $purchase->critical_balance_notified_at) {
            [$notification, $column] = ["Only {$purchase->remaining_sms} SMS credits remain.", 'critical_balance_notified_at'];
        } elseif ($percentage <= 20 && ! $purchase->low_balance_notified_at) {
            [$notification, $column] = ["Your SMS package has {$purchase->remaining_sms} credits remaining.", 'low_balance_notified_at'];
        } elseif ($purchase->expires_at && $purchase->expires_at->isBetween(now(), now()->addDays(7)) && ! $purchase->expiry_notified_at) {
            [$notification, $column] = ["Your SMS package expires on {$purchase->expires_at->format('Y-m-d')}.", 'expiry_notified_at'];
        }

        if ($notification) {
            Notification::make()->title('Renew your SMS package')->body($notification)->warning()->sendToDatabase(User::all());
            $purchase->update([$column => now()]);
        }
    });
})->hourly()->name('sms-package-renewal-alerts')->withoutOverlapping();

Schedule::call(function () {
    SmsPackagePurchase::where('payment_status', 'paid')
        ->where(fn ($query) => $query->whereNull('confirmed_at')
            ->orWhere(fn ($query) => $query->whereNull('crowdesk_synced_at')->where('payment_method', '!=', 'payhere-simulate')))
        ->eachById(function (SmsPackagePurchase $purchase) {
            try {
                app(\App\Services\SmsPurchaseDelivery::class)->deliver($purchase);
            } catch (\Throwable $exception) {
                report($exception);
            }
        });
})->everyFiveMinutes()->name('sms-purchase-delivery')->withoutOverlapping();

Schedule::call(function (): void {
    SmsPackagePurchase::where('payment_status', 'pending')->orderBy('id')->limit(100)
        ->get()->each(function (SmsPackagePurchase $purchase): void {
            try {
                app(\App\Services\SmsPurchaseConfirmation::class)->refresh($purchase);
            } catch (\Throwable $exception) {
                report($exception);
            }
        });
})->everyMinute()->name('sms-purchase-confirmations')->withoutOverlapping();
