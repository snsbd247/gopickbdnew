<?php

namespace App\Filament\Resources\SupplierResource\RelationManagers;

use App\Filament\Resources\PurchaseResource;
use App\Filament\Support\PurchaseReturnAction;
use App\Filament\Support\Ui;
use App\Models\Purchase;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/** সাপ্লায়ার প্রোফাইল → Purchase history (v1.36.0) */
class PurchasesRelationManager extends RelationManager
{
    protected static string $relationship = 'purchases';

    protected static ?string $title = 'Purchase history';

    protected static ?string $icon = 'heroicon-o-shopping-bag';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('purchase_no')
            ->modifyQueryUsing(fn ($query) => $query->withCount('items'))
            ->defaultSort('purchase_date', 'desc')
            ->paginated([10, 25, 50])
            ->columns([
                Tables\Columns\TextColumn::make('purchase_no')->label('Purchase')->html()->searchable()
                    ->formatStateUsing(fn ($state, Purchase $r) => Ui::two((string) $state, $r->purchase_date?->format('d M Y'))),
                Tables\Columns\TextColumn::make('status')->html()
                    ->formatStateUsing(fn ($state) => Ui::pill(Purchase::STATUSES[$state] ?? $state, match ($state) {
                        Purchase::RECEIVED => 'green', Purchase::CANCELLED => 'gray', default => 'amber',
                    })),
                Tables\Columns\TextColumn::make('items_count')->label('Items')->alignCenter(),
                Tables\Columns\TextColumn::make('total')->formatStateUsing(fn ($state) => Ui::money($state)),
                Tables\Columns\TextColumn::make('returned_amount')->label('Returned')->formatStateUsing(fn ($state) => (float) $state > 0 ? Ui::money($state) : '—'),
                Tables\Columns\TextColumn::make('due')->label('Paid / Due')->html()
                    ->state(fn (Purchase $r) => $r->status !== Purchase::RECEIVED ? '—'
                        : ($r->due() > 0 ? new HtmlString(e(Ui::money($r->paid)).'<br><b class="nr-due">Due '.e(Ui::money($r->due())).'</b>') : Ui::pill('Paid', 'green'))),
            ])
            ->actions([
                PurchaseReturnAction::make(Tables\Actions\Action::class)->iconButton(),
                Tables\Actions\Action::make('print')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print')
                    ->url(fn (Purchase $r) => route('admin.print', ['type' => 'purchase', 'id' => $r->id]))->openUrlInNewTab(),
                Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')
                    ->visible(fn () => PurchaseResource::canViewAny())
                    ->url(fn (Purchase $r) => PurchaseResource::getUrl('edit', ['record' => $r])),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }
}
