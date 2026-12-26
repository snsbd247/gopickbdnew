<?php

namespace App\Filament\Resources\StaffTaskResource\Pages;

use App\Filament\Resources\StaffTaskResource;
use App\Models\StaffTask;
use App\Services\Hrm\TaskService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Throwable;

/** একটা কাজ: বিস্তারিত, ফাইল, স্ট্যাটাস বদল, মন্তব্য আর পুরো ইতিহাস */
class ViewStaffTask extends Page
{
    use InteractsWithRecord;

    protected static string $resource = StaffTaskResource::class;
    protected static string $view = 'filament.pages.staff-task-view';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return $this->record->title;
    }

    public function setStatus(string $status): void
    {
        abort_unless(StaffTaskResource::canEdit($this->record), 403);
        try {
            app(TaskService::class)->setStatus($this->record, $status, auth()->user());
            $this->record->refresh();
            Notification::make()->title('Status: '.StaffTask::STATUSES[$status])->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        $r = $this->record;

        return [
            Action::make('back')->label('All tasks')->color('gray')->url(StaffTaskResource::getUrl()),
            Action::make('comment')->label('Add comment')->icon('heroicon-o-chat-bubble-left-ellipsis')->color('gray')
                ->form([Forms\Components\Textarea::make('body')->label('Comment')->required()->rows(3)->maxLength(2000)])
                ->action(function (array $data) {
                    app(TaskService::class)->comment($this->record, $data['body'], auth()->user());
                    Notification::make()->title('Comment added')->success()->send();
                }),
            Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->visible(StaffTaskResource::canEdit($r))
                ->fillForm(fn () => $this->record->only(['title', 'description', 'employee_id', 'priority', 'due_date', 'attachments']))
                ->form(fn (Forms\Form $form) => StaffTaskResource::form($form))
                ->action(function (array $data) {
                    app(TaskService::class)->update($this->record, $data, auth()->user());
                    $this->record->refresh();
                    Notification::make()->title('Task saved')->success()->send();
                }),
        ];
    }
}
