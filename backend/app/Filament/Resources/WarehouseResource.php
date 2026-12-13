<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WarehouseResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\Warehouse;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** গুদাম / দোকান (ফেজ ১১) */
class WarehouseResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'inventory';

    protected static ?string $model = Warehouse::class;
    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';
    protected static ?string $slug = 'inventory/warehouses';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('branch_id')->label('Branch')->required()->columnSpanFull()
                ->options(fn () => \App\Models\Branch::options())->default(fn () => \App\Support\Branches::currentId())->live()
                ->visible(fn () => \App\Support\Branches::enabled()),
            Forms\Components\TextInput::make('name')->required()->maxLength(120),
            Forms\Components\TextInput::make('code')->required()->maxLength(20)->unique(ignoreRecord: true)->placeholder('e.g. SHOP1'),
            Forms\Components\TextInput::make('phone')->tel()->maxLength(30),
            Forms\Components\TextInput::make('address')->maxLength(255),
            Forms\Components\Toggle::make('is_default')
                ->label(fn () => \App\Support\Branches::enabled() ? 'Online warehouse (website orders ship from here)' : 'Online orders ship from here first')
                ->helperText(fn () => \App\Support\Branches::enabled() ? 'Only one, and it must be in the head office. The website shows only this warehouse\'s stock.' : 'Only one warehouse can be the default.')
                ->visible(fn (Forms\Get $get) => ! \App\Support\Branches::enabled() || (int) $get('branch_id') === \App\Support\Branches::headOfficeId()),
            Forms\Components\Toggle::make('is_active')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        $sums = function () {
            static $cache = null; // এক রিকোয়েস্টে একবার

            return $cache ??= DB::table('warehouse_stocks as s')->join('products as p', 'p.id', '=', 's.product_id')->whereNull('p.deleted_at')
                ->groupBy('s.warehouse_id')->selectRaw('s.warehouse_id, sum(case when s.qty > 0 then s.qty else 0 end) as units, sum(case when s.qty > 0 then s.qty * coalesce(p.cost_price, 0) else 0 end) as value, sum(case when s.qty > 0 then 1 else 0 end) as items')
                ->get()->keyBy('warehouse_id');
        };

        return $table
            ->defaultSort('is_default', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->html()
                    ->formatStateUsing(fn ($state, Warehouse $r) => e($state).($r->is_default ? ' '.Ui::pill(\App\Support\Branches::enabled() ? 'Online' : 'Default', 'green')->toHtml() : '').(! $r->is_active ? ' '.Ui::pill('Inactive', 'red')->toHtml() : '')
                        .(\App\Support\Branches::enabled() && $r->branch ? ' '.Ui::pill($r->branch->code, 'gray')->toHtml() : '')
                        .'<span class="nr-sub-line muted">'.e(collect([$r->code, $r->address])->filter()->implode(' · ')).'</span>'),
                Tables\Columns\TextColumn::make('items')->label('Products')->alignCenter()->state(fn (Warehouse $r) => (int) ($sums()[$r->id]->items ?? 0)),
                Tables\Columns\TextColumn::make('units')->label('Units')->alignCenter()->state(fn (Warehouse $r) => number_format((int) ($sums()[$r->id]->units ?? 0))),
                Tables\Columns\TextColumn::make('value')->label('Stock value (cost)')->alignEnd()->state(fn (Warehouse $r) => Ui::money((float) ($sums()[$r->id]->value ?? 0))),
                Tables\Columns\TextColumn::make('phone')->placeholder('—')->visibleFrom('2xl'),
            ])
            ->actions([
                Tables\Actions\Action::make('stock')->iconButton()->icon('heroicon-o-archive-box')->color('gray')->tooltip('Stock in this warehouse')
                    ->url(fn (Warehouse $r) => \App\Filament\Pages\StockLevels::getUrl().'?f[warehouse]='.$r->id),
                Tables\Actions\EditAction::make()->iconButton()->tooltip('Edit')
                    ->after(fn (Warehouse $record) => self::onlyOneDefault($record)),
                Tables\Actions\DeleteAction::make()->iconButton()->tooltip('Delete')
                    ->disabled(fn (Warehouse $r) => $r->is_default || $r->movements()->exists()),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function onlyOneDefault(Warehouse $w): void
    {
        $all = fn () => Warehouse::withoutGlobalScope('branch'); // ডিফল্ট সব শাখা মিলিয়ে একটাই
        if ($w->is_default && \App\Support\Branches::enabled() && (int) $w->branch_id !== \App\Support\Branches::headOfficeId()) {
            $w->update(['is_default' => false]); // অনলাইনের গুদাম শুধু Head office-এ
        }
        if ($w->is_default) {
            $all()->whereKeyNot($w->id)->update(['is_default' => false]);
        } elseif (! $all()->where('is_default', true)->exists()) {
            $all()->where('branch_id', \App\Support\Branches::headOfficeId())->orderBy('id')->first()?->update(['is_default' => true]) ?? $w->update(['is_default' => true]);
        }
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageWarehouses::route('/')];
    }
}
