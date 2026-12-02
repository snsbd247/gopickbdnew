<?php

namespace App\Filament\Resources;

use App\Filament\Resources\VendorResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\Vendor;
use App\Services\Marketplace\CommissionService;
use App\Services\Marketplace\VendorService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/** ভেন্ডর (ফেজ ১৫): অনুমোদন, কমিশন, পেমেন্টের তথ্য, ওয়ালেট, স্টেটমেন্ট */
class VendorResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'multivendor';

    protected static ?string $model = Vendor::class;
    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';
    protected static ?string $navigationLabel = 'Vendors';
    protected static ?string $slug = 'marketplace/vendors';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Group::make()->columnSpan(['lg' => 2])->schema([
                Forms\Components\Section::make('Shop')->columns(2)->schema([
                    Forms\Components\TextInput::make('shop_name')->required()->maxLength(120),
                    Forms\Components\TextInput::make('slug')->required()->alphaDash()->maxLength(140)->unique(ignoreRecord: true)
                        ->helperText('Shop page: /products?vendor={slug}')->visibleOn('edit'),
                    Forms\Components\TextInput::make('phone')->tel()->maxLength(20),
                    Forms\Components\TextInput::make('email')->email()->maxLength(191)->disabledOn('edit')
                        ->required(fn (string $operation) => $operation === 'create')->helperText('Vendor logs in with this email at /vendor'),
                    Forms\Components\TextInput::make('password')->password()->revealable()->minLength(8)->required()->visibleOn('create')->dehydrated(),
                    Forms\Components\TextInput::make('address')->maxLength(255)->columnSpanFull(),
                    Forms\Components\Textarea::make('description')->rows(3)->maxLength(2000)->columnSpanFull(),
                    Forms\Components\FileUpload::make('logo')->image()->directory('vendors')->maxSize(2048),
                    Forms\Components\Grid::make(1)->columnSpan(1)->schema([
                        Forms\Components\TextInput::make('nid')->label('NID')->maxLength(30),
                        Forms\Components\TextInput::make('trade_license')->maxLength(60),
                    ]),
                ]),
                Forms\Components\Section::make('Payout account')->columns(3)->schema([
                    Forms\Components\Select::make('payout_method')->options(Vendor::PAYOUT_METHODS),
                    Forms\Components\TextInput::make('payout_account')->label('Number / account no.')->maxLength(60),
                    Forms\Components\TextInput::make('payout_details')->label('Bank, branch, account name')->maxLength(191),
                ]),
            ]),
            Forms\Components\Group::make()->columnSpan(['lg' => 1])->schema([
                Forms\Components\Section::make('Status')->schema([
                    Forms\Components\Select::make('status')->options(Vendor::STATUSES)->required()->default('approved')
                        ->helperText('Only approved vendors can sell. Suspended vendors cannot log in and their products are hidden.'),
                    Forms\Components\Textarea::make('admin_note')->label('Note (vendor can see)')->rows(2)->maxLength(500),
                ]),
                Forms\Components\Section::make('Commission')->description('Empty = use the category rate, else the default in Marketplace settings. A product\'s own rate wins over all.')->schema([
                    Forms\Components\Select::make('commission_type')->options(CommissionService::TYPES)->placeholder('Default'),
                    Forms\Components\TextInput::make('commission_value')->numeric()->minValue(0)
                        ->required(fn (Forms\Get $get) => filled($get('commission_type'))),
                ]),
            ]),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'wallet'])->withCount('products')
                ->withSum(['earnings as pending_sum' => fn ($q) => $q->where('status', 'pending')], 'earning'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('shop_name')->label('Shop')->html()->sortable()
                    ->formatStateUsing(fn ($state, Vendor $r) => Ui::two($state, collect([$r->phone, $r->email])->filter()->implode(' · '))),
                Tables\Columns\TextColumn::make('status')->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill(Vendor::STATUSES[$state] ?? $state, match ($state) {
                        'approved' => 'green', 'pending' => 'amber', 'suspended' => 'red', default => 'gray'
                    }))->html(),
                Tables\Columns\TextColumn::make('products_count')->label('Products')->alignCenter()->sortable(),
                Tables\Columns\TextColumn::make('commission_value')->label('Commission')->alignCenter()
                    ->formatStateUsing(fn ($state, Vendor $r) => $r->commission_type ? ($r->commission_type === 'fixed' ? '৳'.(float) $state.'/unit' : (float) $state.'%') : 'Default')
                    ->placeholder('Default'),
                Tables\Columns\TextColumn::make('pending_sum')->label('Waiting')->alignEnd()->default(0)->formatStateUsing(fn ($state) => Ui::money($state))
                    ->tooltip('Earnings still in the holding period'),
                Tables\Columns\TextColumn::make('wallet.balance')->label('Wallet')->alignEnd()->html()
                    ->formatStateUsing(fn ($state) => '<b>'.e(Ui::money($state)).'</b>')->placeholder(Ui::money(0)),
                Tables\Columns\TextColumn::make('created_at')->label('Joined')->date('d M Y')->sortable()->alignCenter(),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')->iconButton()->icon('heroicon-o-check-badge')->color('success')->tooltip('Approve')
                    ->visible(fn (Vendor $r) => $r->status !== 'approved')->requiresConfirmation()
                    ->action(fn (Vendor $r) => self::status($r, 'approved')),
                Tables\Actions\Action::make('suspend')->iconButton()->icon('heroicon-o-no-symbol')->color('danger')->tooltip('Suspend / reject')
                    ->visible(fn (Vendor $r) => in_array($r->status, ['approved', 'pending'], true))
                    ->form([Forms\Components\Textarea::make('note')->label('Reason (vendor can see)')->required()->maxLength(500)])
                    ->action(fn (Vendor $r, array $data) => self::status($r, $r->status === 'pending' ? 'rejected' : 'suspended', $data['note'])),
                Tables\Actions\Action::make('wallet')->iconButton()->icon('heroicon-o-queue-list')->color('gray')->tooltip('Wallet & statement')
                    ->modalHeading(fn (Vendor $r) => 'Wallet — '.$r->shop_name)->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (Vendor $r) => view('filament.partials.wallet-history', [
                        'w' => app(\App\Services\Wallet\WalletService::class)->walletFor($r),
                        'tx' => app(\App\Services\Wallet\WalletService::class)->walletFor($r)->transactions()->with('creator')->latest('id')->limit(100)->get(),
                        'statement' => route('marketplace.statement', ['vendor' => $r->id]),
                    ])),
                Tables\Actions\Action::make('settle')->iconButton()->icon('heroicon-o-arrow-down-tray')->color('gray')->tooltip('Settle now (skip holding days)')
                    ->visible(fn (Vendor $r) => (float) $r->pending_sum != 0.0)->requiresConfirmation()
                    ->modalDescription('Moves all waiting earnings of this vendor into their wallet now, without waiting for the holding days.')
                    ->action(function (Vendor $r) {
                        app(VendorService::class)->settle($r, true);
                        Notification::make()->title('Settled to wallet')->success()->send();
                    }),
                Tables\Actions\EditAction::make()->iconButton(),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function status(Vendor $r, string $status, ?string $note = null): void
    {
        try {
            app(VendorService::class)->setStatus($r, $status, $note, auth()->user());
            Notification::make()->title('Vendor '.strtolower(Vendor::STATUSES[$status]))->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListVendors::route('/'),
            'create' => Pages\CreateVendor::route('/create'),
            'edit' => Pages\EditVendor::route('/{record}/edit'),
        ];
    }
}
