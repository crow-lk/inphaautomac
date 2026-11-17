<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditInvoice extends EditRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        // Older invoices have no invoice date; fall back to when they were created.
        if (blank($data['invoice_date'] ?? null)) {
            $data['invoice_date'] = $this->record->created_at?->toDateString();
        }

        return $data;
    }

    protected function beforeValidate(): void
    {
        InvoiceResource::validateConfirmedDiscount($this->form->getRawState(), $this->form->getStatePath());
        InvoiceResource::validateConfirmedItems($this->form->getRawState()['items'] ?? [], $this->form->getStatePath());
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
