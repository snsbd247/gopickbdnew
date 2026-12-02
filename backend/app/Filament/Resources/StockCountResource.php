<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StockCountResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\StockCount;
use App\Models\Warehouse;
use App\Services\Inventory\StockService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** স্টক গণনা (ফেজ ১১): গুনে লেখা → Complete করলে পার্থক্য অ্যাডজাস্ট হয় (হিসাবেও) */
class StockCountResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'inventory';

    protected static ?string $model = StockCount::class;
    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';
    protected static ?string $modelLabel = 'stock count';
    protected static ?string $slug = 'inventory/counts';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('warehouse_id')->label('Warehouse')->options(fn () => Warehouse::options())->required()
                ->default(fn () => app(StockService::class)->defaultWarehouse()->id),
            Forms\Components\DatePicker::make('count_date')->label('Date')->default(now())->required()->native(false),
            Forms\Components\Textarea::make('note')->rows(2)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('warehouse')->withCount(['items', 'items as counted_count' => fn ($q) => $q->whereNotNull('counted_qty')]))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('count_no')->label('Count')->searchable()->html()
                    ->formatStateUsing(fn ($state, StockCount $r) => new HtmlString('<span class="nr-mono">'.e($state).'</span><span class="nr-sub-line muted">'.e($r->count_date?->format('M j, Y')).'</span>')),
                Tables\Columns\TextColumn::make('warehouse.name')->label('Warehouse'),
                Tables\Columns\TextColumn::make('progress')->label('Counted')->alignCenter()
                    ->state(fn (StockCount $r) => $r->counted_count.' / '.$r->items_count),
                Tables\Columns\TextColumn::make('status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill(StockCount::STATUSES[$state] ?? $state, $state === 'completed' ? 'green' : 'amber')),
            ])
            ->actions([
                Tables\Actions\Action::make('sheet')->iconButton()->icon(fn (StockCount $r) => $r->status === 'draft' ? 'heroicon-o-pencil-square' : 'heroicon-o-eye')
                    ->color('gray')->tooltip(fn (StockCount $r) => $r->status === 'draft' ? 'Count sheet' : 'View')
                    ->url(fn (StockCount $r) => self::getUrl('sheet', ['record' => $r])),
                Tables\Actions\DeleteAction::make()->iconButton()->visible(fn (StockCount $r) => $r->status === 'draft'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageStockCounts::route('/'),
            'sheet' => Pages\CountSheet::route('/{record}/sheet'),
        ];
    }
}
