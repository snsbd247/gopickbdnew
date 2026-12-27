<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LeadResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use App\Services\Crm\Crm;
use App\Support\Permissions;
use App\Support\Phone;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** লিড: সম্ভাব্য কাস্টমার আর তাদের সাথে কথা (মডিউল crm) */
class LeadResource extends Resource
{
    protected static ?string $model = Lead::class;
    protected static ?string $navigationIcon = 'heroicon-o-funnel';
    protected static ?string $modelLabel = 'lead';
    protected static ?string $slug = 'leads';
    protected static ?string $recordTitleAttribute = 'name';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Crm::on() && Permissions::canOpen(static::class);
    }

    /** "সবার লিড" অনুমতি না থাকলে তালিকা, পাতা, খোঁজা সবখানে শুধু নিজের */
    public static function getEloquentQuery(): Builder
    {
        return Crm::mine(parent::getEloquentQuery(), auth()->user());
    }

    /** @return array<int, string> যাদের লিড দেয়া যায় */
    public static function staff(): array
    {
        return User::where('type', User::TYPE_ADMIN)->where('is_active', true)->orderBy('name')->get()->filter(fn (User $u) => Permissions::allows($u, 'crm', 'view'))->pluck('name', 'id')->all();
    }

    public static function form(Form $form): Form
    {
        return $form->columns(1)->schema([
            Forms\Components\Section::make('Who')->columns(2)->schema([
                Forms\Components\TextInput::make('phone')->label('Mobile number')->tel()->required()->maxLength(20)->placeholder('01XXXXXXXXX')->live(onBlur: true)
                    ->rule(fn () => fn (string $a, $v, \Closure $fail) => Phone::normalize((string) $v) ?: $fail('Enter a valid mobile number.'))
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                        $c = ($p = Phone::normalize((string) $state)) ? Customer::where('phone', $p)->first() : null;
                        foreach ($c ? ['name', 'email', 'address'] : [] as $k) {
                            blank($get($k)) ? $set($k, $c->{$k}) : null;
                        }
                    }),
                Forms\Components\TextInput::make('name')->required()->maxLength(120),
                Forms\Components\TextInput::make('company')->maxLength(120),
                Forms\Components\TextInput::make('email')->email()->maxLength(191),
                Forms\Components\TextInput::make('address')->maxLength(500)->columnSpanFull(),
            ]),
            Forms\Components\Section::make('What they want')->columns(2)->schema([
                Forms\Components\TextInput::make('interest')->label('Interested in')->maxLength(200)->placeholder('12 office chairs'),
                Forms\Components\TextInput::make('value')->label('About how much')->numeric()->minValue(0)->maxValue(999999999)->prefix('৳'),
                Forms\Components\Select::make('source')->label('Came from')->options(Lead::SOURCES)->default('phone')->required()->selectablePlaceholder(false),
                Forms\Components\DateTimePicker::make('next_call_at')->label('Next call')->native(false)->seconds(false)->displayFormat('d M Y, h:i A')->helperText('You get a reminder that morning.'),
                Forms\Components\Select::make('owner_id')->label('Who follows up')->options(fn () => self::staff())->default(fn () => auth()->id())->searchable()->visible(fn () => Permissions::can('crm', 'all')),
                Forms\Components\Textarea::make('note')->rows(3)->maxLength(2000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort(fn (Builder $query) => $query->orderByRaw('closed_at is not null, next_call_at is null, next_call_at')->orderByDesc('id'))->recordUrl(fn (Lead $r) => static::getUrl('view', ['record' => $r]))->columns([
            Tables\Columns\TextColumn::make('name')->weight('bold')->description(fn (Lead $r) => collect([$r->phone, $r->company])->filter()->implode(' · ')),
            Tables\Columns\TextColumn::make('interest')->label('Wants')->wrap()->placeholder('—')->description(fn (Lead $r) => $r->value > 0 ? Ui::money($r->value) : null),
            Tables\Columns\TextColumn::make('source')->label('From')->formatStateUsing(fn ($state) => Lead::SOURCES[$state] ?? $state),
            Tables\Columns\TextColumn::make('next_call_at')->label('Next call')->dateTime('M j, g:i A')->placeholder('—')->color(fn (Lead $r) => $r->isOpen() && $r->next_call_at?->lte(now()->endOfDay()) ? 'danger' : null),
            Tables\Columns\TextColumn::make('owner.name')->label('Who')->placeholder('—'),
            Tables\Columns\TextColumn::make('stage')->html()->formatStateUsing(fn ($state) => Ui::pill(...Lead::STAGES[$state])),
        ])->actions([
            Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')->url(fn (Lead $r) => static::getUrl('view', ['record' => $r])),
            Tables\Actions\Action::make('viewCall')->iconButton()->icon('heroicon-o-phone')->color('gray')->tooltip('Call')->url(fn (Lead $r) => 'tel:'.$r->phone),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListLeads::route('/'), 'create' => Pages\CreateLead::route('/create'), 'view' => Pages\ViewLead::route('/{record}'), 'edit' => Pages\EditLead::route('/{record}/edit')];
    }
}
