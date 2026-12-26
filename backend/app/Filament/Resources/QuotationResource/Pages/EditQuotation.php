<?php

namespace App\Filament\Resources\QuotationResource\Pages;

use App\Filament\Resources\QuotationResource;
use App\Services\Quotation\Quotations;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class EditQuotation extends EditRecord
{
    protected static string $resource = QuotationResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['items'] = collect($data['items'] ?? [])->map(fn ($i) => ['item' => $i['product_id'].(! empty($i['variant_id']) ? '-'.$i['variant_id'] : ''), 'qty' => $i['qty']])->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(Quotations::class)->save($record, ['items' => QuotationResource::items($data['items'] ?? [])] + $data, auth()->user());
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            throw new Halt;
        }
    }

    protected function getRedirectUrl(): string
    {
        return QuotationResource::getUrl();
    }
}
