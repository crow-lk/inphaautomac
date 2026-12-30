<?php

namespace App\Filament\Pages;

use App\Models\SmsPackagePurchase;
use App\Services\CrowDeskClient;
use Filament\Pages\Page;
use Throwable;

class SmsPackages extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationLabel = 'SMS Packages';

    protected static ?string $navigationGroup = 'Company Settings';

    protected static string $view = 'filament.pages.sms-packages';

    public function getViewData(): array
    {
        try {
            app(\App\Services\SmsManualPurchaseSync::class)->sync();
        } catch (Throwable $exception) {
            report($exception);
        }

        SmsPackagePurchase::where('payment_status', 'pending')->orderBy('id')->limit(20)
            ->get()->each(function (SmsPackagePurchase $purchase): void {
                try {
                    app(\App\Services\SmsPurchaseConfirmation::class)->refresh($purchase);
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
        try {
            $packages = app(CrowDeskClient::class)->packages();
            $catalogError = null;
        } catch (Throwable $exception) {
            report($exception);
            $packages = [];
            $catalogError = 'SMS packages could not be loaded from CrowDesk. Please try again.';
        }

        return [
            'packages' => $packages,
            'catalogError' => $catalogError,
            'purchases' => SmsPackagePurchase::where('payment_status', '!=', 'initiated')->latest()->limit(20)->get(),
            'attempts' => SmsPackagePurchase::where('payment_status', 'initiated')->where('user_id', auth()->id())->latest()->limit(10)->get(),
            'remaining' => SmsPackagePurchase::where('status', 'active')->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->sum('remaining_sms'),
            'paymentMode' => app(\App\Services\PayHereService::class)->mode(),
        ];
    }
}
