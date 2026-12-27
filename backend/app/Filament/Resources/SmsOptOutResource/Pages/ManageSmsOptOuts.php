<?php

namespace App\Filament\Resources\SmsOptOutResource\Pages;

use App\Filament\Resources\SmsOptOutResource;
use App\Filament\Support\NrListPage;
use App\Models\SmsOptOut;
use App\Services\Campaigns\Campaigns;
use App\Support\Phone;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSmsOptOuts extends ManageRecords
{
    use NrListPage;

    protected static string $resource = SmsOptOutResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Stopped numbers', 'subtitle' => 'They get no offer SMS. SMS about their own orders and dues still go.', 'icon' => 'heroicon-o-no-symbol', 'unit' => 'numbers', 'search' => 'Search number...'];
    }

    public function createAction(): CreateAction
    {
        return CreateAction::make()->modalHeading('Stop offer SMS to a number')->using(fn (array $data) => Campaigns::optOut(Phone::normalize($data['phone']), 'staff', $data['note'] ?? null, auth()->id()));
    }

    public function nrCards(): array
    {
        return [['From the link', SmsOptOut::where('source', 'link')->count(), 'red', 'heroicon-o-link', null], ['Added by staff', SmsOptOut::where('source', 'staff')->count(), 'blue', 'heroicon-o-user', null]];
    }

    public function nrSearchColumns(): array
    {
        return ['phone', 'note'];
    }
}
