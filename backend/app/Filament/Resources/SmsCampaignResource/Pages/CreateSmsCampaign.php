<?php

namespace App\Filament\Resources\SmsCampaignResource\Pages;

use App\Filament\Resources\SmsCampaignResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSmsCampaign extends CreateRecord
{
    protected static string $resource = SmsCampaignResource::class;
    protected static bool $canCreateAnother = false;
    protected static ?string $title = 'New SMS campaign';

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ['created_by' => auth()->id(), 'filters' => array_filter($data['filters'] ?? [], fn ($v) => filled($v))] + $data;
    }

    protected function getCreateFormAction(): \Filament\Actions\Action
    {
        return parent::getCreateFormAction()->label('Save and check'); // পাঠানো পরের পাতায়
    }

    protected function getRedirectUrl(): string
    {
        return SmsCampaignResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
