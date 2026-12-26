<?php

namespace App\Filament\Resources\EmployeeResource\Pages;

use App\Filament\Resources\EmployeeResource;
use Filament\Resources\Pages\EditRecord;

class EditEmployee extends EditRecord
{
    protected static string $resource = EmployeeResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    /** কারণ আর তারিখ কলাম নয় — ইতিহাসে যায় (Employee::booted) */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->record->salaryReason = $data['salary_reason'] ?? null;
        $this->record->salaryFrom = $data['salary_from'] ?? null;
        unset($data['salary_reason'], $data['salary_from']);

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return EmployeeResource::getUrl();
    }
}
