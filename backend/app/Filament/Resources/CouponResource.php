<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CouponResource\Pages;
use App\Filament\Support\CatalogAccess;
use App\Models\Coupon;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class CouponResource extends Resource
{
    use CatalogAccess;

    protected static ?string $model = Coupon::class;
    protected static ?string $navigationIcon = 'heroicon-o-ticket';
    protected static ?string $navigationGroup = 'Orders';
    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(3)->schema([
                Forms\Components\TextInput::make('code')->required()->maxLength(40)->unique(ignoreRecord: true)
                    ->alphaDash()->helperText('বড় হাতের অক্ষরে সেভ হবে'),
                Forms\Components\Select::make('type')->required()->live()->options(['percent' => 'Percent (%)', 'fixed' => 'Fixed (৳)']),
                Forms\Components\TextInput::make('value')->required()->numeric()->minValue(0)
                    ->maxValue(fn (Get $get) => $get('type') === 'percent' ? 100 : null),
                Forms\Components\TextInput::make('min_order')->numeric()->minValue(0)->default(0)->prefix('৳'),
                Forms\Components\TextInput::make('max_discount')->numeric()->minValue(0)->prefix('৳')
                    ->helperText('Percent কুপনের সর্বোচ্চ ছাড়'),
                Forms\Components\Toggle::make('is_active')->default(true)->inline(false),
                Forms\Components\TextInput::make('usage_limit')->numeric()->minValue(1)->helperText('মোট কতবার (খালি = সীমাহীন)'),
                Forms\Components\TextInput::make('per_customer_limit')->numeric()->minValue(1)->helperText('প্রতি ফোন নম্বরে কতবার'),
                Forms\Components\Placeholder::make('used_count')->content(fn (?Coupon $record) => $record?->used_count ?? 0),
                Forms\Components\DateTimePicker::make('starts_at'),
                Forms\Components\DateTimePicker::make('ends_at')->after('starts_at'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->weight('bold')->copyable()->searchable(),
                Tables\Columns\TextColumn::make('value')
                    ->formatStateUsing(fn ($state, Coupon $r) => $r->type === 'percent' ? rtrim(rtrim((string) $state, '0'), '.').'%' : '৳'.number_format((float) $state)),
                Tables\Columns\TextColumn::make('min_order')->money('BDT'),
                Tables\Columns\TextColumn::make('used_count')->formatStateUsing(fn ($state, Coupon $r) => $state.($r->usage_limit ? ' / '.$r->usage_limit : '')),
                Tables\Columns\TextColumn::make('ends_at')->dateTime('d M Y')->placeholder('No expiry'),
                Tables\Columns\ToggleColumn::make('is_active'),
            ])
            ->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCoupons::route('/'),
            'create' => Pages\CreateCoupon::route('/create'),
            'edit' => Pages\EditCoupon::route('/{record}/edit'),
        ];
    }
}
