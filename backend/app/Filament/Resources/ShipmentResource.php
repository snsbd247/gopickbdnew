<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ShipmentResource\Pages;
use App\Models\Shipment;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** কুরিয়ারে পাঠানো পার্সেল + COD রিকনসিলিয়েশন (কুরিয়ার টাকা দিল কিনা) */
class ShipmentResource extends Resource
{
    protected static ?string $model = Shipment::class;
    protected static ?string $navigationIcon = 'heroicon-o-truck';
    protected static ?string $navigationGroup = 'Orders';
    protected static ?string $navigationLabel = 'Shipments & COD';
    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sent_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('order:id,order_no,status,name,phone'))
            ->columns([
                Tables\Columns\TextColumn::make('order.order_no')->label('Order')->searchable()->weight('bold')
                    ->url(fn (Shipment $r) => OrderResource::getUrl('view', ['record' => $r->order_id])),
                Tables\Columns\TextColumn::make('courier')->badge()->formatStateUsing(fn ($state, Shipment $r) => $r->courierLabel()),
                Tables\Columns\TextColumn::make('tracking_code')->searchable()->copyable()->url(fn (Shipment $r) => $r->tracking_url, true),
                Tables\Columns\TextColumn::make('courier_status')->badge()->color('gray'),
                Tables\Columns\TextColumn::make('order.status')->label('Order status')->badge(),
                Tables\Columns\TextColumn::make('cod_amount')->label('COD')->money('BDT')->sortable(),
                Tables\Columns\TextColumn::make('delivery_fee')->money('BDT')->placeholder('—'),
                Tables\Columns\IconColumn::make('cod_settled')->label('COD received')->boolean(),
                Tables\Columns\TextColumn::make('sent_at')->dateTime('d M Y')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('courier')->options(Shipment::COURIERS),
                Tables\Filters\TernaryFilter::make('cod_settled')->label('COD received'),
                Tables\Filters\Filter::make('delivered_unsettled')->label('Delivered, COD not received')
                    ->query(fn (Builder $query) => $query->where('cod_settled', false)
                        ->whereHas('order', fn ($q) => $q->whereIn('status', ['delivered', 'partial_delivered']))),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('settle')->label('Mark COD received')->icon('heroicon-o-banknotes')
                    ->form([Forms\Components\TextInput::make('settlement_ref')->label('Payment / invoice reference')->maxLength(100)])
                    ->action(fn (Collection $records, array $data) => Shipment::whereIn('id', $records->pluck('id'))
                        ->update(['cod_settled' => true, 'cod_settled_at' => now(), 'settlement_ref' => $data['settlement_ref'] ?? null]))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListShipments::route('/')];
    }
}
