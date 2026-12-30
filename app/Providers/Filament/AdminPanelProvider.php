<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\CrowDeskSettings;
use App\Filament\Pages\SmsPackages;
use App\Filament\Widgets\SmsBalanceWidget;
use App\Models\SmsPackagePurchase;
use App\Filament\Resources\InvoiceResource\Widgets\TodayInvIncomeWidget;
use App\Filament\Resources\BatteryPackResource\Widgets\BatteryPacksOverview;
use App\Filament\Resources\ModuleResource\Widgets\ModulesOverview;
use App\Models\BatteryPack;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Auth;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use PhpParser\Node\Expr\AssignOp\Mod;
use Solutionforest\FilamentScaffold\FilamentScaffoldPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandLogo(asset('images/logo1.png'))
            ->darkModeBrandLogo(asset('images/logo3.png'))
            ->brandLogoHeight(fn() => Auth::check() ? '60px' : '90px')
            ->favicon(asset('images/logof.png'))
            ->renderHook(PanelsRenderHook::TOPBAR_BEFORE, function (): string {
                if (! Schema::hasTable('sms_package_purchases')) {
                    return '';
                }
                $hasCredits = SmsPackagePurchase::where('status', 'active')->where('remaining_sms', '>', 0)
                    ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists();
                return $hasCredits ? '' : view('filament.sms-zero-balance-banner', ['packagesUrl' => SmsPackages::getUrl()])->render();
            })
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->maxContentWidth('Full')
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                // Widgets\FilamentInfoWidget::class,
                TodayInvIncomeWidget::class,
                BatteryPacksOverview::class,
                ModulesOverview::class,
                SmsBalanceWidget::class,

            ])

            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->plugin(FilamentScaffoldPlugin::make());
    }
}
