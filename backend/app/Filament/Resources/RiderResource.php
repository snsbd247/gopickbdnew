<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RiderResource\Pages;
use App\Filament\Support\Ui;
use App\Models\RiderDeposit;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Rider\Riders;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/** Own delivery riders (মডিউল riders): রাইডারদের তালিকা, হাতে কত পার্সেল আর টাকা, টাকা জমা নেয়া */
class RiderResource extends Resource
{
    protected static ?string $model = User::class;
    protected static ?string $navigationIcon = 'heroicon-o-user';
    protected static ?string $navigationLabel = 'Riders';
    protected static ?string $modelLabel = 'rider';
    protected static ?string $slug = 'riders';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Riders::on() && Permissions::canOpen(static::class);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->role(Riders::ROLE)->where('type', User::TYPE_ADMIN);
    }

    public static function table(Table $table): Table
    {
        $month = now()->startOfMonth();

        return $table
            ->defaultSort('name')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Rider')->searchable(['name', 'phone'])->weight('bold')
                    ->description(fn (User $u) => $u->phone ?: $u->email),
                Tables\Columns\TextColumn::make('on_hand')->label('On hand')->alignCenter()
                    ->state(fn (User $u) => Riders::active($u->id)->count()),
                Tables\Columns\TextColumn::make('delivered')->label('Delivered (month)')->alignCenter()
                    ->state(fn (User $u) => Shipment::where('courier', Shipment::RIDER)->where('rider_id', $u->id)->where('courier_status', 'delivered')->where('updated_at', '>=', $month)->count())
                    ->description(fn (User $u) => ($r = Shipment::where('courier', Shipment::RIDER)->where('rider_id', $u->id)->where('courier_status', 'returned')->where('updated_at', '>=', $month)->count()) ? $r.' returned' : null),
                Tables\Columns\TextColumn::make('cash')->label('Cash with rider')->html()
                    ->state(fn (User $u) => Riders::cashInHand($u->id))
                    ->formatStateUsing(fn ($state) => $state > 0 ? Ui::pill(Ui::money((float) $state), 'amber')->toHtml() : '—'),
                Tables\Columns\TextColumn::make('fee')->label('Fee (month)')
                    ->state(fn (User $u) => (float) Shipment::where('courier', Shipment::RIDER)->where('rider_id', $u->id)->where('courier_status', 'delivered')->where('updated_at', '>=', $month)->sum('delivery_fee'))
                    ->formatStateUsing(fn ($state) => $state > 0 ? Ui::money((float) $state) : '—'),
                Tables\Columns\TextColumn::make('last_deposit')->label('Last cash received')
                    ->state(fn (User $u) => RiderDeposit::where('rider_id', $u->id)->latest('id')->first())
                    ->formatStateUsing(fn ($state) => $state ? Ui::money((float) $state->amount).' · '.$state->created_at->format('M j') : '—'),
                Tables\Columns\IconColumn::make('is_active')->label('Active')->boolean()->alignCenter(),
            ])
            ->actions([
                Tables\Actions\Action::make('receive')->label('Receive cash')->icon('heroicon-o-banknotes')->color('success')->button()
                    ->visible(fn (User $u) => Permissions::can('riders', 'edit') && Riders::unsettled($u->id)->exists())
                    ->modalHeading(fn (User $u) => 'Cash from '.$u->name)
                    ->fillForm(fn (User $u) => ['shipments' => Riders::unsettled($u->id)->pluck('id')->map(fn ($id) => (string) $id)->all(), 'method' => 'cash'])
                    ->form(fn (User $u) => [
                        Forms\Components\CheckboxList::make('shipments')->label('Deliveries')->required()->bulkToggleable()
                            ->options(Riders::unsettled($u->id)->with('order:id,order_no,name')->get()->mapWithKeys(fn (Shipment $s) => [$s->id => $s->order?->order_no.' · '.$s->order?->name.' · '
                                .Ui::money((float) $s->cod_amount - (float) $s->delivery_fee).((float) $s->delivery_fee > 0 ? ' (after fee '.Ui::money((float) $s->delivery_fee).')' : '')])->all()),
                        Forms\Components\ToggleButtons::make('method')->label('Received in')->inline()->required()->options(Riders::METHODS),
                        Forms\Components\TextInput::make('note')->maxLength(255),
                    ])
                    ->action(function (User $u, array $data) {
                        try {
                            $d = app(Riders::class)->deposit($u, array_map('intval', $data['shipments']), $data['method'], $data['note'] ?? null, auth()->user());
                            Notification::make()->title('Received '.Ui::money((float) $d->amount).' — '.$d->no)->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('parcels')->iconButton()->icon('heroicon-o-truck')->color('gray')->tooltip('This rider\'s parcels')
                    ->url(fn (User $u) => ShipmentResource::getUrl().'?f[rider]='.$u->id),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListRiders::route('/')];
    }
}
