<?php

namespace App\Filament\Resources\FixedAssetResource\Pages;

use App\Filament\Resources\FixedAssetResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\FixedAsset;
use App\Models\FixedAssetDepreciation;
use App\Services\Accounting\FixedAssets;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListFixedAssets extends ListRecords
{
    use NrListPage;

    protected static string $resource = FixedAssetResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Fixed assets', 'subtitle' => 'What the business owns, what it is worth now, and its monthly depreciation', 'icon' => 'heroicon-o-building-library',
            'unit' => 'assets', 'search' => 'Search name, number or serial...'];
    }

    public function nrButtons(): array
    {
        return array_values(array_filter([
            ['label' => 'Asset register', 'icon' => 'heroicon-o-printer', 'url' => route('admin.assets.register')],
            Permissions::can('fixed_assets', 'edit') ? ['label' => 'Run depreciation', 'icon' => 'heroicon-o-calculator', 'action' => 'depreciate'] : null,
            FixedAssetResource::canCreate() ? ['label' => 'Add asset', 'icon' => 'heroicon-o-plus', 'url' => FixedAssetResource::getUrl('create'), 'solid' => true] : null,
        ]));
    }

    public function depreciateAction(): Action
    {
        $month = today()->startOfMonth()->subMonth();

        return Action::make('depreciate')->requiresConfirmation()->modalHeading('Run depreciation')->modalIcon('heroicon-o-calculator')->visible(fn () => Permissions::can('fixed_assets', 'edit'))
            ->modalDescription('This happens by itself on the 1st of every month. Run it now if a month was missed — everything up to '.$month->format('F Y').' is posted, never twice.')
            ->action(function (FixedAssets $svc) {
                $n = $svc->runDue();
                Notification::make()->title($n ? $n.' '.($n === 1 ? 'entry' : 'entries').' posted' : 'Nothing to post — all months are done')->success()->send();
            });
    }

    public function nrCards(): array
    {
        $on = FixedAsset::where('status', FixedAsset::ACTIVE);
        $month = today()->startOfMonth()->subMonth();
        $due = (float) FixedAsset::where('bought_with', FixedAsset::SUPPLIER)->sum(\DB::raw('cost - supplier_paid'));

        return [
            ['In use', (clone $on)->count(), 'green', 'heroicon-o-check-circle', FixedAsset::ACTIVE],
            ['Book value', Ui::money((float) (clone $on)->sum(\DB::raw('cost - accumulated'))), 'blue', 'heroicon-o-building-library', null],
            ['Cost in '.$month->format('M'), Ui::money((float) FixedAssetDepreciation::whereDate('month', $month)->whereIn('fixed_asset_id', FixedAsset::select('id'))->sum('amount')), 'pink', 'heroicon-o-arrow-trending-down', null],
            ['Supplier due', Ui::money($due), 'red', 'heroicon-o-banknotes', 'due'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $card === 'due' ? $q->where('bought_with', FixedAsset::SUPPLIER)->whereRaw('cost - supplier_paid > 0.009') : $q->where('status', $card);
    }

    public function nrFilters(): array
    {
        return ['category' => ['All types', FixedAsset::CATEGORIES], 'state' => ['In use and sold', array_map(fn ($s) => $s[0], FixedAsset::STATES)]];
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->with('employee:id,name')->when($this->fv('category'), fn ($w, $v) => $w->where('category', $v))->when($this->fv('state'), fn ($w, $v) => $w->where('status', $v));
    }

    public function nrSearchColumns(): array
    {
        return ['name', 'asset_no', 'serial'];
    }
}
