<?php

namespace App\Filament\Resources;

use App\Filament\Resources\JournalEntryResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\Ledger;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** ভাউচার / জার্নাল এন্ট্রি (ফেজ ১০): Journal, Payment, Receipt, Contra (হাতে) + অটো-এন্ট্রি দেখা */
class JournalEntryResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'accounting';

    protected static ?string $model = JournalEntry::class;
    protected static ?string $navigationIcon = 'heroicon-o-document-text';
    protected static ?string $modelLabel = 'voucher';
    protected static ?string $slug = 'accounting/vouchers';
    protected static bool $shouldRegisterNavigation = false;

    public static function accountOptions(): array
    {
        return Account::postable()->orderBy('code')->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all();
    }

    public static function form(Form $form): Form
    {
        $sum = fn (Get $get, string $col) => collect($get('lines') ?? [])->sum(fn ($l) => (float) ($l[$col] ?? 0));

        return $form->schema([
            Forms\Components\Section::make()->columns(3)->schema([
                Forms\Components\Select::make('type')->label('Voucher type')->required()->default(request()->query('type', 'journal'))
                    ->options(array_intersect_key(JournalEntry::TYPES, array_flip(JournalEntry::MANUAL)))
                    ->disabledOn('edit')
                    ->helperText('Payment: money out of cash/bank · Receipt: money in · Contra: cash ↔ bank · Journal: anything else'),
                Forms\Components\DatePicker::make('entry_date')->label('Date')->required()->default(now())->native(false)->maxDate(now()->addDay()),
                Forms\Components\TextInput::make('narration')->maxLength(500)->placeholder('What is this for?'),
            ]),
            Forms\Components\Repeater::make('lines')->label('Lines')->required()->minItems(2)->defaultItems(2)->columns(12)
                ->addActionLabel('Add line')->reorderable(false)
                ->schema([
                    Forms\Components\Select::make('account_id')->label('Account')->options(fn () => self::accountOptions())->searchable()->required()->live()->columnSpan(5),
                    // বেছে নেয়া অ্যাকাউন্টে ডেবিট/ক্রেডিট মানে কী, ঘরের নিচে সহজ ভাষায়
                    Forms\Components\TextInput::make('debit')->numeric()->minValue(0)->prefix('৳')->live(onBlur: true)->columnSpan(2)
                        ->helperText(fn (Get $get) => ($a = $get('account_id') ? \App\Models\Account::find($get('account_id')) : null) ? $a->sideWords()['debit'] : null),
                    Forms\Components\TextInput::make('credit')->numeric()->minValue(0)->prefix('৳')->live(onBlur: true)->columnSpan(2)
                        ->helperText(fn (Get $get) => ($a = $get('account_id') ? \App\Models\Account::find($get('account_id')) : null) ? $a->sideWords()['credit'] : null),
                    Forms\Components\TextInput::make('memo')->maxLength(255)->columnSpan(3),
                ]),
            Forms\Components\Placeholder::make('totals')->label('')
                ->content(function (Get $get) use ($sum) {
                    $d = $sum($get, 'debit');
                    $c = $sum($get, 'credit');
                    $ok = abs($d - $c) < 0.01 && $d > 0;

                    return new HtmlString('<b>Debit '.e(Ui::money($d)).' · Credit '.e(Ui::money($c)).'</b> '
                        .($ok ? Ui::pill('Balanced', 'green')->toHtml() : Ui::pill('Difference '.Ui::money(abs($d - $c)), 'red')->toHtml()));
                }),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['lines.account', 'creator']))
            ->defaultSort('entry_date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('entry_no')->label('Voucher')->searchable()->html()
                    ->formatStateUsing(fn ($state, JournalEntry $r) => new HtmlString('<span class="nr-mono">'.e($state).'</span><span class="nr-sub-line muted">'.e($r->entry_date->format('M j, Y')).'</span>')),
                Tables\Columns\TextColumn::make('type')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill(JournalEntry::TYPES[$state] ?? $state, match ($state) {
                        'payment' => 'red', 'receipt' => 'green', 'contra' => 'blue', 'auto' => 'gray', 'opening', 'closing' => 'violet', default => 'amber',
                    })),
                Tables\Columns\TextColumn::make('narration')->wrap()->limit(70)->searchable()->placeholder('—')->html()
                    ->formatStateUsing(fn ($state, JournalEntry $r) => new HtmlString(e($state).($r->is_reversed ? ' '.Ui::pill('Reversed', 'red')->toHtml() : '').($r->reversal_of_id ? ' '.Ui::pill('Reversal', 'gray')->toHtml() : ''))),
                Tables\Columns\TextColumn::make('accounts')->label('Accounts')->visibleFrom('2xl')->wrap()
                    ->state(fn (JournalEntry $r) => $r->lines->map(fn ($l) => $l->account?->name)->unique()->take(3)->implode(', ')),
                Tables\Columns\TextColumn::make('total')->alignEnd()->sortable()->formatStateUsing(fn ($state) => Ui::money($state)),
            ])
            ->actions([
                Tables\Actions\Action::make('view')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('View')
                    ->modalHeading(fn (JournalEntry $r) => (JournalEntry::TYPES[$r->type] ?? 'Entry').' '.$r->entry_no)
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (JournalEntry $r) => view('filament.partials.journal-entry', ['e' => $r->load('lines.account', 'lines.supplier', 'creator')])),
                Tables\Actions\EditAction::make()->iconButton()->tooltip('Edit')
                    ->visible(fn (JournalEntry $r) => self::editable($r)),
                Tables\Actions\Action::make('print')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print (A4)')
                    ->url(fn (JournalEntry $r) => route('admin.print', ['type' => 'voucher', 'id' => $r->id]), shouldOpenInNewTab: true),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('reverse')->label('Reverse (correcting entry)')->icon('heroicon-o-arrow-uturn-left')
                        ->visible(fn (JournalEntry $r) => $r->isManual() && ! $r->is_reversed && ! $r->reversal_of_id)
                        ->requiresConfirmation()->modalDescription('Posts an opposite entry dated today. Use this for entries in a locked period.')
                        ->action(function (JournalEntry $r) {
                            try {
                                app(Ledger::class)->reverse($r, 'by '.auth()->user()?->name);
                                Notification::make()->title('Reversal posted')->success()->send();
                            } catch (AccountingException $e) {
                                Notification::make()->title($e->getMessage())->danger()->send();
                            }
                        }),
                    Tables\Actions\Action::make('delete')->label('Delete')->icon('heroicon-o-trash')->color('danger')
                        ->authorize(fn () => \App\Support\Permissions::can('vouchers', 'delete'))
                        ->visible(fn (JournalEntry $r) => self::editable($r))->requiresConfirmation()
                        ->action(function (JournalEntry $r) {
                            try {
                                app(Ledger::class)->delete($r);
                                Notification::make()->title('Voucher deleted')->success()->send();
                            } catch (AccountingException $e) {
                                Notification::make()->title($e->getMessage())->danger()->send();
                            }
                        }),
                ])->icon('heroicon-m-ellipsis-vertical')->color('gray')->tooltip('More'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function editable(JournalEntry $r): bool
    {
        try {
            app(Ledger::class)->assertEditable($r);

            return true;
        } catch (AccountingException) {
            return false;
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListJournalEntries::route('/'),
            'create' => Pages\CreateJournalEntry::route('/create'),
            'edit' => Pages\EditJournalEntry::route('/{record}/edit'),
        ];
    }
}
