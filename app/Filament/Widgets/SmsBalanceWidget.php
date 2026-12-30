<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\SmsPackages;
use App\Models\SmsMessage;
use App\Models\SmsPackagePurchase;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SmsBalanceWidget extends BaseWidget
{
    protected function getStats(): array
    {
        $active = SmsPackagePurchase::where('status', 'active')->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
        $remaining = (clone $active)->sum('remaining_sms');
        $total = (clone $active)->sum('sms_count');
        $percentage = $total ? (int) round($remaining / $total * 100) : 0;

        return [
            Stat::make('SMS remaining', number_format($remaining))->description($total ? "$percentage% of active packages" : 'SMS disabled — activate a package')->color($percentage <= 10 ? 'danger' : ($percentage <= 20 ? 'warning' : 'success'))->url(SmsPackages::getUrl()),
            Stat::make('SMS sent', number_format(SmsMessage::where('status', 'sent')->sum('segment_count')))->color('primary'),
            Stat::make('Failed SMS', number_format(SmsMessage::where('status', 'failed')->count()))->color('danger'),
        ];
    }
}
