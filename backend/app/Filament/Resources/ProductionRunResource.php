<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductionRunResource\Pages;
use App\Filament\Support\Ui;
use App\Models\ProductionRun;
use App\Services\Production\Production;
use App\Support\Permissions;
use App\Support\Qty;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/** Production / BOM (মডিউল production): কী বানানো হলো, কত খরচ */
class ProductionRunResource extends Resource
{
    protected static ?string $model = ProductionRun::class;
    protected static ?string $navigationIcon = 'heroicon-o-wrench-screwdriver';
    protected static ?string $navigationLabel = 'Production';
    protected static ?string $modelLabel = 'production';
    protected static ?string $slug = 'production';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Production::on() && Permissions::canOpen(static::class);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['product', 'variant', 'warehouse']))
            ->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->columns([
                Tables\Columns\TextColumn::make('no')->label('No.')->weight('bold')->searchable()
                    ->description(fn (ProductionRun $r) => $r->made_on?->format('M j, Y')),
                Tables\Columns\TextColumn::make('product_id')->label('Made')
                    ->formatStateUsing(fn ($state, ProductionRun $r) => $r->productLabel())
                    ->description(fn (ProductionRun $r) => $r->worker ? 'By '.$r->worker : null),
                Tables\Columns\TextColumn::make('qty')->label('Qty')->alignCenter()
                    ->formatStateUsing(fn ($state, ProductionRun $r) => Qty::fmt($state).' '.($r->product?->unit ?? '')),
                Tables\Columns\TextColumn::make('material_cost')->label('Materials')->formatStateUsing(fn ($state) => Ui::money((float) $state)),
                Tables\Columns\TextColumn::make('labour_cost')->label('Wages + other')
                    ->state(fn (ProductionRun $r) => (float) $r->labour_cost + (float) $r->other_cost)
                    ->formatStateUsing(fn ($state) => $state > 0 ? Ui::money((float) $state) : '—')
                    ->description(fn (ProductionRun $r) => $r->paid_from ? ProductionRun::PAID_FROM[$r->paid_from] ?? $r->paid_from : null),
                Tables\Columns\TextColumn::make('unit_cost')->label('Cost each')->weight('bold')->formatStateUsing(fn ($state) => Ui::money((float) $state))
                    ->description(fn (ProductionRun $r) => 'Total '.Ui::money((float) $r->total_cost)),
                Tables\Columns\TextColumn::make('warehouse.name')->label('Warehouse')->visibleFrom('xl'),
            ])
            ->actions([
                Tables\Actions\Action::make('materials')->iconButton()->icon('heroicon-o-list-bullet')->color('gray')->tooltip('Materials used')
                    ->modalHeading(fn (ProductionRun $r) => $r->no.' — '.Qty::fmt($r->qty).' × '.$r->productLabel())
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (ProductionRun $r) => new HtmlString('<table class="nr-table" style="width:100%"><thead><tr><th>Material</th><th class="r">Qty</th><th class="r">Cost each</th><th class="r">Cost</th></tr></thead><tbody>'
                        .$r->items->map(fn ($i) => '<tr><td>'.e($i->name).'</td><td class="r">'.e(Qty::fmt($i->qty)).'</td><td class="r">'.e(Ui::money((float) $i->unit_cost)).'</td><td class="r">'.e(Ui::money((float) $i->line_cost)).'</td></tr>')->implode('')
                        .'</tbody></table>'.($r->note ? '<p class="nr-empty" style="margin-top:.6rem">'.e($r->note).'</p>' : ''))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListProductionRuns::route('/')];
    }
}
