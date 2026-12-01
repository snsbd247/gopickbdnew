<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PurchaseResource\Pages;
use App\Filament\Support\CatalogAccess;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Services\Inventory\PurchaseService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Throwable;

/** Purchase & Suppliers: সাপ্লায়ার থেকে মাল কেনা — Received করলে স্টক বাড়ে */
class PurchaseResource extends Resource
{
    use CatalogAccess;

    protected static ?string $model = Purchase::class;
    protected static ?string $navigationIcon = 'heroicon-o-shopping-bag';
    protected static ?string $navigationLabel = 'Purchase & Suppliers';
    protected static ?string $modelLabel = 'purchase';

    public static function form(Form $form): Form
    {
        return $form->columns(3)->schema([
            Forms\Components\Section::make()->columns(3)->columnSpanFull()->schema([
                Forms\Components\Select::make('supplier_id')->relationship('supplier', 'name')->required()->searchable()->preload()
                    ->createOptionForm([
                        Forms\Components\TextInput::make('name')->required()->maxLength(150),
                        Forms\Components\TextInput::make('phone')->tel()->maxLength(20),
                    ]),
                Forms\Components\DatePicker::make('purchase_date')->required()->default(now())->native(false),
                Forms\Components\Select::make('status')->options([Purchase::DRAFT => 'Draft', Purchase::ORDERED => 'Ordered'])
                    ->default(Purchase::ORDERED)->required()
                    ->disabled(fn (?Purchase $record) => in_array($record?->status, [Purchase::RECEIVED, Purchase::CANCELLED], true))
                    ->helperText('স্টক বাড়াতে তালিকা থেকে "Receive" বাটন চাপুন'),
            ]),
            Forms\Components\Section::make('Products')->columnSpanFull()->schema([
                Forms\Components\Repeater::make('items')->relationship()->hiddenLabel()->columns(12)->minItems(1)
                    ->addActionLabel('Add product')->live()
                    ->disabled(fn (?Purchase $record) => $record?->status === Purchase::RECEIVED)
                    ->schema([
                        Forms\Components\Select::make('product_id')->label('Product')->columnSpan(5)->searchable()->live()
                            ->getSearchResultsUsing(fn (string $search) => Product::query()
                                ->where(fn ($q) => $q->where('name->en', 'like', "%{$search}%")->orWhere('name->bn', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))
                                ->limit(25)->get()->mapWithKeys(fn (Product $p) => [$p->id => $p->name.($p->sku ? ' ('.$p->sku.')' : '')]))
                            ->getOptionLabelUsing(fn ($value) => Product::find($value)?->name)
                            ->afterStateUpdated(function ($state, Set $set) {
                                $p = Product::find($state);
                                $set('description', $p?->getTranslation('name', 'en'));
                                $set('unit_cost', $p?->cost_price);
                                $set('product_variant_id', null);
                            }),
                        Forms\Components\Select::make('product_variant_id')->label('Variant')->columnSpan(2)
                            ->options(fn (Get $get) => ProductVariant::where('product_id', $get('product_id'))->get()
                                ->mapWithKeys(fn ($v) => [$v->id => collect($v->options)->filter()->implode(' / ')]))
                            ->visible(fn (Get $get) => (bool) Product::whereKey($get('product_id'))->value('has_variants'))
                            ->required(fn (Get $get) => (bool) Product::whereKey($get('product_id'))->value('has_variants')),
                        Forms\Components\TextInput::make('description')->label('Name / note')->required()->columnSpan(2)->maxLength(255),
                        Forms\Components\TextInput::make('qty')->numeric()->required()->minValue(1)->default(1)->columnSpan(1)->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => $set('line_total', round((float) $get('qty') * (float) $get('unit_cost'), 2))),
                        Forms\Components\TextInput::make('unit_cost')->label('Unit cost')->numeric()->required()->minValue(0)->prefix('৳')->columnSpan(1)->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => $set('line_total', round((float) $get('qty') * (float) $get('unit_cost'), 2))),
                        Forms\Components\TextInput::make('line_total')->label('Total')->numeric()->prefix('৳')->columnSpan(1)->readOnly()
                            ->dehydrateStateUsing(fn (Get $get) => round((float) $get('qty') * (float) $get('unit_cost'), 2)),
                    ]),
            ]),
            Forms\Components\Section::make()->columns(3)->columnSpanFull()->schema([
                Forms\Components\TextInput::make('other_cost')->label('Other cost (transport, labour)')->numeric()->minValue(0)->default(0)->prefix('৳'),
                Forms\Components\TextInput::make('paid')->label('Paid to supplier')->numeric()->minValue(0)->default(0)->prefix('৳'),
                Forms\Components\Placeholder::make('total_preview')->label('Total')
                    ->content(fn (Get $get) => '৳'.number_format(collect($get('items') ?? [])->sum(fn ($i) => (float) ($i['qty'] ?? 0) * (float) ($i['unit_cost'] ?? 0)) + (float) $get('other_cost'))),
                Forms\Components\Textarea::make('note')->rows(2)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('purchase_date', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('supplier:id,name')->withCount('items'))
            ->columns([
                Tables\Columns\TextColumn::make('purchase_no')->label('No')->weight('bold')->searchable(),
                Tables\Columns\TextColumn::make('purchase_date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('supplier.name')->searchable(),
                Tables\Columns\TextColumn::make('items_count')->label('Items')->alignCenter(),
                Tables\Columns\TextColumn::make('total')->money('BDT')->sortable(),
                Tables\Columns\TextColumn::make('paid')->money('BDT'),
                Tables\Columns\TextColumn::make('due')->state(fn (Purchase $record) => $record->due())->money('BDT')
                    ->color(fn ($state) => $state > 0 ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Purchase::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { Purchase::RECEIVED => 'success', Purchase::ORDERED => 'info', Purchase::CANCELLED => 'danger', default => 'gray' }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Purchase::STATUSES),
                Tables\Filters\SelectFilter::make('supplier_id')->relationship('supplier', 'name')->label('Supplier'),
            ])
            ->actions([
                Tables\Actions\Action::make('receive')->label('Receive')->icon('heroicon-o-inbox-arrow-down')->color('success')
                    ->visible(fn (Purchase $record) => in_array($record->status, [Purchase::DRAFT, Purchase::ORDERED], true))
                    ->requiresConfirmation()->modalDescription('প্রোডাক্টের স্টক বাড়বে আর কেনা দাম (cost) আপডেট হবে। এরপর আর এডিট করা যাবে না।')
                    ->action(function (Purchase $record) {
                        try {
                            app(PurchaseService::class)->receive($record, auth()->user());
                            Notification::make()->title('Stock updated')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\EditAction::make()->visible(fn (Purchase $record) => $record->status !== Purchase::RECEIVED),
                Tables\Actions\Action::make('cancel')->icon('heroicon-o-x-mark')->color('gray')
                    ->visible(fn (Purchase $record) => in_array($record->status, [Purchase::DRAFT, Purchase::ORDERED], true))
                    ->requiresConfirmation()->action(fn (Purchase $record) => $record->update(['status' => Purchase::CANCELLED])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchases::route('/'),
            'create' => Pages\CreatePurchase::route('/create'),
            'edit' => Pages\EditPurchase::route('/{record}/edit'),
        ];
    }
}
