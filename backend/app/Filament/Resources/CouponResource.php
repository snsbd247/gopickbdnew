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
use App\Filament\Support\Ui;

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
                    ->alphaDash()->helperText('Saved in capital letters'),
                Forms\Components\Select::make('type')->required()->live()->options(['percent' => 'Percent (%)', 'fixed' => 'Fixed (৳)']),
                Forms\Components\TextInput::make('value')->required()->numeric()->minValue(0)
                    ->maxValue(fn (Get $get) => $get('type') === 'percent' ? 100 : null),
                Forms\Components\TextInput::make('min_order')->numeric()->minValue(0)->default(0)->prefix('৳'),
                Forms\Components\TextInput::make('max_discount')->numeric()->minValue(0)->prefix('৳')
                    ->helperText('Maximum discount for a percent coupon'),
                Forms\Components\Toggle::make('is_active')->default(true)->inline(false),
                Forms\Components\TextInput::make('usage_limit')->numeric()->minValue(1)->helperText('Total uses (empty = unlimited)'),
                Forms\Components\TextInput::make('per_customer_limit')->numeric()->minValue(1)->helperText('Uses per phone number'),
                Forms\Components\Placeholder::make('used_count')->content(fn (?Coupon $record) => $record?->used_count ?? 0),
                Forms\Components\DateTimePicker::make('starts_at'),
                Forms\Components\DateTimePicker::make('ends_at')->after('starts_at'),
            ]),
        ]);
    }

    public static function couponState(Coupon $r): array
    {
        return match (true) {
            ! $r->is_active => ['Inactive', 'gray'],
            $r->ends_at && $r->ends_at->isPast() => ['Expired', 'red'],
            $r->starts_at && $r->starts_at->isFuture() => ['Scheduled', 'blue'],
            $r->usage_limit && $r->used_count >= $r->usage_limit => ['Used up', 'amber'],
            default => ['Active', 'green'],
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->withSum(['orders as discount_given' => fn ($q) => $q->whereNotIn('status', ['cancelled', 'returned'])], 'discount'))
            ->columns([
                Tables\Columns\TextColumn::make('code')->label('Code')->copyable()->searchable()->extraAttributes(['class' => 'nr-col-id nr-mono']),
                Tables\Columns\TextColumn::make('value')->label('Discount')->html()
                    ->formatStateUsing(fn ($state, Coupon $r) => Ui::pill(($r->type === 'percent' ? rtrim(rtrim((string) $state, '0'), '.').'% off' : Ui::money($state).' off')
                        .($r->type === 'percent' && $r->max_discount ? ' · max '.Ui::money($r->max_discount) : ''), 'pink')),
                Tables\Columns\TextColumn::make('min_order')->label('Min. order')->formatStateUsing(fn ($state) => (float) $state > 0 ? Ui::money($state) : '—'),
                Tables\Columns\TextColumn::make('used_count')->label('Used')->html()
                    ->formatStateUsing(fn ($state, Coupon $r) => $r->usage_limit
                        ? Ui::bar($r->used_count / $r->usage_limit * 100, $r->used_count.' / '.$r->usage_limit)
                        : new \Illuminate\Support\HtmlString('<span class="nr-col-amt"><b>'.(int) $r->used_count.'</b></span>')),
                Tables\Columns\TextColumn::make('discount_given')->label('Discount given')->formatStateUsing(fn ($state) => Ui::money($state))->default(0),
                Tables\Columns\TextColumn::make('ends_at')->label('Valid')->html()
                    ->formatStateUsing(fn ($state, Coupon $r) => Ui::two($r->ends_at ? 'Until '.$r->ends_at->format('M j, Y') : 'No expiry', $r->starts_at ? 'From '.$r->starts_at->format('M j, Y') : null))->default(''),
                Tables\Columns\TextColumn::make('status')->label('Status')->html()->alignCenter()
                    ->state(fn (Coupon $r) => Ui::pill(...static::couponState($r))),
                Tables\Columns\ToggleColumn::make('is_active')->label('On')->alignCenter()->onColor('primary'),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->iconButton()->icon('heroicon-o-pencil')->color('gray')->tooltip('Edit'),
                Tables\Actions\Action::make('duplicate')->iconButton()->icon('heroicon-o-document-duplicate')->color('gray')->tooltip('Duplicate')
                    ->form([Forms\Components\TextInput::make('code')->label('New code')->required()->alphaDash()->maxLength(40)->unique('coupons', 'code')])
                    ->action(function (Coupon $r, array $data) {
                        $copy = $r->replicate(['used_count', 'discount_given']);
                        $copy->code = $data['code'];
                        $copy->used_count = 0;
                        $copy->save();
                        \Filament\Notifications\Notification::make()->title('Coupon '.$copy->code.' created')->success()->send();
                    }),
                Tables\Actions\DeleteAction::make()->iconButton()->icon('heroicon-o-trash')->color('danger')->tooltip('Delete')
                    ->modalDescription('The coupon will be deleted; earlier orders keep the code.'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns)
            ->bulkActions([
                Tables\Actions\BulkAction::make('deactivate')->label('Turn off')->icon('heroicon-o-pause')
                    ->action(fn ($records) => Coupon::whereKey($records->modelKeys())->update(['is_active' => false]))->deselectRecordsAfterCompletion(),
                Tables\Actions\DeleteBulkAction::make(),
            ]);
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
