<?php

namespace App\Filament\Resources;

use App\Filament\Support\Ui;
use App\Models\Cheque;
use App\Services\Sales\Cheques;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/** Sales → Cheques (v1.37.0): চেকে বিক্রি — পেন্ডিং চেক Cleared / Bounced */
class ChequeResource extends Resource
{
    protected static ?string $model = Cheque::class;
    protected static ?string $slug = 'cheques';
    protected static ?string $navigationIcon = 'heroicon-o-document-check';
    protected static ?string $navigationLabel = 'Cheques';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return \App\Services\Sales\StoreSales::on() && Permissions::canOpen(SaleResource::class);
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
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
            ->modifyQueryUsing(fn ($query) => $query->with(['order:id,order_no,name,phone']))
            ->defaultSort('cheque_date')
            ->columns([
                Tables\Columns\TextColumn::make('cheque_date')->label('Cheque date')->date('d M Y')->sortable()
                    ->color(fn (Cheque $r) => $r->status === 'pending' && $r->cheque_date?->isPast() ? 'danger' : null),
                Tables\Columns\TextColumn::make('cheque_no')->label('Cheque')->html()->searchable(['cheque_no', 'bank_name'])
                    ->formatStateUsing(fn ($state, Cheque $r) => Ui::two((string) $state, $r->bank_name)),
                Tables\Columns\TextColumn::make('order.order_no')->label('Invoice')->html()
                    ->formatStateUsing(fn ($state, Cheque $r) => Ui::two((string) $state, $r->order?->name)),
                Tables\Columns\TextColumn::make('amount')->formatStateUsing(fn ($state) => Ui::money($state))->weight('bold'),
                Tables\Columns\TextColumn::make('status')->html()
                    ->formatStateUsing(fn ($state) => Ui::pill(Cheque::STATUSES[$state] ?? $state, ['pending' => 'amber', 'cleared' => 'green', 'bounced' => 'red'][$state] ?? 'gray')),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Cheque::STATUSES)->default('pending'),
            ])
            ->actions([
                Tables\Actions\Action::make('clear')->label('Cleared')->icon('heroicon-o-check-circle')->color('success')
                    ->visible(fn (Cheque $r) => $r->status === 'pending' && Permissions::can('sales', 'edit'))
                    ->requiresConfirmation()->modalDescription('The money is added to the invoice (bank).')
                    ->action(function (Cheque $r) {
                        try {
                            app(Cheques::class)->clear($r, auth()->user());
                            Notification::make()->title('Cheque cleared — payment added')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('bounce')->label('Bounced')->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn (Cheque $r) => $r->status === 'pending' && Permissions::can('sales', 'edit'))
                    ->form([Forms\Components\TextInput::make('note')->label('Note')->maxLength(255)])
                    ->modalDescription('The invoice stays due.')
                    ->action(function (Cheque $r, array $data) {
                        app(Cheques::class)->bounce($r, auth()->user(), $data['note'] ?? null);
                        Notification::make()->title('Cheque marked bounced — invoice is still due')->warning()->send();
                    }),
                Tables\Actions\Action::make('invoice')->iconButton()->icon('heroicon-o-eye')->color('gray')
                    ->url(fn (Cheque $r) => SaleResource::getUrl('view', ['record' => $r->order_id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ChequeResource\Pages\ListCheques::route('/')];
    }
}
