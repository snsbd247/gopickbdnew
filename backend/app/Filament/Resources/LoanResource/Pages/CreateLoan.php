<?php

namespace App\Filament\Resources\LoanResource\Pages;

use App\Filament\Resources\LoanResource;
use App\Filament\Support\RunsService;
use App\Services\Loans\Loans;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateLoan extends CreateRecord
{
    use RunsService;

    protected static string $resource = LoanResource::class;
    protected static bool $canCreateAnother = false;
    protected static ?string $title = 'New loan';

    protected function handleRecordCreation(array $data): Model
    {
        return $this->go('loans', 'create', fn () => app(Loans::class)->create($data, auth()->user()));
    }

    protected function getRedirectUrl(): string
    {
        return LoanResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
