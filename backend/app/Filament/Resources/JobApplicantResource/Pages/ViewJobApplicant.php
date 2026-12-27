<?php

namespace App\Filament\Resources\JobApplicantResource\Pages;

use App\Filament\Resources\EmployeeResource;
use App\Filament\Resources\JobApplicantResource;
use App\Filament\Support\RunsService;
use App\Models\JobApplicant;
use App\Services\Recruitment\Recruitment;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms;
use Filament\Resources\Pages\ViewRecord;

class ViewJobApplicant extends ViewRecord
{
    use RunsService;

    protected static string $resource = JobApplicantResource::class;
    protected static string $view = 'filament.recruitment.applicant';

    public function getTitle(): string
    {
        return $this->record->name;
    }

    protected function getHeaderActions(): array
    {
        $open = fn () => Permissions::can('recruitment', 'edit') && $this->record->stage !== 'hired';

        return [
            Action::make('viewCv')->label('Get the CV')->icon('heroicon-o-arrow-down-tray')->color('gray')->visible(fn () => filled($this->record->cv))->url(fn () => route('admin.applicants.cv', $this->record->id)),
            Action::make('interview')->label('Call for interview')->icon('heroicon-o-calendar')->visible($open)->fillForm(fn () => ['at' => $this->record->interview_at?->format('Y-m-d H:i'), 'place' => $this->record->interview_place, 'sms' => false])
                ->form([
                    Forms\Components\DateTimePicker::make('at')->label('When')->native(false)->seconds(false)->displayFormat('d M Y, h:i A')->required(),
                    Forms\Components\TextInput::make('place')->label('Where')->maxLength(200),
                    Forms\Components\Toggle::make('sms')->label('Send an SMS with the time and place')->helperText('Costs SMS balance.'),
                ])
                ->action(fn (array $data) => $this->go('recruitment', 'edit', fn () => app(Recruitment::class)->interview($this->record, $data['at'], $data['place'] ?? null, (bool) ($data['sms'] ?? false)), 'Interview saved', true)),
            Action::make('marks')->label('Marks and note')->icon('heroicon-o-pencil-square')->color('gray')->visible(fn () => Permissions::can('recruitment', 'edit'))->fillForm(fn () => $this->record->only(['rating', 'staff_note']))
                ->form([
                    Forms\Components\TextInput::make('rating')->label('Marks out of 10')->integer()->minValue(0)->maxValue(10),
                    Forms\Components\Textarea::make('staff_note')->label('Note (only staff see it)')->rows(4)->maxLength(3000),
                ])
                ->action(fn (array $data) => $this->go('recruitment', 'edit', fn () => $this->record->update(['rating' => $data['rating'] ?? null, 'staff_note' => $data['staff_note'] ?? null]), 'Saved', true)),
            Action::make('hire')->label('Add to staff')->icon('heroicon-o-user-plus')->color('success')->visible(fn () => $open() && $this->record->stage === 'selected' && Permissions::can('employees', 'create'))
                ->modalDescription('An employee is made with this name, mobile, department and designation. Add the rest in Employees.')
                ->form([
                    Forms\Components\DatePicker::make('joining_date')->label('Joins on')->native(false)->displayFormat('d M Y')->default(fn () => today()->toDateString())->required(),
                    Forms\Components\TextInput::make('basic_salary')->label('Basic salary')->numeric()->minValue(0)->maxValue(9999999)->default(0)->prefix('৳'),
                ])
                ->action(function (array $data) {
                    abort_unless(Permissions::can('employees', 'create'), 403);
                    $e = $this->go('recruitment', 'edit', fn () => app(Recruitment::class)->hire($this->record, $data), 'Added to staff', true);
                    EmployeeResource::canEdit($e) ? $this->redirect(EmployeeResource::getUrl('edit', ['record' => $e])) : null;
                }),
            DeleteAction::make()->modalDescription('The application and the CV are deleted.'),
        ];
    }

    public function stage(string $to): void
    {
        abort_unless(Permissions::can('recruitment', 'edit') && $this->record->stage !== 'hired' && in_array($to, self::steps(), true), 403);
        app(Recruitment::class)->move($this->record, $to);
        $this->record = $this->record->fresh();
    }

    /** @return array<int, string> হাতে বদলানো যায় এমন ধাপ */
    public static function steps(): array
    {
        return array_values(array_diff(array_keys(JobApplicant::STAGES), ['hired', 'interview']));
    }
}
