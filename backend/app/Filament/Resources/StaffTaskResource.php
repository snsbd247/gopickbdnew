<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StaffTaskResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\Employee;
use App\Models\StaffTask;
use App\Services\Hrm\TaskService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** HR → Tasks (v1.43.0, মালিক 2026-12-26): স্টাফকে কাজ দেয়া, স্ট্যাটাস আর ইতিহাস */
class StaffTaskResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'hrm';

    protected static ?string $model = StaffTask::class;
    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';
    protected static ?string $modelLabel = 'task';
    protected static ?string $slug = 'hr/tasks';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('title')->label('Task')->required()->maxLength(200)->columnSpanFull(),
            Forms\Components\Select::make('employee_id')->label('Give to')->required()->searchable()
                ->options(fn () => Employee::where('status', 'active')->orderBy('name')->get()->mapWithKeys(fn ($e) => [$e->id => $e->name.' · '.$e->employee_code])),
            Forms\Components\DatePicker::make('due_date')->label('Finish by')->native(false),
            Forms\Components\Select::make('priority')->options(StaffTask::PRIORITIES)->default('normal')->required(),
            Forms\Components\Textarea::make('description')->label('Details')->rows(4)->maxLength(5000)->columnSpanFull(),
            Forms\Components\FileUpload::make('attachments')->label('Files (optional)')->multiple()->maxFiles(5)->maxSize(5120)
                ->disk('public')->directory('tasks')->downloadable()->columnSpanFull()
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf']),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'assigner'])->addSelect(['comments_count' => \App\Models\StaffTaskEvent::selectRaw('COUNT(*)')
                ->whereColumn('staff_task_events.staff_task_id', 'staff_tasks.id')->where('type', 'comment')]))
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (StaffTask $r) => self::getUrl('view', ['record' => $r]))
            ->columns([
                Tables\Columns\TextColumn::make('title')->label('Task')->searchable()->weight('bold')->wrap()
                    ->description(fn (StaffTask $r) => ($r->comments_count ? '💬 '.$r->comments_count.' · ' : '').'By '.($r->assigner?->name ?? '—').' · '.$r->created_at->format('M j')),
                Tables\Columns\TextColumn::make('employee.name')->label('Given to')->searchable()->description(fn (StaffTask $r) => $r->employee?->employee_code),
                Tables\Columns\TextColumn::make('priority')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill(StaffTask::PRIORITIES[$state] ?? $state, StaffTask::priorityTone($state))->toHtml()),
                Tables\Columns\TextColumn::make('due_date')->label('Finish by')->date('M j, Y')->sortable()->placeholder('—')
                    ->color(fn (StaffTask $r) => $r->isOverdue() ? 'danger' : null)
                    ->description(fn (StaffTask $r) => $r->isOverdue() ? 'Overdue' : ($r->completed_at ? 'Done '.$r->completed_at->format('M j') : null)),
                Tables\Columns\TextColumn::make('status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill(StaffTask::STATUSES[$state] ?? $state, StaffTask::tone($state))->toHtml()),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')
                    ->url(fn (StaffTask $r) => self::getUrl('view', ['record' => $r])),
                Tables\Actions\Action::make('done')->iconButton()->icon('heroicon-o-check')->color('success')->tooltip('Mark done')
                    ->visible(fn (StaffTask $r) => in_array($r->status, StaffTask::OPEN, true) && static::canEdit($r))
                    ->action(function (StaffTask $r) {
                        app(TaskService::class)->setStatus($r, 'done', auth()->user());
                        Notification::make()->title('Task marked done')->success()->send();
                    }),
                Tables\Actions\EditAction::make()->iconButton()
                    ->using(fn (StaffTask $record, array $data) => app(TaskService::class)->update($record, $data, auth()->user())),
                Tables\Actions\DeleteAction::make()->iconButton(),
            ], position: Tables\Enums\ActionsPosition::AfterColumns)
            ->emptyStateHeading('No tasks yet')->emptyStateDescription('Give a task to a staff member — they see it under My HR and update it.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageStaffTasks::route('/'),
            'view' => Pages\ViewStaffTask::route('/{record}'),
        ];
    }
}
