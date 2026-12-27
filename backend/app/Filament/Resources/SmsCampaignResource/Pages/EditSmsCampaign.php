<?php

namespace App\Filament\Resources\SmsCampaignResource\Pages;

use App\Filament\Resources\SmsCampaignResource;
use Filament\Resources\Pages\EditRecord;

class EditSmsCampaign extends EditRecord
{
    protected static string $resource = SmsCampaignResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ['filters' => array_filter($data['filters'] ?? [], fn ($v) => filled($v))] + $data;
    }

    protected function beforeSave(): void
    {
        abort_unless(SmsCampaignResource::canEdit($this->record->fresh()), 403); // এর মধ্যে পাঠানো শুরু হয়ে গেলে
    }

    protected function getRedirectUrl(): string
    {
        return SmsCampaignResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
