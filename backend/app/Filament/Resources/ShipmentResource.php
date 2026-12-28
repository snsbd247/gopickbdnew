<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ShipmentResource\Pages;
use App\Models\Shipment;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use App\Filament\Support\Ui;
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

    /** শাখার স্টাফ শুধু নিজের শাখার অর্ডারেরগুলো দেখে */
    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Support\Branches::scopeByOrder(parent::getEloquentQuery());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sent_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('order:id,order_no,status,name,phone'))
            ->columns([
                Tables\Columns\TextColumn::make('order.order_no')->label('Order')->formatStateUsing(fn ($state) => '#'.$state)
                    ->description(fn (Shipment $r) => $r->order?->name)->extraAttributes(['class' => 'nr-col-id'])
                    ->url(fn (Shipment $r) => OrderResource::getUrl('view', ['record' => $r->order_id])),
                Tables\Columns\TextColumn::make('courier')->html()
                    ->formatStateUsing(fn ($state, Shipment $r) => OrderResource::courierHtml($r->order?->setRelation('latestShipment', $r) ?? new \App\Models\Order)),
                Tables\Columns\TextColumn::make('tracking_code')->label('Tracking')->copyable()->placeholder('—')
                    ->url(fn (Shipment $r) => $r->tracking_url, true)->extraAttributes(['class' => 'nr-mono']),
                Tables\Columns\TextColumn::make('courier_status')->label('Courier status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state, Shipment $r) => Ui::pill($state ?: '—', $r->is_final ? 'green' : 'blue'))->default(''),
                Tables\Columns\TextColumn::make('order.status')->label('Order status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state, Shipment $r) => $r->order ? OrderResource::statusPill($r->order) : '—'),
                Tables\Columns\TextColumn::make('cod_amount')->label('COD')->sortable()->formatStateUsing(fn ($state) => Ui::money($state))->extraAttributes(['class' => 'nr-col-amt']),
                Tables\Columns\TextColumn::make('delivery_fee')->label('Fee')->visibleFrom('2xl')->formatStateUsing(fn ($state) => Ui::money($state))->placeholder('—'),
                Tables\Columns\TextColumn::make('cod_settled')->label('COD received')->html()->alignCenter()
                    ->formatStateUsing(fn ($state, Shipment $r) => $r->cod_settled ? Ui::pill('Received', 'green') : Ui::pill('Due', 'amber')),
                Tables\Columns\TextColumn::make('sent_at')->label('Sent')->sortable()->html()
                    ->formatStateUsing(fn ($state, Shipment $r) => new \Illuminate\Support\HtmlString(e($r->sent_at?->format('M j, Y')).'<span class="nr-sub-line muted">'.e($r->sent_at?->format('h:i A')).'</span>')),
            ])
            ->actions([
                Tables\Actions\Action::make('view')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('View order')
                    ->url(fn (Shipment $r) => OrderResource::getUrl('view', ['record' => $r->order_id])),
                // COD বুঝে পাওয়ার পর ফি/ট্র্যাকিং বদলানো যায় না (হিসাব মিলে গেছে)
                Tables\Actions\Action::make('edit')->iconButton()->icon('heroicon-o-pencil')->color('gray')->tooltip('Edit')
                    ->authorize(fn () => \App\Support\Permissions::can('shipments', 'edit'))
                    ->visible(fn (Shipment $r) => ! $r->cod_settled)
                    ->fillForm(fn (Shipment $r) => $r->only(['tracking_code', 'tracking_url', 'delivery_fee', 'courier_status']))
                    ->form([
                        Forms\Components\TextInput::make('tracking_code')->maxLength(64),
                        Forms\Components\TextInput::make('tracking_url')->url()->maxLength(255),
                        Forms\Components\TextInput::make('delivery_fee')->numeric()->minValue(0)->prefix('৳'),
                        Forms\Components\TextInput::make('courier_status')->maxLength(50),
                    ])
                    ->action(fn (Shipment $r, array $data) => $r->cod_settled ? null : $r->update($data)),
                Tables\Actions\Action::make('label')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print label')
                    ->url(fn (Shipment $r) => route('admin.invoices', ['ids' => $r->order_id, 'slip' => 1]))->openUrlInNewTab(),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('settle')->label('Mark COD received')->icon('heroicon-o-banknotes')
                        ->visible(fn (Shipment $r) => ! $r->cod_settled && $r->courier !== Shipment::RIDER) // রাইডার: Riders → Receive cash
                        ->form([Forms\Components\TextInput::make('settlement_ref')->label('Payment / invoice reference')->maxLength(100)])
                        ->action(fn (Shipment $r, array $data) => $r->update(['cod_settled' => true, 'cod_settled_at' => now(), 'settlement_ref' => $data['settlement_ref'] ?? null])),
                    Tables\Actions\Action::make('unsettle')->label('Undo COD received')->icon('heroicon-o-arrow-uturn-left')
                        ->visible(fn (Shipment $r) => $r->cod_settled && $r->courier !== Shipment::RIDER)->requiresConfirmation()
                        ->action(fn (Shipment $r) => $r->update(['cod_settled' => false, 'cod_settled_at' => null, 'settlement_ref' => null])),
                ])->icon('heroicon-m-ellipsis-vertical')->color('gray')->tooltip('More'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns)
            ->bulkActions([
                Tables\Actions\BulkAction::make('settle')->label('Mark COD received')->icon('heroicon-o-banknotes')
                    ->form([Forms\Components\TextInput::make('settlement_ref')->label('Payment / invoice reference')->maxLength(100)])
                    // একটা একটা করে (হিসাবের এন্ট্রি মডেলের ঘটনায় বসে); রাইডারের পার্সেল আর আগে বুঝে নেয়াগুলো বাদ
                    ->action(function (Collection $records, array $data) {
                        $rows = $records->filter(fn (Shipment $r) => ! $r->cod_settled && $r->courier !== Shipment::RIDER);
                        $rows->each(fn (Shipment $r) => $r->update(['cod_settled' => true, 'cod_settled_at' => now(), 'settlement_ref' => $data['settlement_ref'] ?? null]));
                        \Filament\Notifications\Notification::make()->title($rows->count().' parcels marked as COD received')->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                Tables\Actions\BulkAction::make('labels')->label('Print labels')->icon('heroicon-o-printer')
                    ->action(fn (Collection $records, $livewire) => $livewire->js('window.open('.json_encode(route('admin.invoices', ['ids' => $records->pluck('order_id')->implode(','), 'slip' => 1])).', "_blank")'))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListShipments::route('/')];
    }
}
