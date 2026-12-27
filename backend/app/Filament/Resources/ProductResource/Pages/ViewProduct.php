<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\RelationManagers;
use App\Models\Product;
use App\Services\Product\ProductHistory;
use Filament\Actions;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

/**
 * প্রোডাক্টের ডিটেইলস পেজ (মালিকের অনুরোধ 2026-12-21, v1.35.0):
 * ওপরে ছবি/দাম/স্টক আর সারাংশের কার্ড, নিচে ট্যাবে Sales history, Purchase history, Stock movement।
 * সিরিয়াল-ট্র্যাক করা প্রোডাক্টে প্রথম ট্যাব Serial numbers: কোন কোন পিস স্টকে আছে (v1.35.1)।
 */
class ViewProduct extends ViewRecord
{
    protected static string $resource = ProductResource::class;

    public function getTitle(): string
    {
        return $this->record->getTranslation('name', 'en');
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make()->icon('heroicon-o-pencil'),
            Actions\Action::make('shelf')->label('Set shelf')->icon('heroicon-o-map-pin')->color('gray')
                ->visible(fn () => \App\Services\Inventory\Locations::on() && \App\Support\Permissions::can('locations', 'edit'))
                ->form(fn () => \App\Filament\Support\ProductShelfForm::fields($this->record))
                ->action(function (array $data) {
                    \App\Filament\Support\ProductShelfForm::save($this->record, $data);
                    \Filament\Notifications\Notification::make()->title('Shelf saved')->success()->send();
                }),
            Actions\Action::make('site')->label('View on site')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn () => url('/product/'.$this->record->slug))->openUrlInNewTab()
                ->visible(fn () => $this->record->status === Product::STATUS_ACTIVE),
        ];
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\ViewEntry::make('summary')->hiddenLabel()->columnSpanFull()
                ->view('filament.products.summary')
                ->viewData(['p' => $this->record->loadMissing(['mainImage', 'category', 'brand', 'variants']), 'x' => app(ProductHistory::class)->summary($this->record),
                    'showCost' => \App\Support\Permissions::can('purchases')]),
        ]);
    }

    /** ট্যাবগুলো শুধু এই পেজে (Edit পেজে নয়) */
    public function getRelationManagers(): array
    {
        return [
            RelationManagers\SerialsRelationManager::class,
            RelationManagers\SalesRelationManager::class,
            RelationManagers\PurchasesRelationManager::class,
            RelationManagers\StockMovementsRelationManager::class,
        ];
    }
}
