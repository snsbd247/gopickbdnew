<?php

namespace App\Filament\Vendor\Resources;

use App\Filament\Support\Bilingual;
use App\Filament\Support\Ui;
use App\Filament\Vendor\CurrentVendor;
use App\Filament\Vendor\Resources\ProductResource\Pages;
use App\Models\Category;
use App\Models\Product;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * ভেন্ডরের নিজের প্রোডাক্ট (ফেজ ১৫)। নতুন বা বদলানো প্রোডাক্ট "Waiting" — দোকান অনুমোদন দিলে সাইটে।
 * কেনা দাম, কমিশন, ফিচার্ড — এগুলো ভেন্ডর দেখে না/বদলায় না।
 */
class ProductResource extends Resource
{
    protected static ?string $model = Product::class;
    protected static ?string $navigationIcon = 'heroicon-o-cube';
    protected static ?string $navigationLabel = 'My products';
    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('vendor_id', CurrentVendor::id());
    }

    public static function canCreate(): bool
    {
        return CurrentVendor::approved();
    }

    public static function canEdit(Model $record): bool
    {
        return CurrentVendor::approved() && (int) $record->vendor_id === CurrentVendor::id();
    }

    public static function canDelete(Model $record): bool
    {
        return false; // বিক্রির ইতিহাস থাকে — ভেন্ডর "Hidden" করে দিতে পারে
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Group::make()->columnSpan(['lg' => 2])->schema([
                Forms\Components\Section::make('Product')->schema([
                    Bilingual::text('name', 'Name', required: true),
                    Forms\Components\TextInput::make('sku')->label('SKU (your code)')->maxLength(64)->unique(ignoreRecord: true),
                    Bilingual::textarea('short_description', 'Short description', rows: 2),
                    Bilingual::rich('description', 'Description'),
                ]),
                Forms\Components\Section::make('Images')->description('The first image is the main one. Drag to reorder.')->schema([
                    Forms\Components\Repeater::make('images')->relationship()->orderColumn('sort')
                        ->hiddenLabel()->grid(3)->defaultItems(0)->reorderableWithDragAndDrop()->addActionLabel('Add image')
                        ->schema([
                            Forms\Components\FileUpload::make('path')->hiddenLabel()->image()->required()->directory('products')->imageEditor()->maxSize(3072),
                            Forms\Components\TextInput::make('alt')->placeholder('Alt text')->hiddenLabel(),
                        ]),
                ]),
                Forms\Components\Section::make('Variants')->description('Size/colour with their own price and stock. Empty price = product price.')
                    ->visible(fn (Get $get) => (bool) $get('has_variants'))
                    ->schema([
                        Forms\Components\Repeater::make('variants')->relationship()->orderColumn('sort')
                            ->hiddenLabel()->defaultItems(0)->columns(6)->addActionLabel('Add variant')
                            ->schema([
                                Forms\Components\TextInput::make('options.size')->label('Size'),
                                Forms\Components\TextInput::make('options.color')->label('Color'),
                                Forms\Components\TextInput::make('sku')->label('SKU')->distinct(),
                                Forms\Components\TextInput::make('price')->numeric()->prefix('৳'),
                                Forms\Components\TextInput::make('sale_price')->numeric()->prefix('৳'),
                                Forms\Components\TextInput::make('stock')->numeric()->required()->default(0)
                                    ->disabled(fn ($livewire) => self::stockLocked($livewire->record ?? null))->dehydrated(fn ($livewire) => ! self::stockLocked($livewire->record ?? null)),
                            ]),
                    ]),
            ]),
            Forms\Components\Group::make()->columnSpan(['lg' => 1])->schema([
                Forms\Components\Section::make('Status')->schema([
                    Forms\Components\Placeholder::make('approval')->label('Approval')
                        ->content(fn (?Product $record) => $record ? Ui::pill(self::approvalLabel($record->approval_status), self::approvalTone($record->approval_status)) : 'New — the shop checks it first')
                        ->helperText(fn (?Product $record) => $record?->approval_note ? 'Shop note: '.$record->approval_note : 'Any change sends it for approval again.'),
                    Forms\Components\Select::make('status')->label('Show on website')->required()->default(Product::STATUS_ACTIVE)
                        ->options([Product::STATUS_ACTIVE => 'Yes (after approval)', Product::STATUS_DRAFT => 'No — hidden']),
                    Forms\Components\Select::make('category_id')->label('Category')->required()
                        ->options(fn () => Category::where('is_active', true)->orderBy('sort')->get()->mapWithKeys(fn (Category $c) => [$c->id => $c->name]))
                        ->searchable(),
                ]),
                Forms\Components\Section::make('Price & stock')->schema([
                    Forms\Components\TextInput::make('price')->required()->numeric()->minValue(1)->prefix('৳'),
                    Forms\Components\TextInput::make('sale_price')->numeric()->minValue(0)->prefix('৳')->lt('price')->helperText('Discount price (optional)'),
                    Forms\Components\Toggle::make('has_variants')->label('Has variants (size/color)')->live(),
                    Forms\Components\TextInput::make('stock')->numeric()->minValue(0)->default(0)->required()
                        ->hidden(fn (Get $get) => (bool) $get('has_variants'))
                        ->disabled(fn (?Product $record) => self::stockLocked($record))->dehydrated(fn (?Product $record) => ! self::stockLocked($record))
                        ->helperText(fn (?Product $record) => self::stockLocked($record)
                            ? 'Stock is counted in the shop warehouse. To add more, send the goods and ask the shop.'
                            : 'How many pieces you will hand over to the shop warehouse.'),
                    Forms\Components\TextInput::make('weight_grams')->label('Weight (g)')->numeric(),
                ]),
            ]),
        ])->columns(3);
    }

    /** অনুমোদনের পর স্টক দোকানের গুদামে গোনা হয় — ভেন্ডর আর বদলায় না */
    public static function stockLocked(?Product $p): bool
    {
        return $p !== null && $p->approval_status === 'approved';
    }

    public static function approvalLabel(?string $s): string
    {
        return ['pending' => 'Waiting approval', 'approved' => 'Approved', 'rejected' => 'Sent back'][$s] ?? (string) $s;
    }

    public static function approvalTone(?string $s): string
    {
        return ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red'][$s] ?? 'gray';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['mainImage', 'category', 'variants']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Product')->html()
                    ->formatStateUsing(fn ($state, Product $r) => Ui::thumb($r->mainImage?->path, $r->name, $r->category?->name)),
                Tables\Columns\TextColumn::make('price')->alignEnd()->html()->formatStateUsing(fn ($state, Product $r) => \App\Filament\Resources\ProductResource::priceHtml($r)),
                Tables\Columns\TextColumn::make('stock')->alignCenter()->formatStateUsing(fn ($state, Product $r) => $r->totalStock()),
                Tables\Columns\TextColumn::make('approval_status')->label('Approval')->alignCenter()->html()
                    ->formatStateUsing(fn ($state) => Ui::pill(self::approvalLabel($state), self::approvalTone($state)))
                    ->description(fn (Product $r) => $r->approval_status === 'rejected' ? $r->approval_note : null),
                Tables\Columns\TextColumn::make('status')->label('On website')->alignCenter()
                    ->formatStateUsing(fn ($state, Product $r) => $state === Product::STATUS_ACTIVE && $r->approval_status === 'approved' ? 'Yes' : 'No'),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->iconButton(),
                Tables\Actions\Action::make('view')->iconButton()->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->tooltip('See on website')
                    ->visible(fn (Product $r) => $r->status === Product::STATUS_ACTIVE && $r->approval_status === 'approved')
                    ->url(fn (Product $r) => url('/product/'.$r->slug), shouldOpenInNewTab: true),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
