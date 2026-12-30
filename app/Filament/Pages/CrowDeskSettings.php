<?php

namespace App\Filament\Pages;

use App\Models\CrowDeskSetting;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class CrowDeskSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'CrowDesk SMS Settings';

    protected static ?string $navigationGroup = 'Company Settings';

    protected static ?int $navigationSort = 22;

    protected static string $view = 'filament.pages.crowdesk-settings';

    public ?array $data = [];

    public function mount(): void
    {
        $setting = CrowDeskSetting::current();
        $this->form->fill([
            'base_url' => $setting?->base_url ?? config('services.crowdesk.base_url'),
            'api_token' => null,
            'send_endpoint' => $setting?->send_endpoint ?? config('services.crowdesk.send_endpoint'),
            'sender_id' => $setting?->sender_id ?? config('services.crowdesk.sender_id'),
            'sms_driver' => $setting?->sms_driver ?? config('services.crowdesk.sms_driver'),
            'purchase_token' => null,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('base_url')->label('CrowDesk API URL')->url()->required(),
            TextInput::make('api_token')->label('SMS API client token')->password()->revealable()
                ->autocomplete('new-password')->helperText('Leave blank to keep the saved token or environment fallback.'),
            TextInput::make('send_endpoint')->label('SMS send endpoint')->required()->regex('/^\/[A-Za-z0-9\/_-]+$/'),
            TextInput::make('sender_id')->label('Sender ID')->required()
                ->helperText('Used for local logging. Live sends use the sender ID on the CrowDesk SMS API Client.'),
            Select::make('sms_driver')->label('SMS driver')->options([
                'crowdesk' => 'CrowDesk API',
                'log' => 'Local log',
            ])->required(),
            TextInput::make('purchase_token')->label('Purchase API token')->password()->revealable()
                ->autocomplete('new-password')->helperText('Leave blank to keep the saved token or environment fallback.'),
        ])->statePath('data');
    }

    public function save(): void
    {
        $data = $this->form->getState();
        foreach (['api_token', 'purchase_token'] as $secret) {
            if (blank($data[$secret] ?? null)) {
                unset($data[$secret]);
            }
        }
        CrowDeskSetting::updateOrCreate(['id' => 1], $data);
        \Illuminate\Support\Facades\Cache::forget('crowdesk.sms-packages');

        Notification::make()->title('CrowDesk SMS settings saved')->success()->send();
        $this->mount();
    }
}
