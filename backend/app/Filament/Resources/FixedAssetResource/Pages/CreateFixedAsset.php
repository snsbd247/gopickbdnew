<?php

namespace App\Filament\Resources\FixedAssetResource\Pages;

use App\Filament\Resources\FixedAssetResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateFixedAsset extends CreateRecord
{
    protected static string $resource = FixedAssetResource::class;
    protected static ?string $title = 'Add asset';

    protected function handleRecordCreation(array $data): Model
    {
        return FixedAssetResource::run(fn ($s) => $s->create($data, auth()->user()));
    }

    protected function getRedirectUrl(): string
    {
        return FixedAssetResource::getUrl();
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return $this->getRecord()->asset_no.' saved';
    }
}
