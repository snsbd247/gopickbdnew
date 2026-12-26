<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RepairJobResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Customer;
use App\Models\RepairJob;
use App\Models\RepairPayment;
use App\Models\User;
use App\Services\Repair\Repairs;
use App\Services\Sales\StoreSales;
use App\Support\Permissions;
use App\Support\Phone;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/** Service → Repair jobs (মডিউল repairs): জব কার্ড; বিস্তারিত কাজ View পাতায় */
class RepairJobResource extends Resource
{
    protected static ?string $model = RepairJob::class;
    protected static ?string $slug = 'repair-jobs';
    protected static ?string $navigationIcon = 'heroicon-o-wrench-screwdriver';
    protected static ?string $navigationLabel = 'Repair jobs';
    protected static ?string $modelLabel = 'repair job';
    protected static ?string $recordTitleAttribute = 'job_no';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Repairs::on() && Permissions::canOpen(static::class);
    }

    public static function canView($record): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return Repairs::on() && Permissions::can('repairs', 'create');
    }

    public static function canEdit($record): bool
    {
        return Repairs::on() && Permissions::can('repairs', 'edit') && $record->isOpen();
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->columns(1)->schema([
            Forms\Components\Section::make('Customer')->columns(3)->schema([
                Forms\Components\TextInput::make('phone')->label('Customer phone')->tel()->required()->maxLength(20)->placeholder('01XXXXXXXXX')->live(onBlur: true)
                    ->rule(fn () => fn (string $a, $v, \Closure $fail) => Phone::normalize((string) $v) ?: $fail('Enter a valid mobile number.'))
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                        $c = ($p = Phone::normalize((string) $state)) ? Customer::where('phone', $p)->first() : null;
                        foreach ($c ? ['name', 'address'] : [] as $k) {
                            blank($get($k)) ? $set($k, $c->{$k}) : null;
                        }
                    }),
                Forms\Components\TextInput::make('name')->required()->maxLength(120),
                Forms\Components\TextInput::make('address')->maxLength(500),
            ]),
            Forms\Components\Section::make('Item')->columns(3)->schema([
                Forms\Components\TextInput::make('serial')->label('Serial number / IMEI')->maxLength(100)->live(onBlur: true)
                    ->helperText(function (Get $get) {
                        $s = Repairs::piece($get('serial'));

                        return $s ? new HtmlString('<b>Sold by us</b>: '.e($s->product?->name).($s->warranty_until ? ' · warranty till '.e($s->warranty_until->format('d M Y')) : '')) : null;
                    })
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                        if ($s = Repairs::piece($state)) {
                            blank($get('model')) ? $set('model', mb_substr((string) $s->product?->getTranslation('name', 'en'), 0, 120)) : null;
                            $set('in_warranty', (bool) ($s->warranty_until && $s->warranty_until->endOfDay()->isFuture()));
                        }
                    }),
                Forms\Components\TextInput::make('device_type')->label('What is it?')->required()->maxLength(80)->placeholder('Phone, laptop, camera...')
                    ->datalist(fn () => RepairJob::query()->select('device_type')->distinct()->orderBy('device_type')->limit(50)->pluck('device_type')->all()),
                Forms\Components\TextInput::make('brand')->maxLength(80),
                Forms\Components\TextInput::make('model')->maxLength(120),
                Forms\Components\TextInput::make('accessories')->label('Received with it')->maxLength(500)->placeholder('Charger, box, memory card...'),
                Forms\Components\Toggle::make('in_warranty')->label('In warranty')->inline(false),
                Forms\Components\Textarea::make('problem')->label('What is the problem?')->required()->rows(3)->maxLength(2000)->columnSpanFull(),
            ]),
            Forms\Components\Section::make('Work')->columns(3)->schema([
                Forms\Components\TextInput::make('estimate')->label('Estimated cost')->numeric()->minValue(0)->prefix('৳'),
                Forms\Components\DatePicker::make('promised_on')->label('Ready by')->native(false)->displayFormat('d M Y'),
                Forms\Components\Select::make('technician_id')->label('Technician')->searchable()->options(fn () => self::staff()),
                Forms\Components\Select::make('warehouse_id')->label('Parts from')->options(fn () => StoreSales::warehouses(auth()->user()))
                    ->default(fn () => StoreSales::defaultWarehouse(auth()->user()))->visible(fn () => count(StoreSales::warehouses(auth()->user())) > 1)->required(),
                Forms\Components\TextInput::make('advance')->label('Advance taken now')->numeric()->minValue(0)->prefix('৳')->visibleOn('create'),
                Forms\Components\Select::make('advance_method')->label('Advance by')->options(RepairPayment::METHODS)->default('cash')->visibleOn('create'),
                Forms\Components\Textarea::make('note')->label('Private note (customer does not see it)')->rows(2)->maxLength(1000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function staff(): array
    {
        return User::where('type', User::TYPE_ADMIN)->visibleToStaff()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->recordUrl(fn (RepairJob $j) => static::getUrl('view', ['record' => $j]))
            ->columns([
                Tables\Columns\TextColumn::make('job_no')->label('Job')->weight('bold')->sortable()->description(fn (RepairJob $j) => $j->created_at->format('M j, Y')),
                Tables\Columns\TextColumn::make('name')->label('Customer')->description(fn (RepairJob $j) => $j->phone),
                Tables\Columns\TextColumn::make('device_type')->label('Item')->state(fn (RepairJob $j) => $j->device())->description(fn (RepairJob $j) => \Illuminate\Support\Str::limit($j->problem, 60))->wrap()->extraAttributes(['style' => 'min-width:190px']),
                Tables\Columns\TextColumn::make('technician.name')->label('Technician')->placeholder('—'),
                Tables\Columns\TextColumn::make('promised_on')->label('Ready by')->date('M j, Y')->sortable()->placeholder('—')
                    ->color(fn (RepairJob $j) => $j->late() ? 'danger' : null)->description(fn (RepairJob $j) => $j->late() ? 'Late' : null),
                Tables\Columns\TextColumn::make('status')->html()->state(fn (RepairJob $j) => new HtmlString(Ui::pill(...array_slice(RepairJob::STATES[$j->status], 0, 2))->toHtml()
                    .($j->order ? '<span class="nr-sub-line muted">'.e($j->order->order_no).'</span>' : ''))),
            ])
            ->actions([
                Tables\Actions\Action::make('slip')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print job card')
                    ->url(fn (RepairJob $j) => route('admin.repairs.slip', $j->id))->openUrlInNewTab(),
                Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')->url(fn (RepairJob $j) => static::getUrl('view', ['record' => $j])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListRepairJobs::route('/'), 'create' => Pages\CreateRepairJob::route('/create'), 'view' => Pages\ViewRepairJob::route('/{record}'), 'edit' => Pages\EditRepairJob::route('/{record}/edit')];
    }
}
