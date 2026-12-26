<?php

namespace App\Filament\Resources\QuotationResource\Pages;

use App\Filament\Resources\QuotationResource;
use App\Services\Quotation\Quotations;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class CreateQuotation extends CreateRecord
{
    protected static string $resource = QuotationResource::class;
    protected static ?string $title = 'New quotation';
    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(Quotations::class)->save(null, ['items' => QuotationResource::items($data['items'] ?? [])] + $data, auth()->user());
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            throw new Halt;
        }
    }

    protected function getRedirectUrl(): string
    {
        return QuotationResource::getUrl();
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return $this->getRecord()->quote_no.' saved';
    }
}
