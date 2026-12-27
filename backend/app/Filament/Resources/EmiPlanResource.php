<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EmiPlanResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Customer;
use App\Models\EmiPlan;
use App\Models\Order;
use App\Services\Due\DueBook;
use App\Services\Emi\Emi;
use App\Services\Settings\SettingsRepository;
use App\Support\Permissions;
use App\Support\Phone;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/** কিস্তির চুক্তি (মডিউল emi) */
class EmiPlanResource extends Resource
{
    protected static ?string $model = EmiPlan::class;
    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $modelLabel = 'EMI';
    protected static ?string $pluralModelLabel = 'EMI';
    protected static ?string $slug = 'emi';
    protected static ?string $recordTitleAttribute = 'plan_no';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Emi::on() && Permissions::canOpen(static::class);
    }

    public static function canEdit($record): bool
    {
        return false; // View পেজের "Edit details" থেকে
    }

    /** কিস্তি করা যায় এমন বাকি বিল */
    public static function bills(?string $phone): Collection
    {
        $c = ($p = Phone::normalize((string) $phone)) ? Customer::where('phone', $p)->first() : null;

        return $c ? DueBook::billsOf($c)->whereNotIn('id', EmiPlan::where('customer_id', $c->id)->pluck('order_id')->all())->values() : collect();
    }

    public static function form(Form $form): Form
    {
        $s = app(SettingsRepository::class);

        return $form->schema([
            Forms\Components\Section::make('Bill')->columns(2)->description('First make the sale in POS or Sales and take the down payment there. The rest of that bill becomes the instalments.')->schema([
                Forms\Components\TextInput::make('phone')->label('Customer mobile')->tel()->required()->live(debounce: 600)->maxLength(20)->placeholder('01XXXXXXXXX')
                    ->afterStateUpdated(fn ($state, Set $set) => $set('order_id', self::bills($state)->first()?->id)),
                Forms\Components\Select::make('order_id')->label('Bill')->required()->live()->placeholder('Choose the bill')
                    ->options(fn (Get $get) => self::bills($get('phone'))->mapWithKeys(fn (Order $o) => [$o->id => '#'.$o->order_no.' · '.$o->created_at->format('d M').' · left '.Ui::money($o->posDue())])->all())
                    ->helperText(fn (Get $get) => ($o = self::bill($get)) ? $o->name.' · bill '.Ui::money($o->total).', paid '.Ui::money(max(0, (float) $o->total - $o->posDue())) : (filled($get('phone')) ? 'No bill with due for this number.' : null)),
                Forms\Components\TextInput::make('months')->label('Months')->integer()->minValue(2)->maxValue(Emi::MAX_MONTHS)->default(6)->required()->live(debounce: 500)
                    ->helperText(fn (Get $get) => ($o = self::bill($get)) && (int) $get('months') >= 2 ? 'About '.Ui::money(round($o->posDue() / (int) $get('months'), 2)).' each month' : null),
                Forms\Components\DatePicker::make('first')->label('First instalment on')->native(false)->displayFormat('d M Y')->minDate(today())->default(today()->addMonthNoOverflow())->required()->helperText('Then the same day every month.'),
                Forms\Components\TextInput::make('late_fee')->label('Fine for a late instalment')->numeric()->minValue(0)->maxValue(100000)->prefix('৳')->default($s->get(Emi::LATE_FEE, 0))->required()->helperText('Once for each late instalment. 0 = no fine.'),
                Forms\Components\TextInput::make('grace_days')->label('Days allowed after the date')->integer()->minValue(0)->maxValue(60)->default($s->get(Emi::GRACE, 5))->required(),
            ]),
            ...self::people(),
        ]);
    }

    public static function people(): array
    {
        return [
            Forms\Components\Section::make('Customer and guarantor')->columns(2)->schema([
                Forms\Components\TextInput::make('customer_nid')->label('Customer NID number')->maxLength(30)->columnSpanFull(),
                Forms\Components\TextInput::make('guarantor_name')->maxLength(120),
                Forms\Components\TextInput::make('guarantor_phone')->tel()->maxLength(20),
                Forms\Components\TextInput::make('guarantor_relation')->label('Relation with the customer')->maxLength(60)->placeholder('Brother'),
                Forms\Components\TextInput::make('guarantor_nid')->label('Guarantor NID number')->maxLength(30),
                Forms\Components\TextInput::make('guarantor_address')->maxLength(300)->columnSpanFull(),
            ]),
            Forms\Components\Section::make('Papers')->schema([
                Forms\Components\FileUpload::make('photos')->label('NID, photo, cheque')->multiple()->maxFiles(8)->disk('local')->directory('emi')->visibility('private')->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])->maxSize(5120)
                    ->helperText('Up to 8 pictures or PDFs. Kept private: only staff who can open EMI see them.'),
                Forms\Components\Textarea::make('note')->rows(2)->maxLength(500),
            ]),
        ];
    }

    private static function bill(Get $get): ?Order
    {
        return $get('order_id') ? self::bills($get('phone'))->firstWhere('id', (int) $get('order_id')) : null;
    }

    public static function table(Table $table): Table
    {
        $s = fn (EmiPlan $r) => app(Emi::class)->status($r);

        return $table->defaultSort('id', 'desc')->recordUrl(fn (EmiPlan $r) => static::getUrl('view', ['record' => $r]))->columns([
            Tables\Columns\TextColumn::make('plan_no')->label('EMI')->weight('bold')->description(fn (EmiPlan $r) => 'Bill #'.$r->order?->order_no),
            Tables\Columns\TextColumn::make('customer.name')->label('Customer')->description(fn (EmiPlan $r) => $r->customer?->phone),
            Tables\Columns\TextColumn::make('financed')->label('On EMI')->alignEnd()->formatStateUsing(fn ($state) => Ui::money($state))->description(fn (EmiPlan $r) => $r->months.' months'),
            Tables\Columns\TextColumn::make('left')->label('Left')->alignEnd()->state(fn (EmiPlan $r) => Ui::money($s($r)['due'])),
            Tables\Columns\TextColumn::make('next')->label('Next')->state(fn (EmiPlan $r) => ($n = $s($r)['next']) ? $n['i']->due_date->format('M j, Y') : '—')->description(fn (EmiPlan $r) => ($n = $s($r)['next']) ? Ui::money($n['left']) : null),
            Tables\Columns\TextColumn::make('state')->label('Status')->html()->state(function (EmiPlan $r) use ($s) {
                $x = $s($r);

                return Ui::pill($x['state'] === 'late' ? $x['late'].' late' : Emi::STATES[$x['state']][0], Emi::STATES[$x['state']][1]);
            }),
        ])->actions([
            Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')->url(fn (EmiPlan $r) => static::getUrl('view', ['record' => $r])),
            Tables\Actions\Action::make('printPaper')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Agreement')->url(fn (EmiPlan $r) => route('admin.emi.print', $r->id))->openUrlInNewTab(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListEmiPlans::route('/'), 'create' => Pages\CreateEmiPlan::route('/create'), 'view' => Pages\ViewEmiPlan::route('/{record}')];
    }
}
