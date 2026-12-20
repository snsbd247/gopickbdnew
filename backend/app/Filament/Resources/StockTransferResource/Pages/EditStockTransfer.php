<?php

namespace App\Filament\Resources\StockTransferResource\Pages;

use App\Filament\Resources\StockTransferResource;
use App\Filament\Support\StockItemSelect;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditStockTransfer extends EditRecord
{
    protected static string $resource = StockTransferResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        abort_unless($this->record->status === 'draft', 403, 'Only draft transfers can be edited.');
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['lines'] = $this->record->items->map(fn ($i) => ['item' => StockItemSelect::value($i->product_id, $i->product_variant_id), 'qty' => $i->qty, 'serials' => $i->serials])->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data) {
            $record->update(collect($data)->only(['from_warehouse_id', 'to_warehouse_id', 'transfer_date', 'note'])->all());
            StockTransferResource::syncItems($record, $data['lines'] ?? []);

            return $record;
        });
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getRedirectUrl(): string
    {
        return StockTransferResource::getUrl();
    }
}
