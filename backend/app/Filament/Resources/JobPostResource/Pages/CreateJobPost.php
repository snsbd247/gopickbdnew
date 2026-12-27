<?php

namespace App\Filament\Resources\JobPostResource\Pages;

use App\Filament\Resources\JobPostResource;
use App\Services\Recruitment\Recruitment;
use Filament\Resources\Pages\CreateRecord;

class CreateJobPost extends CreateRecord
{
    protected static string $resource = JobPostResource::class;
    protected static bool $canCreateAnother = false;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['slug' => Recruitment::slug($data['title']), 'created_by' => auth()->id()];
    }

    protected function getRedirectUrl(): string
    {
        return JobPostResource::getUrl();
    }
}
