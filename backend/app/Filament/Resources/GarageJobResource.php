<?php

namespace App\Filament\Resources;

use App\Filament\Resources\GarageJobResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Customer;
use App\Models\GarageJob;
use App\Models\RepairJob;
use App\Models\RepairPayment;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Garage\Garage;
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

/** গাড়ির জব কার্ড (মডিউল garage, plan.md §১৪.ঠ)। কার্ড খুলতে লাগে শুধু নম্বর, মোবাইল আর সমস্যা। */
class GarageJobResource extends Resource
{
    protected static ?string $model = GarageJob::class;
    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';
    protected static ?string $navigationLabel = 'Job cards';
    protected static ?string $modelLabel = 'job card';
    protected static ?string $slug = 'garage/cards';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Garage::on() && Permissions::canOpen(static::class);
    }

    public static function canEdit($record): bool
    {
        return false; // সব বদল কার্ডের পেজের বাটন দিয়ে
    }

    public static function canDelete($record): bool
    {
        return false; // মুছা নয়, Cancel
    }

    /** মিস্ত্রি বাছাই: Mechanic রোল আগে, তারপর বাকি স্টাফ */
    public static function mechanics(): array
    {
        return User::where('type', User::TYPE_ADMIN)->visibleToStaff()->where('is_active', true)->with('roles:id,name')->orderBy('name')->get()
            ->sortBy(fn ($u) => $u->roles->contains('name', User::ROLE_MECHANIC) ? 0 : 1)->mapWithKeys(fn ($u) => [$u->id => $u->name])->all();
    }

    public static function vehicleFields(): array
    {
        return [
            Forms\Components\Select::make('kind')->label('Type')->options(Vehicle::KINDS)->default('car')->selectablePlaceholder(false),
            Forms\Components\TextInput::make('brand')->maxLength(80)->placeholder('Toyota')
                ->datalist(fn () => Vehicle::query()->whereNotNull('brand')->distinct()->orderBy('brand')->limit(60)->pluck('brand')->all()),
            Forms\Components\TextInput::make('model')->maxLength(120)->placeholder('Axio')
                ->datalist(fn () => Vehicle::query()->whereNotNull('model')->distinct()->orderBy('model')->limit(100)->pluck('model')->all()),
            Forms\Components\TextInput::make('year')->integer()->minValue(1950)->maxValue((int) date('Y') + 1),
            Forms\Components\TextInput::make('color')->maxLength(40),
            Forms\Components\TextInput::make('engine_no')->label('Engine no.')->maxLength(60),
            Forms\Components\TextInput::make('chassis_no')->label('Chassis no.')->maxLength(60),
        ];
    }

    public static function form(Form $form): Form
    {
        $many = fn () => count(StoreSales::warehouses(auth()->user())) > 1;

        return $form->columns(1)->schema([
            Forms\Components\Section::make('Job card')->columns(2)->schema([
                Forms\Components\TextInput::make('plate')->label('Number plate')->required()->maxLength(40)->placeholder('Dhaka Metro Ga 12-3456')->live(onBlur: true)->autofocus()
                    ->helperText(fn (Get $get) => self::vehicleHint($get('plate')))
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                        if ($v = Vehicle::with('customer')->where('plate_key', Vehicle::key($state))->first()) {
                            foreach (['kind', 'brand', 'model', 'year', 'color', 'engine_no', 'chassis_no'] as $k) {
                                $set($k, $v->{$k});
                            }
                            foreach ($v->customer ? ['phone', 'name', 'address'] : [] as $k) {
                                blank($get($k)) ? $set($k, $v->customer->{$k}) : null;
                            }
                        }
                    }),
                Forms\Components\TextInput::make('phone')->label('Mobile')->tel()->required()->maxLength(20)->placeholder('01XXXXXXXXX')->live(onBlur: true)
                    ->rule(fn () => fn (string $a, $v, \Closure $fail) => Phone::normalize((string) $v) ?: $fail('Enter a valid mobile number.'))
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                        $c = ($p = Phone::normalize((string) $state)) ? Customer::where('phone', $p)->first() : null;
                        foreach ($c ? ['name', 'address'] : [] as $k) {
                            blank($get($k)) ? $set($k, $c->{$k}) : null;
                        }
                    }),
                Forms\Components\Textarea::make('problem')->label('What does the customer want done?')->required()->rows(3)->maxLength(2000)->columnSpanFull(),
                Forms\Components\Select::make('comeback_of')->label('Came back for the same problem?')->placeholder('No, new work')->columnSpanFull()
                    ->options(fn (Get $get) => self::pastCards($get('plate')))->visible(fn (Get $get) => self::pastCards($get('plate')) !== [])
                    ->helperText('Choose the earlier job card, so you can see how often work comes back.'),
            ]),
            Forms\Components\Section::make('More details')->description('Can be filled in later. For a vehicle that came before, these come by themselves.')->collapsible()->columns(3)->schema([
                Forms\Components\TextInput::make('name')->label('Customer name')->maxLength(120),
                Forms\Components\TextInput::make('address')->maxLength(500)->columnSpan(2),
                ...self::vehicleFields(),
                Forms\Components\TextInput::make('km_in')->label('Kilometres now')->integer()->minValue(0)->maxValue(3000000),
                Forms\Components\DatePicker::make('promised_on')->label('Ready by')->native(false)->displayFormat('d M Y'),
                Forms\Components\Select::make('warehouse_id')->label('Parts from')->options(fn () => StoreSales::warehouses(auth()->user()))
                    ->default(fn () => StoreSales::defaultWarehouse(auth()->user()))->visible($many)->required(),
                Forms\Components\TextInput::make('advance')->label('Advance taken now')->numeric()->minValue(0)->prefix('৳'),
                Forms\Components\Select::make('advance_method')->label('Advance by')->options(RepairPayment::METHODS)->default('cash'),
                Forms\Components\Textarea::make('note')->label('Private note (customer does not see it)')->rows(2)->maxLength(1000)->columnSpanFull(),
            ]),
        ]);
    }

    private static function vehicleHint(?string $plate): ?HtmlString
    {
        $v = Vehicle::byPlate($plate);
        if (! $v) {
            return Vehicle::key($plate) === '' ? null : new HtmlString('New vehicle. It will be saved with this card.');
        }
        $last = RepairJob::whereHas('card', fn ($q) => $q->where('vehicle_id', $v->id))->latest('id')->first();
        $open = Garage::openCards($v);

        return new HtmlString('<b>'.e($v->title()).'</b>'.($last ? ' · last visit '.e($last->created_at->format('d M Y')).' ('.e($last->job_no).')' : '').($v->last_km ? ' · '.number_format($v->last_km).' km' : '')
            .($open->isNotEmpty() ? '<br><b style="color:#B45309">This vehicle already has an open job card: '.e($open->pluck('job_no')->implode(', ')).'</b>' : ''));
    }

    private static function pastCards(?string $plate): array
    {
        $v = Vehicle::byPlate($plate);

        return $v ? RepairJob::where('status', RepairJob::DELIVERED)->whereHas('card', fn ($q) => $q->where('vehicle_id', $v->id))->latest('id')->limit(10)->get()
            ->mapWithKeys(fn ($j) => [$j->id => $j->job_no.' · '.$j->created_at->format('d M Y').' · '.\Illuminate\Support\Str::limit($j->problem, 60)])->all() : [];
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->recordUrl(fn (GarageJob $j) => static::getUrl('view', ['record' => $j]))
            ->columns([
                Tables\Columns\TextColumn::make('job_no')->label('Card')->weight('bold')->sortable()->description(fn (GarageJob $j) => $j->created_at->format('M j, Y')),
                Tables\Columns\TextColumn::make('plate')->label('Vehicle')->state(fn (GarageJob $j) => $j->card->vehicle->plate)->weight('bold')->description(fn (GarageJob $j) => $j->card->vehicle->title()),
                Tables\Columns\TextColumn::make('name')->label('Customer')->description(fn (GarageJob $j) => $j->phone),
                Tables\Columns\TextColumn::make('problem')->label('Work')->limit(70)->wrap()->extraAttributes(['style' => 'min-width:190px'])
                    ->description(fn (GarageJob $j) => $j->works->pluck('mechanic.name')->filter()->unique()->implode(', ') ?: null),
                Tables\Columns\TextColumn::make('promised_on')->label('Ready by')->date('M j, Y')->sortable()->placeholder('—')
                    ->color(fn (GarageJob $j) => $j->late() ? 'danger' : null)->description(fn (GarageJob $j) => $j->late() ? 'Late' : null),
                Tables\Columns\TextColumn::make('status')->html()->state(fn (GarageJob $j) => new HtmlString(self::pill($j).($j->card->comeback_of ? ' '.Ui::pill('Comeback', 'red')->toHtml() : ''))),
            ])
            ->actions([
                Tables\Actions\Action::make('print')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print customer copy')
                    ->url(fn (GarageJob $j) => route('admin.garage.print', [$j->id, 'card']))->openUrlInNewTab(),
                Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')->url(fn (GarageJob $j) => static::getUrl('view', ['record' => $j])),
            ]);
    }

    /** গ্যারেজের ভাষায় অবস্থা; বিল হয়েছে কিন্তু গাড়ি এখনো ভেতরে = "Gate pass left" */
    public static function pill(RepairJob $j): string
    {
        [$label, $tone] = match ($j->status) {
            'received' => ['Card opened', 'gray'], 'diagnosing' => ['Inspecting', 'blue'], 'repairing' => ['Working', 'violet'],
            RepairJob::DELIVERED => $j->card?->gate_pass_no ? ['Delivered', 'gray'] : ['Billed, gate pass left', 'amber'],
            default => array_slice(RepairJob::STATES[$j->status], 0, 2),
        };

        return Ui::pill($label, $tone)->toHtml();
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListGarageJobs::route('/'), 'create' => Pages\CreateGarageJob::route('/create'), 'view' => Pages\ViewGarageJob::route('/{record}')];
    }
}
