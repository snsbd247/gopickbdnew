<?php

namespace App\Filament\Resources\FixedAssetResource\Pages;

use App\Filament\Resources\FixedAssetResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditFixedAsset extends EditRecord
{
    protected static string $resource = FixedAssetResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return FixedAssetResource::run(fn ($s) => $s->update($record, $data));
    }

    protected function getRedirectUrl(): string
    {
        return FixedAssetResource::getUrl();
    }
}
