<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FixedAssetResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Account;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\FixedAsset;
use App\Models\Supplier;
use App\Services\Accounting\FixedAssets;
use App\Support\Branches;
use App\Support\Modules;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Exceptions\Halt;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use RuntimeException;

/** Accounts → Fixed assets (মডিউল fixed_assets): তালিকা, অবচয়, সাপ্লায়ারের বাকি, বিক্রি/বাতিল */
class FixedAssetResource extends Resource
{
    protected static ?string $model = FixedAsset::class;
    protected static ?string $slug = 'fixed-assets';
    protected static ?string $navigationIcon = 'heroicon-o-building-library';
    protected static ?string $navigationLabel = 'Fixed assets';
    protected static ?string $modelLabel = 'asset';
    protected static ?string $recordTitleAttribute = 'name';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return FixedAssets::on() && Permissions::canOpen(static::class);
    }

    public static function canCreate(): bool
    {
        return FixedAssets::on() && Permissions::can('fixed_assets', 'create');
    }

    public static function canEdit($record): bool
    {
        return FixedAssets::on() && Permissions::can('fixed_assets', 'edit');
    }

    public static function canDelete($record): bool
    {
        return FixedAssets::on() && Permissions::can('fixed_assets', 'delete');
    }

    public static function form(Form $form): Form
    {
        $new = fn (string $operation) => $operation === 'create';
        $with = fn (string $w) => fn (Get $get, string $operation) => $operation === 'create' && $get('bought_with') === $w;
        $suggest = function (Get $get, Set $set) {
            if ($get('bought_with') === FixedAsset::OPENING && $get('purchase_date') && $get('book_date')) {
                $set('opening_depreciation', FixedAssets::usedUp((float) $get('cost'), (float) $get('salvage'), (float) $get('life_years'), $get('purchase_date'), $get('book_date')));
            }
        };

        return $form->schema([
            Forms\Components\Section::make('What is it?')->columns(2)->schema([
                Forms\Components\TextInput::make('name')->required()->maxLength(150)->placeholder('e.g. Display counter, Laptop, Delivery bike'),
                Forms\Components\Select::make('category')->label('Type')->options(FixedAsset::CATEGORIES)->required()->native(false),
                Forms\Components\TextInput::make('serial')->label('Serial / registration number')->maxLength(100),
                Forms\Components\Select::make('employee_id')->label('Who has it')->searchable()->placeholder('Shop (nobody in particular)')
                    ->options(fn () => Employee::where('status', 'active')->orderBy('name')->pluck('name', 'id'))->visible(fn () => Modules::enabled('hrm')),
                Forms\Components\Select::make('branch_id')->label('Branch')->options(fn () => Branch::whereIn('id', Branches::allowedIds(auth()->user()) ?? Branch::pluck('id'))->orderBy('name')->pluck('name', 'id'))
                    ->default(fn () => Branches::currentId())->required()->visible(fn (string $operation) => $operation === 'create' && Branches::enabled()),
                Forms\Components\Textarea::make('note')->rows(2)->maxLength(1000)->columnSpanFull(),
            ]),
            Forms\Components\Section::make('How was it bought?')->columns(2)->visible($new)->schema([
                Forms\Components\Radio::make('bought_with')->hiddenLabel()->options(FixedAsset::BOUGHT)->default(FixedAsset::MONEY)->required()->live()->afterStateUpdated($suggest)->columnSpanFull(),
                Forms\Components\DatePicker::make('purchase_date')->label('Bought on')->native(false)->required()->maxDate(today())->default(today())->displayFormat('d M Y')->live()->afterStateUpdated($suggest),
                Forms\Components\TextInput::make('cost')->label('Price')->numeric()->minValue(0.01)->required()->prefix('৳')->live(onBlur: true)->afterStateUpdated($suggest),
                Forms\Components\Select::make('account_id')->label('Paid from')->options(fn () => Account::cashBankOptions())->required($with(FixedAsset::MONEY))->visible($with(FixedAsset::MONEY)),
                Forms\Components\Select::make('supplier_id')->label('Supplier')->searchable()->options(fn () => Supplier::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->required($with(FixedAsset::SUPPLIER))->visible($with(FixedAsset::SUPPLIER))->helperText('Pay later from this list: "Pay supplier".'),
                Forms\Components\DatePicker::make('book_date')->label('Start in the books on')->native(false)->maxDate(today())->default(today())->displayFormat('d M Y')->required($with(FixedAsset::OPENING))
                    ->visible($with(FixedAsset::OPENING))->live()->afterStateUpdated($suggest)->helperText('No money moves: it is added to your opening balance.'),
            ]),
            Forms\Components\Section::make('Depreciation')->columns(2)
                ->description('The price is spread evenly over its life and goes to the books when each month ends. The month of purchase counts as a full month.')->schema([
                    Forms\Components\TextInput::make('life_years')->label('How many years will it last?')->numeric()->minValue(0)->maxValue(100)->step(0.25)->default(5)->required()->live(onBlur: true)
                        ->afterStateUpdated($suggest)->helperText('0 = no depreciation (land).'),
                    Forms\Components\TextInput::make('salvage')->label('Value at the end')->numeric()->minValue(0)->default(0)->prefix('৳')->live(onBlur: true)->afterStateUpdated($suggest)->helperText('What you could still sell it for.'),
                    Forms\Components\TextInput::make('opening_depreciation')->label('Depreciation before that date')->numeric()->minValue(0)->prefix('৳')->visible($with(FixedAsset::OPENING))
                        ->helperText('Worked out from the dates. Change it if your old books say something else.'),
                    Forms\Components\Placeholder::make('monthly')->label('Every month')->content(function (Get $get, ?FixedAsset $record) {
                        $n = (float) $get('life_years') * 12;
                        $base = (float) ($record?->cost ?? $get('cost')) - (float) $get('salvage');

                        return $n >= 1 && $base > 0 ? 'About '.Ui::money(round($base / $n, 2)) : '—';
                    }),
                ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        $can = fn (string $a) => Permissions::can('fixed_assets', $a);

        return $table->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Asset')->weight('bold')->wrap()->description(fn (FixedAsset $a) => $a->asset_no.($a->serial ? ' · '.$a->serial : '')),
                Tables\Columns\TextColumn::make('category')->label('Type')->formatStateUsing(fn (string $state) => FixedAsset::CATEGORIES[$state] ?? $state)->visibleFrom('md')
                    ->description(fn (FixedAsset $a) => $a->employee ? 'With '.$a->employee->name : null),
                Tables\Columns\TextColumn::make('purchase_date')->label('Bought on')->date('M j, Y')->sortable()->visibleFrom('lg'),
                Tables\Columns\TextColumn::make('cost')->label('Price')->sortable()->formatStateUsing(fn ($state) => Ui::money($state)),
                Tables\Columns\TextColumn::make('accumulated')->label('Depreciation')->formatStateUsing(fn ($state) => Ui::money($state))->visibleFrom('md'),
                Tables\Columns\TextColumn::make('value')->label('Book value')->weight('bold')->state(fn (FixedAsset $a) => $a->isActive() ? Ui::money($a->bookValue()) : '—'),
                Tables\Columns\TextColumn::make('status')->html()->state(fn (FixedAsset $a) => new HtmlString(Ui::pill(...FixedAsset::STATES[$a->status])->toHtml()
                    .($a->due() > 0 ? '<span class="nr-sub-line nr-due">Due '.e(Ui::money($a->due())).'</span>' : ''))),
            ])
            ->actions([
                Tables\Actions\Action::make('view')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Details')
                    ->modalHeading(fn (FixedAsset $a) => $a->asset_no.' — '.$a->name)->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (FixedAsset $a) => view('filament.partials.fixed-asset', ['a' => $a->load('depreciations', 'payments.account', 'supplier', 'account', 'employee', 'branch')])),
                Tables\Actions\EditAction::make()->iconButton()->tooltip('Edit'),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('pay')->label('Pay supplier')->icon('heroicon-o-banknotes')->visible(fn (FixedAsset $a) => $a->due() > 0 && $can('edit'))
                        ->modalDescription(fn (FixedAsset $a) => $a->supplier?->name.' — due '.Ui::money($a->due()))
                        ->fillForm(fn (FixedAsset $a) => ['amount' => $a->due(), 'paid_on' => today()])
                        ->form([
                            Forms\Components\TextInput::make('amount')->numeric()->minValue(0.01)->required()->prefix('৳'),
                            Forms\Components\Select::make('account_id')->label('Paid from')->options(fn () => Account::cashBankOptions())->required(),
                            Forms\Components\DatePicker::make('paid_on')->label('Date')->native(false)->maxDate(today())->required()->displayFormat('d M Y'),
                            Forms\Components\TextInput::make('reference')->label('Reference / cheque number')->maxLength(100),
                        ])
                        ->action(fn (FixedAsset $a, array $data) => self::run(fn ($s) => $s->paySupplier($a, (float) $data['amount'], (int) $data['account_id'], $data['paid_on'], $data['reference'] ?? null, auth()->user()), 'Payment saved')),
                    Tables\Actions\Action::make('sell')->label('Sold')->icon('heroicon-o-arrow-right-start-on-rectangle')->visible(fn (FixedAsset $a) => $a->isActive() && $can('edit'))
                        ->modalHeading(fn (FixedAsset $a) => 'Sell '.$a->name)->modalDescription(fn (FixedAsset $a) => 'Value in the books: '.Ui::money($a->bookValue()).'. The difference is booked as a gain or a loss.')
                        ->fillForm(['disposed_on' => today()])
                        ->form([
                            Forms\Components\TextInput::make('amount')->label('Sold for')->numeric()->minValue(0.01)->required()->prefix('৳'),
                            Forms\Components\Select::make('account_id')->label('Money received in')->options(fn () => Account::cashBankOptions())->required(),
                            Forms\Components\DatePicker::make('disposed_on')->label('Date')->native(false)->maxDate(today())->required()->displayFormat('d M Y'),
                            Forms\Components\TextInput::make('note')->label('Buyer / note')->maxLength(300),
                        ])
                        ->action(fn (FixedAsset $a, array $data) => self::run(fn ($s) => $s->dispose($a, $data['disposed_on'], (float) $data['amount'], (int) $data['account_id'], $data['note'] ?? null), 'Sale saved')),
                    Tables\Actions\Action::make('writeOff')->label('Broken, lost or thrown away')->icon('heroicon-o-x-circle')->visible(fn (FixedAsset $a) => $a->isActive() && $can('edit'))
                        ->modalHeading(fn (FixedAsset $a) => 'Write off '.$a->name)->modalDescription(fn (FixedAsset $a) => Ui::money($a->bookValue()).' that is still in the books becomes a loss.')
                        ->fillForm(['disposed_on' => today()])
                        ->form([
                            Forms\Components\DatePicker::make('disposed_on')->label('Date')->native(false)->maxDate(today())->required()->displayFormat('d M Y'),
                            Forms\Components\TextInput::make('note')->label('What happened?')->maxLength(300),
                        ])
                        ->action(fn (FixedAsset $a, array $data) => self::run(fn ($s) => $s->dispose($a, $data['disposed_on'], 0, null, $data['note'] ?? null), 'Written off')),
                    Tables\Actions\Action::make('undo')->label('Undo sale / write-off')->icon('heroicon-o-arrow-uturn-left')->visible(fn (FixedAsset $a) => ! $a->isActive() && $can('edit'))
                        ->requiresConfirmation()->modalDescription('The entry is reversed and the asset is in use again.')
                        ->action(fn (FixedAsset $a) => self::run(fn ($s) => $s->undoDispose($a), 'Undone')),
                    Tables\Actions\Action::make('remove')->label('Delete (entered by mistake)')->icon('heroicon-o-trash')->color('danger')->visible(fn () => $can('delete'))
                        ->requiresConfirmation()->modalDescription('Use this only for a wrong entry. The purchase, payments and every month of depreciation are reversed in the books. If the item was sold or broken, use the other options.')
                        ->action(fn (FixedAsset $a) => self::run(fn ($s) => $s->remove($a), 'Deleted — entries reversed')),
                ])->tooltip('More'),
            ]);
    }

    public static function run(callable $fn, ?string $ok = null): mixed
    {
        try {
            $r = $fn(app(FixedAssets::class));
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            throw new Halt;
        }
        $ok ? Notification::make()->title($ok)->success()->send() : null;

        return $r;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListFixedAssets::route('/'), 'create' => Pages\CreateFixedAsset::route('/create'), 'edit' => Pages\EditFixedAsset::route('/{record}/edit')];
    }
}
