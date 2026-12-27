<?php

namespace App\Filament\Resources\RentalItemResource\Pages;

use App\Filament\Resources\RentalItemResource;
use App\Filament\Support\NrListPage;
use App\Models\RentalItem;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;

class ManageRentalItems extends ManageRecords
{
    use NrListPage;

    protected static string $resource = RentalItemResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Rental items', 'subtitle' => 'Things you give on rent. They are not in the product stock.', 'icon' => 'heroicon-o-cube', 'unit' => 'items', 'search' => 'Search name or code...'];
    }

    public function nrCards(): array
    {
        return [
            ['Can rent', RentalItem::where('is_active', true)->count(), 'green', 'heroicon-o-cube', 'active'],
            ['Pieces', (int) RentalItem::where('is_active', true)->sum('qty'), 'blue', 'heroicon-o-squares-2x2', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $q->where('is_active', true);
    }

    public function createAction(): CreateAction
    {
        return CreateAction::make()->modalHeading('Add item')->mutateFormDataUsing(fn (array $data) => $data + ['created_by' => auth()->id()]);
    }

    public function nrSearchColumns(): array
    {
        return ['name', 'code'];
    }
}
