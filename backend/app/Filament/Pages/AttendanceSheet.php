<?php

namespace App\Filament\Pages;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Services\Hrm\AttendanceMonth;
use App\Services\Hrm\HrService;
use App\Support\Modules;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * হাজিরা (ফেজ ১৪): Daily = প্রতিটা কর্মীর অবস্থা/সময় বদলালেই সেভ, CSV ইমপোর্ট;
 * Monthly report = কর্মী × দিন আর মোট, A4 ও Excel (v1.54.0)। খোঁজা আর বিভাগ দুই জায়গাতেই, অবস্থার ফিল্টার Daily-তে।
 */
class AttendanceSheet extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $title = 'Attendance';
    protected static ?string $slug = 'hr/attendance';
    protected static string $view = 'filament.pages.attendance-sheet';
    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public ?string $date = null;

    /** 'day' | 'month' */
    #[Url]
    public string $tab = 'day';

    #[Url]
    public string $month = '';

    #[Url]
    public string $q = '';

    #[Url]
    public string $dept = '';

    /** Daily: '' | present | late | early | absent | leave | half_day | holiday | none */
    #[Url]
    public string $show = '';

    /** Monthly: যার দিনের বিবরণ খোলা */
    public ?int $person = null;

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
        try {
            $this->date = $this->date ? Carbon::parse($this->date)->toDateString() : now()->toDateString();
        } catch (\Throwable) {
            $this->date = now()->toDateString(); // হাতে লেখা ভুল লিংক
        }
        $this->tab = $this->tab === 'month' ? 'month' : 'day';
        $this->month = AttendanceMonth::month($this->month);
        $this->load();
    }

    public function open(string $tab): void
    {
        // দিন থেকে মাসে গেলে সেই দিনের মাসটাই
        if ($tab === 'month' && $this->tab !== 'month') {
            $this->month = substr((string) $this->date, 0, 7);
        }
        $this->tab = $tab === 'month' ? 'month' : 'day';
        $this->person = null;
        $this->load();
    }

    public function updatedMonth(): void
    {
        $this->month = AttendanceMonth::month($this->month);
    }

    public function moveMonth(int $n): void
    {
        $this->month = Carbon::parse($this->month.'-01')->addMonths($n)->format('Y-m');
    }

    /** মাসের তালিকা থেকে একটা দিনে */
    public function goDay(string $date): void
    {
        $this->tab = 'day';
        $this->date = $date;
        $this->updatedDate();
    }

    public function clearFilters(): void
    {
        $this->q = $this->dept = $this->show = '';
    }

    /** @return array<int, string> */
    public function departments(): array
    {
        return Department::orderBy('name')->pluck('name', 'id')->all();
    }

    /** মাসের তথ্য (Monthly ট্যাব) */
    public function monthData(): array
    {
        $start = Carbon::parse($this->month.'-01');

        return app(AttendanceMonth::class)->build($this->month,
            AttendanceMonth::staff($start->toDateString(), $start->copy()->endOfMonth()->toDateString(), $this->q, (int) $this->dept ?: null)->get());
    }

    /** এক জনের আজকের সারি কোন ফিল্টারগুলোতে পড়ে (দেরি আর আগে বের সময় ধরে, তাই "present"-ও "late" হতে পারে) */
    public function tags(int $id): array
    {
        $r = $this->rows[$id] ?? [];
        $status = ($r['status'] ?? '') ?: 'none';
        if ($status === 'half_day') {
            return ['half_day']; // দেরি বা আগে বের হওয়া নয়
        }
        $s = HrService::shiftOf($id, $this->date);

        return array_values(array_unique(array_filter([
            $status, $status === 'late' ? 'present' : null,
            HrService::lateMinutes($r['in'] ?? null, $s) > 0 ? 'late' : null,
            HrService::earlyMinutes($r['out'] ?? null, $this->date, $s) > 0 ? 'early' : null,
        ])));
    }

    /** Daily-তে দেখানোর কর্মী: ফিল্টারের পরে */
    public function shown(): Collection
    {
        return $this->filtered()->when($this->show !== '', fn ($c) => $c->filter(fn ($e) => in_array($this->show, $this->tags($e->id), true))->values());
    }

    /** শুধু নাম আর বিভাগ ধরে (উপরের সংখ্যাগুলো এটার উপর) */
    public function filtered(): Collection
    {
        $staff = AttendanceMonth::staff((string) $this->date, (string) $this->date, $this->q, (int) $this->dept ?: null)->get();
        app(\App\Services\Hrm\Roster::class)->load($staff->modelKeys(), (string) $this->date, (string) $this->date); // একবারে, প্রতি কর্মীতে কুয়েরি নয়

        return $staff;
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
        return AttendanceMonth::staff((string) $this->date, (string) $this->date)->get();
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
            // মডেল ধরে মোছা: শুধু-দেখার অ্যাকাউন্ট (Shareholder) এখানেই আটকায়
            Attendance::where('employee_id', $e->id)->whereDate('date', $this->date)->get()->each->delete();

            return;
        }
        app(HrService::class)->mark($e, $this->date, $r['status'], $r['in'] ?: null, $r['out'] ?: null);
    }

    public function shift(int $days): void
    {
        $this->date = Carbon::parse($this->date)->addDays($days)->toDateString();
        $this->load();
    }

    private function reportUrl(?string $format = null): string
    {
        return route('admin.attendance.month', array_filter(['month' => $this->month, 'q' => trim($this->q), 'dept' => $this->dept, 'format' => $format]));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('printMonth')->label('Print / PDF')->icon('heroicon-o-printer')->color('gray')->visible(fn () => $this->tab === 'month')
                ->url(fn () => $this->reportUrl())->openUrlInNewTab(),
            Action::make('openExcel')->label('Excel')->icon('heroicon-o-table-cells')->visible(fn () => $this->tab === 'month')
                ->url(fn () => $this->reportUrl('xlsx')),
            Action::make('allPresent')->label('Mark everyone present')->icon('heroicon-o-check')->color('gray')->visible(fn () => $this->tab === 'day')
                ->requiresConfirmation()->modalDescription(fn () => 'Only people with no status yet are marked present.'.($this->q !== '' || $this->dept !== '' ? ' Only the '.$this->filtered()->count().' staff in the list now.' : ''))
                ->action(function () {
                    $hr = app(HrService::class);
                    foreach ($this->filtered() as $e) {
                        $s = HrService::shiftOf($e->id, $this->date);
                        if (($this->rows[$e->id]['status'] ?? '') === '' && ! $s?->off) { // রোস্টারে Off হলে বাদ
                            $hr->mark($e, $this->date, 'present', $s ? $s->start() : HrService::officeStart());
                        }
                    }
                    $this->load();
                    Notification::make()->title('Marked present')->success()->send();
                }),
            Action::make('import')->label('Import CSV')->icon('heroicon-o-arrow-up-tray')->color('gray')->visible(fn () => $this->tab === 'day')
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
