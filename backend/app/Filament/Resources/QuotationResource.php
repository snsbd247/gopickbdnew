<?php

namespace App\Filament\Resources;

use App\Filament\Resources\QuotationResource\Pages;
use App\Filament\Support\ProductPicker;
use App\Filament\Support\Ui;
use App\Models\Customer;
use App\Models\Quotation;
use App\Services\Quotation\Quotations;
use App\Services\Settings\SettingsRepository;
use App\Support\Permissions;
use App\Support\Phone;
use App\Support\Qty;
use App\Support\SalesChannels;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use RuntimeException;

/** Quotations (মডিউল quotations): লেখা, A4, SMS-এ লিংক, উত্তর, এক ক্লিকে Sale বা Order */
class QuotationResource extends Resource
{
    protected static ?string $model = Quotation::class;
    protected static ?string $slug = 'quotations';
    protected static ?string $navigationIcon = 'heroicon-o-document-text';
    protected static ?string $navigationLabel = 'Quotations';
    protected static ?string $modelLabel = 'quotation';
    protected static ?string $recordTitleAttribute = 'quote_no';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Quotations::on() && Permissions::canOpen(static::class);
    }

    public static function canCreate(): bool
    {
        return Quotations::on() && Permissions::can('quotations', 'create');
    }

    public static function canEdit($record): bool
    {
        return Quotations::on() && Permissions::can('quotations', 'edit') && $record->isOpen();
    }

    public static function canDelete($record): bool
    {
        return Permissions::can('quotations', 'delete') && $record->isOpen();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Customer')->columns(2)->schema([
                Forms\Components\TextInput::make('phone')->label('Customer phone')->tel()->required()->maxLength(20)->placeholder('01XXXXXXXXX')->live(onBlur: true)
                    ->rule(fn () => fn (string $a, $v, \Closure $fail) => Phone::normalize((string) $v) ?: $fail('Enter a valid mobile number.'))
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                        $c = ($p = Phone::normalize((string) $state)) ? Customer::where('phone', $p)->first() : null;
                        foreach ($c ? ['name', 'email', 'address'] : [] as $k) {
                            blank($get($k)) ? $set($k, $c->{$k}) : null;
                        }
                    }),
                Forms\Components\TextInput::make('name')->required()->maxLength(120),
                Forms\Components\TextInput::make('email')->email()->maxLength(191),
                Forms\Components\TextInput::make('address')->maxLength(500),
            ]),
            Forms\Components\Section::make('Products')->schema([
                Forms\Components\Repeater::make('items')->hiddenLabel()->columns(4)->minItems(1)->defaultItems(1)->addActionLabel('Add product')->reorderable(false)->live()
                    ->schema([
                        Forms\Components\Select::make('item')->label('Product')->searchable()->required()->columnSpan(3)->live()
                            ->getSearchResultsUsing(fn (string $search) => ProductPicker::search($search))
                            ->getOptionLabelUsing(fn (?string $value) => ProductPicker::label($value)),
                        Forms\Components\TextInput::make('qty')->label('Quantity')->numeric()->minValue(0.001)->default(1)->required()->live(onBlur: true),
                    ]),
            ]),
            Forms\Components\Section::make('Price and terms')->columns(2)->schema([
                Forms\Components\Group::make([
                    Forms\Components\TextInput::make('discount')->label('Discount')->numeric()->minValue(0)->prefix('৳')->live(onBlur: true),
                    Forms\Components\DatePicker::make('valid_until')->label('Valid until')->native(false)->required()->displayFormat('d M Y')
                        ->default(fn () => today()->addDays(app(Quotations::class)->validDays())->toDateString()),
                ]),
                Forms\Components\Placeholder::make('summary')->hiddenLabel()->content(fn (Get $get) => self::summary($get)),
                Forms\Components\Textarea::make('terms')->label('Terms (printed)')->rows(3)->maxLength(2000)
                    ->default(fn () => app(SettingsRepository::class)->get(Quotations::TERMS)),
                Forms\Components\Textarea::make('note')->label('Private note (customer does not see it)')->rows(3)->maxLength(500),
            ]),
        ])->columns(1);
    }

    /** ফর্মের লাইন → সার্ভিসের items */
    public static function items(?array $rows): array
    {
        return collect($rows)->filter(fn ($r) => ! empty($r['item']) && (float) ($r['qty'] ?? 0) > 0)->map(function ($r) {
            [$pid, $vid] = ProductPicker::parse($r['item']);

            return ['product_id' => $pid, 'variant_id' => $vid, 'qty' => (float) $r['qty']];
        })->values()->all();
    }

    private static function summary(Get $get): HtmlString
    {
        $items = self::items($get('items'));
        if (! $items) {
            return new HtmlString('<span style="color:#6b6470">Add products to see the total.</span>');
        }
        $q = app(Quotations::class)->quote($items, (float) $get('discount'), $get('phone'), auth()->user());
        $row = fn (string $k, float $v, string $s = '') => '<div style="display:flex;justify-content:space-between;gap:24px;'.$s.'"><span>'.e($k).'</span><span>'.($v < 0 ? '−' : '').'৳'.number_format(abs($v), 2).'</span></div>';
        $html = collect($q['lines'])->filter(fn ($l) => isset($l['line_total']))
            ->map(fn ($l) => $row($l['name'].($l['variant_label'] ? ' ('.$l['variant_label'].')' : '').' × '.Qty::label($l['qty'], $l['unit'] ?? null), (float) $l['line_total'], 'color:#4E4248'))->implode('');
        $html .= $row('Subtotal', $q['subtotal'], 'border-top:1px solid #ddd;margin-top:4px;padding-top:4px')
            .($q['discount'] > 0 ? $row('Discount', -$q['discount']) : '')
            .($q['vat'] > 0 && ! $q['vat_inclusive'] ? $row('VAT', $q['vat']) : '')
            .$row('Total', $q['total'], 'font-weight:700;font-size:1.1rem')
            .($q['errors'] ? '<p style="color:#B3261E;margin-top:6px">'.e(implode(' ', array_unique($q['errors']))).'</p>' : '');

        return new HtmlString('<div>'.$html.'</div>');
    }

    public static function table(Table $table): Table
    {
        $edit = fn (Quotation $q) => $q->isOpen() && Permissions::can('quotations', 'edit');

        return $table->defaultSort('id', 'desc')
            ->recordUrl(fn (Quotation $q) => static::canEdit($q) ? static::getUrl('edit', ['record' => $q]) : null)
            ->columns([
                Tables\Columns\TextColumn::make('quote_no')->label('No.')->weight('bold')->sortable()->description(fn (Quotation $q) => $q->created_at->format('M j, Y')),
                Tables\Columns\TextColumn::make('name')->label('Customer')->description(fn (Quotation $q) => $q->phone),
                Tables\Columns\TextColumn::make('items_list')->label('Products')->state(fn (Quotation $q) => collect($q->items)->take(2)
                    ->map(fn ($i) => $i['name'].' × '.Qty::label($i['qty'], $i['unit'] ?? null))->implode(', ').(count($q->items) > 2 ? ' +'.(count($q->items) - 2) : ''))->wrap()->visibleFrom('lg'),
                Tables\Columns\TextColumn::make('total')->sortable()->formatStateUsing(fn ($state) => Ui::money((float) $state))->weight('bold'),
                Tables\Columns\TextColumn::make('valid_until')->label('Valid until')->date('M j, Y')->sortable(),
                Tables\Columns\TextColumn::make('status')->html()->state(fn (Quotation $q) => new HtmlString(Ui::pill(...Quotation::STATES[$q->state()])->toHtml()
                    .($q->order ? '<span class="nr-sub-line muted">'.e($q->order->order_no).'</span>' : ''))),
            ])
            ->actions([
                Tables\Actions\Action::make('print')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print A4')
                    ->url(fn (Quotation $q) => route('admin.quotations.print', $q->id))->openUrlInNewTab(),
                Tables\Actions\Action::make('send')->iconButton()->icon('heroicon-o-paper-airplane')->color('primary')->tooltip('Send to customer')
                    ->visible(fn (Quotation $q) => $edit($q) && $q->state() !== Quotation::EXPIRED)
                    ->modalHeading(fn (Quotation $q) => 'Send '.$q->quote_no)->modalSubmitActionLabel('Send')
                    ->fillForm(fn (Quotation $q) => ['sms' => true, 'text' => app(Quotations::class)->smsText($q), 'link' => $q->publicUrl()])
                    ->form([
                        Forms\Components\Toggle::make('sms')->label('Send this SMS now')->live()->helperText('Off: only marks it as sent — share the link yourself (WhatsApp, Messenger, email).'),
                        Forms\Components\Textarea::make('text')->label('SMS')->rows(3)->disabled()->visible(fn (Get $get) => $get('sms')),
                        Forms\Components\TextInput::make('link')->readOnly()->extraInputAttributes(['onclick' => 'this.select()']),
                    ])
                    ->action(fn (Quotation $q, array $data) => self::run(fn () => app(Quotations::class)->send($q, (bool) $data['sms']), $data['sms'] ? 'SMS queued' : 'Marked as sent')),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('toSale')->label('Make a sale (invoice)')->icon('heroicon-o-receipt-percent')
                        ->visible(fn (Quotation $q) => $edit($q) && ! SalesChannels::blocked(SaleResource::class) && SaleResource::canCreate())
                        ->url(fn (Quotation $q) => SaleResource::getUrl('create', ['quotation' => $q->id])),
                    Tables\Actions\Action::make('toOrder')->label('Make an order (delivery)')->icon('heroicon-o-shopping-cart')
                        ->visible(fn (Quotation $q) => $edit($q) && SalesChannels::online() && OrderResource::canCreate())
                        ->url(fn (Quotation $q) => OrderResource::getUrl('create', ['quotation' => $q->id])),
                    Tables\Actions\Action::make('accepted')->label('Customer accepted')->icon('heroicon-o-check')
                        ->visible(fn (Quotation $q) => $edit($q) && $q->status !== Quotation::ACCEPTED)
                        ->action(fn (Quotation $q) => self::run(fn () => app(Quotations::class)->answer($q, true, auth()->user()), 'Saved')),
                    Tables\Actions\Action::make('rejected')->label('Customer rejected')->icon('heroicon-o-x-mark')
                        ->visible(fn (Quotation $q) => $edit($q) && $q->status !== Quotation::REJECTED)
                        ->action(fn (Quotation $q) => self::run(fn () => app(Quotations::class)->answer($q, false, auth()->user()), 'Saved')),
                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make(),
                ])->tooltip('More'),
            ]);
    }

    private static function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->title($ok)->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListQuotations::route('/'), 'create' => Pages\CreateQuotation::route('/create'), 'edit' => Pages\EditQuotation::route('/{record}/edit')];
    }
}
