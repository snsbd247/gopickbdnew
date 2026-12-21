<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomerResource\Pages;
use App\Filament\Resources\CustomerResource\RelationManagers\OrdersRelationManager;
use App\Filament\Resources\CustomerResource\RelationManagers;
use App\Models\BlockedEntry;
use App\Models\Customer;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Illuminate\Database\Eloquent\Builder;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;
    protected static ?string $navigationIcon = 'heroicon-o-user-group';
    protected static ?string $navigationGroup = 'Orders';
    protected static ?int $navigationSort = 2;
    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'phone'];
    }

    public static function getGlobalSearchResultDetails(\Illuminate\Database\Eloquent\Model $record): array
    {
        return ['Phone' => $record->phone];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** কাস্টমার মোছা শুধু ম্যানেজার/সুপার অ্যাডমিন (অর্ডার স্টাফ নয়) */
    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return \App\Support\Permissions::can('customers', 'delete');
    }

    public static function canDeleteAny(): bool
    {
        return \App\Support\Permissions::can('customers', 'delete');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(2)->schema([
                Forms\Components\TextInput::make('name')->required()->maxLength(120),
                Forms\Components\TextInput::make('email')->email(),
                Forms\Components\Select::make('customer_group_id')->label('Customer group')->relationship('group', 'name')->native(false)
                    ->placeholder('Normal price')->visible(fn () => \App\Models\CustomerGroup::exists())
                    ->helperText('Sets the price in New sale and POS.'),
                // Field sales (v1.32.0): দোকানের নাম/ঠিকানা — SR-এর অর্ডার এই ঠিকানায় যায়
                Forms\Components\TextInput::make('business_name')->label('Shop / business name')->maxLength(150)->visible(fn () => \App\Services\FieldSales\FieldSales::on()),
                Forms\Components\TextInput::make('address')->label('Shop address')->maxLength(255)->visible(fn () => \App\Services\FieldSales\FieldSales::on()),
                Forms\Components\TextInput::make('bin')->label('BIN (VAT registration)')->maxLength(20)->visible(fn () => \App\Services\Vat\Mushak::on())
                    ->helperText('For business buyers: shown on the Mushak 6.3 tax invoice.'),
                Forms\Components\TextInput::make('loyalty_points')->label('Loyalty points')->numeric()->integer()->minValue(0)->maxValue(10000000)
                    ->helperText('Customer can convert these to wallet money from their account.')
                    ->visible(fn () => \App\Support\Modules::enabled('wallet')),
                Forms\Components\Textarea::make('notes')->rows(3)->columnSpanFull()->helperText('শুধু স্টাফ দেখবে'),
            ]),
        ]);
    }

    public static function baseQuery(Builder $query): Builder
    {
        return $query->select('customers.*')
            ->selectSub(fn ($q) => $q->from('orders')->whereColumn('orders.customer_id', 'customers.id')->selectRaw('max(created_at)'), 'last_order_at');
    }

    public static function successRatio(Customer $c): ?int
    {
        $decided = (int) $c->delivered_orders + (int) $c->returned_orders;

        return $decided ? (int) round($c->delivered_orders / $decided * 100) : null;
    }

    public static function customerCell(Customer $c): HtmlString
    {
        $palette = [\App\Services\Theme\ThemeColors::adminBrand(), '#2D7FE0', '#1E9E57', '#6B45D8', '#E08A00', '#D5265B', '#0E8C8C'];
        $color = $palette[$c->id % count($palette)];
        $initial = mb_strtoupper(mb_substr(trim((string) $c->name) ?: '?', 0, 1));

        return new HtmlString('<span class="nr-cust"><i style="background:'.$color.'">'.e($initial).'</i><span><b class="nr-bn">'.e($c->name).'</b>'
            .($c->email ? '<small>'.e($c->email).'</small>' : '<small class="muted">'.($c->user_id ? 'Registered' : 'Guest').'</small>').'</span></span>');
    }

    public static function successCell(Customer $c): HtmlString
    {
        $r = static::successRatio($c);
        if ($r === null) {
            return new HtmlString('<span class="nr-dash-empty">—</span>');
        }
        $tone = $r >= 80 ? 'green' : ($r >= 50 ? 'amber' : 'red');

        return new HtmlString('<span class="nr-success t-'.$tone.'"><span class="bar"><span style="width:'.$r.'%"></span></span><b>'.$r.'%</b></span>');
    }

    public static function riskPill(Customer $c): HtmlString
    {
        if ($c->is_blocked) {
            return new HtmlString('<span class="nr-pill st-cancelled" title="'.e($c->block_reason).'">Blocked</span>');
        }
        [$label, $class] = match ($c->last_risk_level) {
            'safe' => ['Safe', 'st-delivered'],
            'caution' => ['Caution', 'st-pending'],
            'risky' => ['Risky', 'st-cancelled'],
            default => ['New', 'st-on_hold'],
        };

        return new HtmlString('<span class="nr-pill '.$class.'">'.$label.'</span>');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => static::baseQuery($query))
            ->paginated([10, 25, 50, 100])->defaultPaginationPageOption(10)
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Customer')->html()
                    ->formatStateUsing(fn ($state, Customer $r) => static::customerCell($r))
                    ->searchable(['name', 'phone', 'email']),
                Tables\Columns\TextColumn::make('phone')->label('Phone')->extraAttributes(['class' => 'nr-col-phone']),
                Tables\Columns\TextColumn::make('group.name')->label('Group')->badge()->color('gray')->placeholder('—')
                    ->visible(fn () => \App\Models\CustomerGroup::exists()),
                Tables\Columns\TextColumn::make('total_orders')->label('Orders')->alignCenter()->sortable()->extraAttributes(['class' => 'nr-col-amt']),
                Tables\Columns\TextColumn::make('delivered_orders')->label('Del. / Ret.')->tooltip('Delivered / Returned')->alignCenter()->html()
                    ->formatStateUsing(fn ($state, Customer $r) => new HtmlString('<span class="nr-dr"><b>'.(int) $r->delivered_orders.'</b> / <em>'.(int) $r->returned_orders.'</em></span>')),
                Tables\Columns\TextColumn::make('success')->label('Success')->html()
                    ->state(fn (Customer $r) => static::successCell($r)),
                Tables\Columns\TextColumn::make('total_spent')->label('Total Spent')->sortable()
                    ->formatStateUsing(fn ($state) => '৳ '.\App\Services\Report\DashboardData::bdt((float) $state))->extraAttributes(['class' => 'nr-col-amt']),
                Tables\Columns\TextColumn::make('last_order_at')->label('Last Order')->html()->sortable()
                    ->formatStateUsing(fn ($state) => $state ? new HtmlString(e(\Carbon\Carbon::parse($state)->format('M j, Y')).'<span class="nr-sub-line muted">'.e(\Carbon\Carbon::parse($state)->diffForHumans()).'</span>') : '—'),
                Tables\Columns\TextColumn::make('last_risk_level')->label('Risk / Status')->html()->alignCenter()
                    ->state(fn (Customer $r) => static::riskPill($r)),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('View'),
                Tables\Actions\Action::make('orders')->iconButton()->icon('heroicon-o-shopping-cart')->color('gray')->tooltip('Orders')
                    ->url(fn (Customer $r) => OrderResource::getUrl().'?q='.$r->phone),
                Tables\Actions\Action::make('ledger')->iconButton()->icon('heroicon-o-book-open')->color('gray')->tooltip('Ledger')
                    ->url(fn (Customer $r) => \App\Filament\Pages\Ledgers\CustomerLedger::getUrl(['party' => $r->id])),
                Tables\Actions\Action::make('whatsapp')->iconButton()->icon('heroicon-o-chat-bubble-oval-left-ellipsis')->color('success')->tooltip('WhatsApp')
                    ->url(fn (Customer $r) => 'https://wa.me/88'.$r->phone)->openUrlInNewTab(),
                self::blockAction()->iconButton()->tooltip(fn (Customer $r) => $r->is_blocked ? 'Unblock' : 'Block'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns)
            ->bulkActions([
                Tables\Actions\BulkAction::make('exportCsv')->label('Export CSV')->icon('heroicon-o-arrow-down-tray')
                    ->action(fn (\Illuminate\Database\Eloquent\Collection $records) => \App\Filament\Resources\CustomerResource\Pages\ListCustomers::csv(Customer::query()->whereKey($records->modelKeys()))),
            ]);
    }

    public static function blockAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('toggleBlock')
            ->label(fn (Customer $r) => $r->is_blocked ? 'Unblock' : 'Block')
            ->icon(fn (Customer $r) => $r->is_blocked ? 'heroicon-o-lock-open' : 'heroicon-o-no-symbol')
            ->color(fn (Customer $r) => $r->is_blocked ? 'gray' : 'danger')
            ->requiresConfirmation()
            ->form(fn (Customer $r) => $r->is_blocked ? [] : [Forms\Components\TextInput::make('reason')->required()->maxLength(255)])
            ->action(function (Customer $r, array $data) {
                if ($r->is_blocked) {
                    $r->update(['is_blocked' => false, 'block_reason' => null]);
                    BlockedEntry::where('type', 'phone')->where('value', $r->phone)->delete();
                } else {
                    $r->update(['is_blocked' => true, 'block_reason' => $data['reason']]);
                    BlockedEntry::firstOrCreate(['type' => 'phone', 'value' => $r->phone], ['reason' => $data['reason'], 'blocked_by' => auth()->id()]);
                }
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            // দোকানের হিসাবের কার্ড (v1.36.0)
            Infolists\Components\ViewEntry::make('account_summary')->hiddenLabel()->columnSpanFull()
                ->view('filament.party.customer-summary')
                ->state(fn (Customer $r) => \App\Services\Payments\CustomerPayments::summary($r)),
            Infolists\Components\Section::make('Details')->collapsible()->columns(4)->schema([
                Infolists\Components\TextEntry::make('name'),
                Infolists\Components\TextEntry::make('phone')->copyable()->url(fn (Customer $r) => 'tel:'.$r->phone),
                Infolists\Components\TextEntry::make('email')->placeholder('—'),
                Infolists\Components\TextEntry::make('created_at')->label('First order')->date('d M Y'),
                Infolists\Components\TextEntry::make('total_orders'),
                Infolists\Components\TextEntry::make('delivered_orders'),
                Infolists\Components\TextEntry::make('returned_orders'),
                Infolists\Components\TextEntry::make('total_spent')->money('BDT'),
                Infolists\Components\IconEntry::make('is_blocked')->boolean(),
                Infolists\Components\TextEntry::make('block_reason')->placeholder('—'),
                Infolists\Components\TextEntry::make('notes')->placeholder('—')->columnSpan(2),
            ]),
        ]);
    }

    public static function getRelations(): array
    {
        // কাস্টমার প্রোফাইল (v1.36.0): দোকানের বিক্রি, অনলাইন অর্ডার, ফেরত, টাকা, স্টেটমেন্ট
        return [
            RelationManagers\SalesRelationManager::class,
            OrdersRelationManager::class,
            RelationManagers\ReturnsRelationManager::class,
            RelationManagers\PaymentsRelationManager::class,
            RelationManagers\StatementRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomers::route('/'),
            'view' => Pages\ViewCustomer::route('/{record}'),
            'edit' => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }
}
