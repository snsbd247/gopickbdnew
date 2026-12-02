<?php

namespace App\Filament\Resources\StockCountResource\Pages;

use App\Filament\Resources\StockCountResource;
use App\Filament\Support\NrListPage;
use App\Models\StockCount;
use App\Services\Inventory\StockService;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;

class ManageStockCounts extends ManageRecords
{
    use NrListPage;

    protected static string $resource = StockCountResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Stock counts', 'subtitle' => 'Count what is on the shelf — the difference is adjusted (and booked) when you complete', 'icon' => 'heroicon-o-clipboard-document-check', 'unit' => 'counts', 'search' => 'Search count no...'];
    }

    public function nrButtons(): array
    {
        return [['label' => 'New count', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true]];
    }

    public function createAction(): Actions\CreateAction
    {
        return Actions\CreateAction::make()->label('Start count')
            ->mutateFormDataUsing(fn (array $data) => $data + ['count_no' => StockCount::nextNumber(), 'status' => 'draft', 'created_by' => auth()->id()])
            ->after(fn (StockCount $record) => app(StockService::class)->loadCountItems($record))
            ->successRedirectUrl(fn (StockCount $record) => StockCountResource::getUrl('sheet', ['record' => $record]));
    }

    public function nrCards(): array
    {
        return [
            ['All counts', StockCount::count(), 'pink', 'heroicon-o-clipboard-document-check', null],
            ['Counting now', StockCount::where('status', 'draft')->count(), 'amber', 'heroicon-o-pencil-square', 'draft'],
            ['Completed', StockCount::where('status', 'completed')->count(), 'green', 'heroicon-o-check-circle', 'completed'],
            ['Last count', StockCount::where('status', 'completed')->latest('completed_at')->first()?->completed_at?->diffForHumans() ?? '—', 'blue', 'heroicon-o-clock', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $q->where('status', $card);
    }

    public function nrSearchColumns(): array
    {
        return ['count_no'];
    }
}
