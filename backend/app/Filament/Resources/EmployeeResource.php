<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EmployeeResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\Account;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\User;
use App\Services\Hrm\HrService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Throwable;

/** কর্মী (ফেজ ১৪) */
class EmployeeResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'hrm';

    protected static ?string $model = Employee::class;
    protected static ?string $navigationIcon = 'heroicon-o-identification';
    protected static ?string $slug = 'hr/employees';
    protected static bool $shouldRegisterNavigation = false;

    /** বেতনের ঘর আর সংখ্যা: Payroll দেখার অনুমতি থাকলে তবেই */
    public static function seesPay(): bool
    {
        return \App\Support\Permissions::allows(auth()->user(), 'payroll');
    }

    public static function form(Form $form): Form
    {
        $money = fn (string $name, string $label) => Forms\Components\TextInput::make($name)->label($label)->numeric()->minValue(0)->default(0)->prefix('৳')->live(onBlur: true);

        return $form->columns(3)->schema([
            Forms\Components\Section::make('Person')->columns(3)->columnSpanFull()->schema([
                Forms\Components\TextInput::make('employee_code')->label('Employee ID')->required()->maxLength(20)->unique(ignoreRecord: true)
                    ->default(fn () => Employee::nextCode()),
                Forms\Components\TextInput::make('name')->required()->maxLength(120),
                \App\Filament\Support\BranchField::select(),
                // হাজিরা মেশিনে এই কর্মীর নম্বর (মডিউল biometric)
                Forms\Components\TextInput::make('device_user_id')->label('Machine user ID')->maxLength(30)->unique(ignoreRecord: true)
                    ->helperText('The number this person has on the fingerprint machine (User ID / No.).')
                    ->visible(fn () => \App\Services\Hrm\Biometric::on()),
                Forms\Components\TextInput::make('phone')->tel()->maxLength(20),
                Forms\Components\TextInput::make('email')->email()->maxLength(191),
                Forms\Components\TextInput::make('nid')->label('NID')->maxLength(30),
                Forms\Components\TextInput::make('emergency_contact')->label('Emergency contact')->maxLength(120),
                Forms\Components\Textarea::make('address')->rows(2)->columnSpan(2),
                Forms\Components\FileUpload::make('photo')->image()->disk('public')->directory('employees')->maxSize(2048),
            ]),
            Forms\Components\Section::make('Job')->columns(3)->columnSpanFull()->schema([
                Forms\Components\Select::make('department_id')->label('Department')->options(fn () => Department::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->createOptionForm([Forms\Components\TextInput::make('name')->required()->maxLength(100)])
                    ->createOptionUsing(fn (array $data) => Department::create($data)->id)->searchable(),
                Forms\Components\Select::make('designation_id')->label('Designation')->options(fn () => Designation::orderBy('name')->pluck('name', 'id'))
                    ->createOptionForm([Forms\Components\TextInput::make('name')->required()->maxLength(100)])
                    ->createOptionUsing(fn (array $data) => Designation::create($data)->id)->searchable(),
                Forms\Components\Select::make('employment_type')->options(Employee::TYPES)->default('full_time')->required(),
                Forms\Components\DatePicker::make('joining_date')->required()->default(now())->native(false),
                Forms\Components\Select::make('status')->options(Employee::STATUSES)->default('active')->required()->live(),
                Forms\Components\DatePicker::make('exit_date')->native(false)->visible(fn (Forms\Get $get) => $get('status') !== 'active'),
                Forms\Components\Select::make('user_id')->label('Admin login (optional)')->searchable()
                    ->options(fn (?Employee $record) => User::where('type', User::TYPE_ADMIN)->where('is_platform_owner', false)->where('is_developer', false)
                        ->whereNotIn('id', Employee::whereNotNull('user_id')->when($record, fn ($q) => $q->whereKeyNot($record->id))->pluck('user_id'))
                        ->orderBy('name')->pluck('name', 'id'))
                    ->helperText('Lets this person check in/out and ask for leave from the admin panel (My HR).'),
            ]),
            Forms\Components\Section::make('Salary (monthly)')->visible(fn () => self::seesPay())->columns(5)->columnSpanFull()->schema([
                $money('basic_salary', 'Basic'), $money('house_rent', 'House rent'), $money('medical', 'Medical'),
                $money('conveyance', 'Conveyance'), $money('other_allowance', 'Other allowance'),
                Forms\Components\Placeholder::make('gross')->label('Gross')->content(fn (Forms\Get $get) => Ui::money(collect(['basic_salary', 'house_rent', 'medical', 'conveyance', 'other_allowance'])->sum(fn ($k) => (float) $get($k)))),
                Forms\Components\Select::make('salary_method')->label('Paid by')->options(['cash' => 'Cash', 'bkash' => 'bKash', 'bank' => 'Bank'])->default('cash'),
                Forms\Components\TextInput::make('salary_account')->label('bKash no. / bank account')->maxLength(60)->columnSpan(2),
                // বেতন বদলালে কারণ আর তারিখ ইতিহাসে থাকে (v1.47.0)
                Forms\Components\Grid::make(5)->columnSpanFull()
                    ->visible(fn (Forms\Get $get, ?Employee $record) => $record && collect(Employee::SALARY_FIELDS)->contains(fn ($f) => round((float) $get($f), 2) !== round((float) $record->getOriginal($f), 2)))
                    ->schema([
                        Forms\Components\DatePicker::make('salary_from')->label('New salary from')->default(now())->native(false)->placeholder('Today')->columnSpan(2),
                        Forms\Components\TextInput::make('salary_reason')->label('Why the salary changed')->maxLength(200)->placeholder('Yearly increment')->columnSpan(3),
                    ]),
            ]),
            Forms\Components\Section::make('Documents & notes')->columnSpanFull()->collapsible()->schema([
                Forms\Components\FileUpload::make('documents')->multiple()->disk('local')->visibility('private')->directory('employees/docs')->openable()->downloadable()->maxFiles(10)->maxSize(5120)
                    ->acceptedFileTypes(['image/*', 'application/pdf'])->helperText('NID copy, CV, agreement (image or PDF). Kept private: only staff who can edit employees can open them.'),
                Forms\Components\Textarea::make('notes')->rows(2),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['department', 'designation', 'user']))
            ->defaultSort('employee_code')
            ->recordUrl(fn (Employee $r) => self::getUrl('view', ['record' => $r]))
            ->columns([
                \App\Filament\Support\BranchField::column(),
                Tables\Columns\TextColumn::make('name')->searchable()->html()
                    ->formatStateUsing(fn ($state, Employee $r) => Ui::thumb($r->photo, $r->name, $r->employee_code.($r->phone ? ' · '.$r->phone : ''))),
                Tables\Columns\TextColumn::make('designation.name')->label('Role')->placeholder('—')
                    ->description(fn (Employee $r) => $r->department?->name),
                Tables\Columns\TextColumn::make('joining_date')->label('Joined')->date('M j, Y')->sortable()->visibleFrom('2xl'),
                Tables\Columns\TextColumn::make('gross')->label('Gross salary')->visible(fn () => self::seesPay())->alignEnd()->state(fn (Employee $r) => Ui::money($r->grossSalary())),
                Tables\Columns\TextColumn::make('status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state, Employee $r) => Ui::pill(Employee::STATUSES[$state] ?? $state, $state === 'active' ? 'green' : 'gray')->toHtml()
                        .($r->user ? ' '.Ui::pill('Login', 'blue')->toHtml() : '')),
            ])
            ->actions([
                Tables\Actions\Action::make('profile')->iconButton()->icon('heroicon-o-identification')->color('gray')->tooltip('Profile')
                    ->url(fn (Employee $r) => self::getUrl('view', ['record' => $r])),
                Tables\Actions\EditAction::make()->iconButton()->tooltip('Edit'),
                Tables\Actions\Action::make('advance')->iconButton()->icon('heroicon-o-banknotes')->color('gray')->tooltip('Give salary advance')
                    ->visible(fn (Employee $r) => $r->status === 'active' && \App\Support\Permissions::allows(auth()->user(), 'payroll', 'create'))
                    ->form([
                        Forms\Components\TextInput::make('amount')->numeric()->minValue(1)->required()->prefix('৳'),
                        Forms\Components\TextInput::make('installment')->label('Cut from salary each month')->numeric()->minValue(1)->required()->prefix('৳'),
                        Forms\Components\Select::make('account_id')->label('Paid from')->options(fn () => Account::cashBankOptions())
                            ->visible(fn () => \App\Support\Modules::enabled('accounting')),
                        Forms\Components\TextInput::make('note')->maxLength(200),
                    ])
                    ->action(function (Employee $r, array $data) {
                        try {
                            app(HrService::class)->giveAdvance($r, (float) $data['amount'], (float) $data['installment'], ! empty($data['account_id']) ? (int) $data['account_id'] : null, $data['note'] ?? null, null, auth()->user());
                            Notification::make()->title('Advance recorded')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('attendance')->iconButton()->icon('heroicon-o-calendar-days')->color('gray')->tooltip('Attendance this month')
                    ->modalHeading(fn (Employee $r) => $r->name.' — '.now()->format('F Y'))->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (Employee $r) => new HtmlString(view('filament.partials.employee-month', ['e' => $r,
                        'rows' => $r->attendances()->whereBetween('date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])->orderBy('date')->get()])->render())),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployees::route('/'),
            'create' => Pages\CreateEmployee::route('/create'),
            'view' => Pages\ViewEmployee::route('/{record}'),
            'edit' => Pages\EditEmployee::route('/{record}/edit'),
        ];
    }
}
