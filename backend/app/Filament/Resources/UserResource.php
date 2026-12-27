<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** অ্যাডমিন প্যানেলের স্টাফ (শুধু Super Admin দেখবে) */
class UserResource extends Resource
{
    protected static ?string $model = User::class;
    protected static ?string $navigationIcon = 'heroicon-o-users';
    protected static ?string $navigationGroup = 'Settings';
    protected static ?string $navigationLabel = 'Staff';
    protected static ?string $modelLabel = 'Staff member';
    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public static function getEloquentQuery(): Builder
    {
        // Platform owner ক্লায়েন্টের Staff তালিকায় দেখা যায় না (বন্ধ/মোছা যাবে না) — ফেজ ৯
        // Developer শুধু Developer দেখে — অন্য কেউ দেখা, বদলানো বা মোছা পারে না (v1.38.0)
        return parent::getEloquentQuery()->where('type', User::TYPE_ADMIN)->visibleToStaff()
            ->when(! auth()->user()?->isPlatformOwner() && ! auth()->user()?->isDeveloper(), fn (Builder $q) => $q->where('is_platform_owner', false));
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(2)->schema([
                Forms\Components\TextInput::make('name')->required()->maxLength(120),
                Forms\Components\TextInput::make('email')->email()->required()->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('phone')->tel()->regex('/^01[3-9]\d{8}$/')->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('password')->password()->revealable()
                    ->minLength(8)
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->helperText('Leave empty when editing to keep the current password'),
                Forms\Components\Select::make('roles')->relationship('roles', 'name')->multiple()->preload()->required()
                    ->getOptionLabelFromRecordUsing(fn ($record) => \App\Filament\Pages\Roles::label($record->name))
                    ->helperText(new \Illuminate\Support\HtmlString(e('Cashier = POS only. Cashier + Order staff = POS and website orders. Shareholder = view only. A user can have more than one role.')
                        .' <a class="text-primary-600 underline" href="'.e(\App\Filament\Pages\Roles::getUrl()).'">See or change what each role can do</a>')),
                Forms\Components\Select::make('branches')->label('Branches')->relationship('branches', 'name', fn ($query) => $query->where('is_active', true))
                    ->multiple()->preload()->default(fn () => [\App\Support\Branches::currentId()])
                    ->helperText('Works and sees data only in these branches (unless the role has "See all branches").')
                    ->visible(fn () => \App\Support\Branches::enabled()),
                Forms\Components\Toggle::make('is_active')->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable(),
                Tables\Columns\TextColumn::make('email')->searchable(),
                Tables\Columns\TextColumn::make('phone'),
                Tables\Columns\TextColumn::make('roles.name')->badge()
                    ->formatStateUsing(fn ($state) => \App\Filament\Pages\Roles::label((string) $state)),
                Tables\Columns\IconColumn::make('is_active')->boolean(),
                Tables\Columns\IconColumn::make('two_step')->label('2-step login')->boolean()->state(fn (User $r) => app(\App\Services\Security\TwoFactor::class)->enabled($r)),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('resetTwoStep')->label('Reset 2-step login')->icon('heroicon-o-shield-exclamation')->color('danger')
                    ->visible(fn (User $r) => $r->id !== auth()->id() && app(\App\Services\Security\TwoFactor::class)->enabled($r))
                    ->requiresConfirmation()->modalDescription('For staff who lost their phone. They sign in with only the password and set it up again. Make sure you are really talking to this person.')
                    ->action(function (User $r) {
                        app(\App\Services\Security\TwoFactor::class)->disable($r, auth()->user());
                        \Filament\Notifications\Notification::make()->title('2-step login reset for '.$r->name)->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
