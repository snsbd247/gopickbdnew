<?php

namespace App\Filament\Resources\VendorResource\Pages;

use App\Filament\Resources\VendorResource;
use App\Models\Vendor;
use App\Services\Marketplace\VendorService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditVendor extends EditRecord
{
    protected static string $resource = VendorResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Vendor $record */
        $status = $data['status'] ?? $record->status;
        unset($data['status'], $data['email'], $data['password']);
        $record->update($data);
        if ($status !== $record->status) {
            app(VendorService::class)->setStatus($record, $status, null, auth()->user());
        }

        return $record->fresh();
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('statement')->label('Statement')->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('marketplace.statement', ['vendor' => $this->record->id]), shouldOpenInNewTab: true),
        ];
    }
}
