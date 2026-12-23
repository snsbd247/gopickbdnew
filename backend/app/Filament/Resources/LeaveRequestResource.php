<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LeaveRequestResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\Hrm\HrService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/** ছুটির আবেদন (ফেজ ১৪) */
class LeaveRequestResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'hrm';

    protected static ?string $model = LeaveRequest::class;
    protected static ?string $navigationIcon = 'heroicon-o-sun';
    protected static ?string $modelLabel = 'leave';
    protected static ?string $slug = 'hr/leave';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('employee_id')->label('Employee')->required()->searchable()
                ->options(fn () => Employee::where('status', 'active')->orderBy('name')->pluck('name', 'id')),
            Forms\Components\Select::make('leave_type_id')->label('Type')->required()->options(fn () => LeaveType::where('is_active', true)->pluck('name', 'id')),
            Forms\Components\DatePicker::make('from_date')->label('From')->required()->native(false),
            Forms\Components\DatePicker::make('to_date')->label('To')->required()->native(false)->afterOrEqual('from_date'),
            Forms\Components\Textarea::make('reason')->rows(2)->columnSpanFull(),
        ])->columns(2);
    }

    private static function decide(string $name, string $label, string $icon, string $color, bool $approve): Tables\Actions\Action
    {
        return Tables\Actions\Action::make($name)->iconButton()->icon($icon)->color($color)->tooltip($label)
            ->visible(fn (LeaveRequest $r) => $r->status === 'pending')->requiresConfirmation()
            ->action(function (LeaveRequest $r) use ($approve) {
                try {
                    app(HrService::class)->decideLeave($r, $approve, auth()->user());
                    Notification::make()->title($approve ? 'Leave approved' : 'Leave rejected')->success()->send();
                } catch (Throwable $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'type']))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('employee.name')->label('Employee')->description(fn (LeaveRequest $r) => $r->employee?->employee_code),
                Tables\Columns\TextColumn::make('type.name')->label('Type'),
                Tables\Columns\TextColumn::make('from_date')->label('Dates')
                    ->formatStateUsing(fn ($state, LeaveRequest $r) => $r->from_date->format('M j').' – '.$r->to_date->format('M j, Y')),
                Tables\Columns\TextColumn::make('days')->alignCenter()->formatStateUsing(fn ($state) => (float) $state),
                Tables\Columns\TextColumn::make('reason')->limit(40)->placeholder('—')->visibleFrom('2xl'),
                Tables\Columns\TextColumn::make('status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill(LeaveRequest::STATUSES[$state] ?? $state, match ($state) { 'approved' => 'green', 'pending' => 'amber', default => 'gray' })),
            ])
            ->actions([
                self::decide('approve', 'Approve', 'heroicon-o-check', 'success', true),
                self::decide('reject', 'Reject', 'heroicon-o-x-mark', 'danger', false),
                Tables\Actions\Action::make('cancel')->iconButton()->icon('heroicon-o-arrow-uturn-left')->color('gray')->tooltip('Cancel leave')
                    ->authorize(fn () => \App\Support\Permissions::can('leave', 'edit'))
                    ->visible(fn (LeaveRequest $r) => in_array($r->status, ['pending', 'approved'], true))->requiresConfirmation()
                    ->action(fn (LeaveRequest $r) => app(HrService::class)->cancelLeave($r)),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageLeaveRequests::route('/')];
    }
}
