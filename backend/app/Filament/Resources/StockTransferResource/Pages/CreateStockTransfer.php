<?php

namespace App\Filament\Resources\StockTransferResource\Pages;

use App\Filament\Resources\StockTransferResource;
use App\Models\StockTransfer;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateStockTransfer extends CreateRecord
{
    protected static string $resource = StockTransferResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            $t = StockTransfer::create([
                'transfer_no' => StockTransfer::nextNumber(), 'from_warehouse_id' => $data['from_warehouse_id'],
                'to_warehouse_id' => $data['to_warehouse_id'], 'transfer_date' => $data['transfer_date'],
                'note' => $data['note'] ?? null, 'status' => 'draft', 'created_by' => auth()->id(),
            ]);
            StockTransferResource::syncItems($t, $data['lines'] ?? []);

            return $t;
        });
    }

    protected function getRedirectUrl(): string
    {
        return StockTransferResource::getUrl();
    }
}
