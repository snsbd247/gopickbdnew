<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PaymentResource\Pages;
use App\Filament\Support\CatalogAccess;
use App\Models\Payment;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use App\Filament\Support\Ui;

/** বিকাশ পেমেন্টের তালিকা (শুধু দেখা — refund অর্ডার পেজ থেকে) */
class PaymentResource extends Resource
{
    use CatalogAccess;

    protected static ?string $model = Payment::class;
    protected static ?string $navigationIcon = 'heroicon-o-credit-card';
    protected static ?string $navigationLabel = 'Online payments';
    protected static ?string $modelLabel = 'payment';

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
        $tone = ['completed' => 'green', 'refunded' => 'amber', 'failed' => 'red', 'cancelled' => 'red', 'initiated' => 'gray'];
        $purpose = ['full' => 'Full payment', 'advance' => 'Advance', 'delivery_charge' => 'Delivery charge'];

        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('order:id,order_no,name,phone'))
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('Date & Time')->sortable()->html()
                    ->formatStateUsing(fn ($state, Payment $r) => new \Illuminate\Support\HtmlString(e($r->created_at->format('M j, Y')).'<span class="nr-sub-line muted">'.e($r->created_at->format('h:i A')).'</span>')),
                Tables\Columns\TextColumn::make('order.order_no')->label('Order')->formatStateUsing(fn ($state) => '#'.$state)->extraAttributes(['class' => 'nr-col-id'])
                    ->url(fn (Payment $r) => OrderResource::getUrl('view', ['record' => $r->order_id])),
                Tables\Columns\TextColumn::make('order_id')->label('Customer')->html()
                    ->formatStateUsing(fn ($state, Payment $r) => Ui::two($r->order?->name, $r->order?->phone)),
                Tables\Columns\TextColumn::make('purpose')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill($purpose[$state] ?? $state, 'violet')),
                Tables\Columns\TextColumn::make('amount')->sortable()->formatStateUsing(fn ($state) => Ui::money($state))->extraAttributes(['class' => 'nr-col-amt'])
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('Total')->formatStateUsing(fn ($state) => Ui::money($state))),
                Tables\Columns\TextColumn::make('trx_id')->label('TrxID')->copyable()->placeholder('—')->extraAttributes(['class' => 'nr-mono']),
                Tables\Columns\TextColumn::make('status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill(ucfirst($state), $tone[$state] ?? 'gray')),
            ])
            ->actions([
                Tables\Actions\Action::make('view')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('View order')
                    ->url(fn (Payment $r) => OrderResource::getUrl('view', ['record' => $r->order_id])),
                Tables\Actions\Action::make('print')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print receipt')
                    ->visible(fn (Payment $r) => in_array($r->status, ['completed', 'refunded'], true))
                    ->url(fn (Payment $r) => route('admin.print', ['type' => 'payment', 'id' => $r->id]))->openUrlInNewTab(),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPayments::route('/')];
    }
}
