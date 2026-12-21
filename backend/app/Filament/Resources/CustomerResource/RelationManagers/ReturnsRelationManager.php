<?php

namespace App\Filament\Resources\CustomerResource\RelationManagers;

use App\Filament\Support\Ui;
use App\Models\ReturnRequest;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** কাস্টমার প্রোফাইল → Return history (v1.36.0) */
class ReturnsRelationManager extends RelationManager
{
    protected static string $relationship = 'returnRequests';

    protected static ?string $title = 'Return history';

    protected static ?string $icon = 'heroicon-o-arrow-uturn-left';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return \App\Support\Modules::enabled('returns') || ReturnRequest::where('customer_id', $ownerRecord->getKey())->exists();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('return_no')
            ->modifyQueryUsing(fn ($query) => $query->with('order:id,order_no')->withCount('items'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('return_no')->label('Return')->html()
                    ->formatStateUsing(fn ($state, ReturnRequest $r) => Ui::two((string) $state, $r->created_at?->format('d M Y'))),
                Tables\Columns\TextColumn::make('order.order_no')->label('Invoice / order'),
                Tables\Columns\TextColumn::make('items_count')->label('Items')->alignCenter(),
                Tables\Columns\TextColumn::make('reason')->formatStateUsing(fn ($state) => ReturnRequest::REASONS[$state] ?? $state),
                Tables\Columns\TextColumn::make('status')->html()
                    ->formatStateUsing(fn ($state) => Ui::pill(ReturnRequest::STATUSES[$state] ?? $state, match ($state) {
                        'completed' => 'green', 'rejected', 'cancelled' => 'gray', default => 'amber',
                    })),
                Tables\Columns\TextColumn::make('refund_amount')->label('Refund')->html()
                    ->formatStateUsing(fn ($state, ReturnRequest $r) => (float) $state > 0
                        ? Ui::two(Ui::money($state), ReturnRequest::REFUND_METHODS[$r->refund_method] ?? $r->refund_method) : '—'),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('View')
                    ->visible(fn () => \App\Filament\Resources\ReturnRequestResource::canViewAny())
                    ->url(fn (ReturnRequest $r) => \App\Filament\Resources\ReturnRequestResource::getUrl('view', ['record' => $r])),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }
}
