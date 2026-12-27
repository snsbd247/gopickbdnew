<?php

namespace App\Filament\Resources\OwnerMoveResource\Pages;

use App\Filament\Resources\OwnerMoveResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\RunsService;
use App\Filament\Support\Ui;
use App\Models\OwnerMove;
use App\Services\Loans\Loans;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;

class ManageOwnerMoves extends ManageRecords
{
    use NrListPage, RunsService;

    protected static string $resource = OwnerMoveResource::class;

    public function nrMeta(): array
    {
        return ['title' => "Owners' money", 'subtitle' => 'What owners and partners put in and took out', 'icon' => 'heroicon-o-user-circle', 'unit' => 'entries', 'search' => 'Search name or note...'];
    }

    public function nrCards(): array
    {
        [$in, $out] = [(float) OwnerMove::where('kind', 'in')->sum('amount'), (float) OwnerMove::where('kind', 'out')->sum('amount')];

        return [
            ['Put in', Ui::money($in), 'green', 'heroicon-o-arrow-down-tray', 'in'],
            ['Taken out', Ui::money($out), 'red', 'heroicon-o-arrow-up-tray', 'out'],
            ['Still in business', Ui::money($in - $out), 'pink', 'heroicon-o-banknotes', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $q->where('kind', $card);
    }

    public function nrFilters(): array
    {
        return ['name' => ['Everyone', OwnerMove::distinct()->orderBy('name')->pluck('name', 'name')->all()]];
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->with('account')->when($this->fv('name'), fn ($w, $v) => $w->where('name', $v));
    }

    public function createAction(): CreateAction
    {
        return CreateAction::make()->modalHeading("Owner's money")->createAnother(false)->using(fn (array $data) => $this->go('loans', 'create', fn () => app(Loans::class)->ownerMove($data, auth()->user())));
    }

    public function nrSearchColumns(): array
    {
        return ['name', 'note'];
    }
}
