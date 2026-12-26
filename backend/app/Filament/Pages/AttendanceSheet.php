<?php

namespace App\Filament\Pages;

use App\Models\Attendance;
use App\Models\Employee;
use App\Services\Hrm\HrService;
use App\Support\Modules;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

/** দিনের হাজিরা শিট (ফেজ ১৪): প্রতিটা কর্মীর অবস্থা/সময় বদলালেই সেভ; CSV ইমপোর্ট */
class AttendanceSheet extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $title = 'Attendance';
    protected static ?string $slug = 'hr/attendance';
    protected static string $view = 'filament.pages.attendance-sheet';
    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public ?string $date = null;

    /** @var array<int, array{status?: string, in?: ?string, out?: ?string}> */
    public array $rows = [];

    /** @var array<int, array<int, string>> মেশিনের সব পাঞ্চ (দেখানোর জন্য) */
    public array $punches = [];

    public static function canAccess(): bool
    {
        return Modules::enabled('hrm') && \App\Support\Permissions::canOpen(static::class);
    }

    public function mount(): void
    {
        $this->date = $this->date ? Carbon::parse($this->date)->toDateString() : now()->toDateString();
        $this->load();
    }

    public function updatedDate(): void
    {
        $this->date = Carbon::parse($this->date ?: now())->toDateString();
        $this->load();
    }

    private function load(): void
    {
        $saved = Attendance::whereDate('date', $this->date)->get()->keyBy('employee_id');
        $this->rows = $this->employees()->mapWithKeys(fn ($e) => [$e->id => [
            'status' => $saved[$e->id]->status ?? '',
            'in' => isset($saved[$e->id]) && $saved[$e->id]->check_in ? substr($saved[$e->id]->check_in, 0, 5) : '',
            'out' => isset($saved[$e->id]) && $saved[$e->id]->check_out ? substr($saved[$e->id]->check_out, 0, 5) : '',
        ]])->all();
        $this->punches = \App\Services\Hrm\Biometric::on() ? \App\Services\Hrm\Biometric::dayPunches(array_keys($this->rows), $this->date) : [];
    }

    public function employees()
    {
        return Employee::with('designation')->where('joining_date', '<=', $this->date)
            ->where(fn ($q) => $q->where('status', 'active')->orWhere('exit_date', '>=', $this->date))->orderBy('name')->get();
    }

    public function isOffDay(): bool
    {
        return app(HrService::class)->isOff(Carbon::parse($this->date));
    }

    public function updatedRows($value, $key): void
    {
        [$id] = explode('.', $key);
        $e = Employee::find((int) $id);
        $r = $this->rows[$id] ?? [];
        if (! $e) {
            return;
        }
        if (($r['status'] ?? '') === '') {
            Attendance::where('employee_id', $e->id)->whereDate('date', $this->date)->delete();

            return;
        }
        app(HrService::class)->mark($e, $this->date, $r['status'], $r['in'] ?: null, $r['out'] ?: null);
    }

    public function shift(int $days): void
    {
        $this->date = Carbon::parse($this->date)->addDays($days)->toDateString();
        $this->load();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('allPresent')->label('Mark everyone present')->icon('heroicon-o-check')->color('gray')
                ->requiresConfirmation()->modalDescription('Only people with no status yet are marked present.')
                ->action(function () {
                    $hr = app(HrService::class);
                    foreach ($this->employees() as $e) {
                        $s = HrService::shiftOf($e->id, $this->date);
                        if (($this->rows[$e->id]['status'] ?? '') === '' && ! $s?->off) { // রোস্টারে Off হলে বাদ
                            $hr->mark($e, $this->date, 'present', $s ? $s->start() : HrService::officeStart());
                        }
                    }
                    $this->load();
                    Notification::make()->title('Marked present')->success()->send();
                }),
            Action::make('import')->label('Import CSV')->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->modalDescription('Columns: employee_code, date, check_in, check_out, status (present, late, half_day, absent, leave). Export from the fingerprint machine or Excel as CSV.')
                ->form([Forms\Components\FileUpload::make('file')->label('CSV file')->required()->disk('local')->directory('imports')->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])])
                ->action(function (array $data) {
                    $res = app(HrService::class)->importCsv(\Storage::disk('local')->path($data['file']));
                    \Storage::disk('local')->delete($data['file']);
                    $this->load();
                    Notification::make()->title($res['saved'].' rows saved'.($res['errors'] ? ' — '.count($res['errors']).' problems' : ''))
                        ->body(implode("\n", $res['errors']))->{$res['errors'] ? 'warning' : 'success'}()->send();
                }),
        ];
    }
}
