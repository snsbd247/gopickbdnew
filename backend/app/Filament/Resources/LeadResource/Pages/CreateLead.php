<?php

namespace App\Filament\Resources\LeadResource\Pages;

use App\Filament\Resources\LeadResource;
use App\Filament\Support\RunsService;
use App\Services\Crm\Crm;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateLead extends CreateRecord
{
    use RunsService;

    protected static string $resource = LeadResource::class;
    protected static bool $canCreateAnother = false;
    protected static ?string $title = 'New lead';

    protected function handleRecordCreation(array $data): Model
    {
        return $this->go('crm', 'create', fn () => app(Crm::class)->save(null, $data, auth()->user()));
    }

    protected function getRedirectUrl(): string
    {
        return LeadResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
