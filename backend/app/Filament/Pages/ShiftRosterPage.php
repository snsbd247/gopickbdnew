<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ShiftResource;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Shift;
use App\Services\Hrm\HrService;
use App\Services\Hrm\Roster;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Throwable;

/** শিফট রোস্টার (v1.47.0, plan.md §১৪.ট-১০): সপ্তাহের গ্রিড, কর্মী × দিন → শিফট বা Off; বদলালেই সেভ */
class ShiftRosterPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-table-cells';
    protected static ?string $title = 'Shift roster';
    protected static ?string $slug = 'hr/roster';
    protected static string $view = 'filament.pages.shift-roster';
    protected static bool $shouldRegisterNavigation = false;

    /** সপ্তাহের প্রথম দিন (শনিবার) */
    #[Url]
    public string $week = '';

    /** @var array<int, array<string, string>> employee id => Y-m-d => 'off' | shift id | '' */
    public array $grid = [];

    private ?Collection $staff = null;

    public static function canAccess(): bool
    {
        return Roster::on() && Permissions::canOpen(static::class);
    }

    public function mount(): void
    {
        $this->week = self::weekStart(preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->week) ? $this->week : now()->toDateString());
        $this->load();
    }

    private static function weekStart(string $d): string
    {
        try {
            return Carbon::parse($d)->startOfWeek(Carbon::SATURDAY)->toDateString();
        } catch (Throwable) {
            return now()->startOfWeek(Carbon::SATURDAY)->toDateString();
        }
    }

    private function load(): void
    {
        $this->grid = app(Roster::class)->week($this->employees()->modelKeys(), $this->week);
    }

    public function employees(): Collection
    {
        return $this->staff ??= Employee::with('designation')->where('joining_date', '<=', Carbon::parse($this->week)->addDays(6)->toDateString())
            ->where(fn ($q) => $q->where('status', 'active')->orWhere('exit_date', '>=', $this->week))->orderBy('name')->get();
    }

    /** @return Carbon[] */
    public function days(): array
    {
        return array_map(fn ($i) => Carbon::parse($this->week)->addDays($i), range(0, 6));
    }

    /** বাছার তালিকা: চালু শিফট + এই সপ্তাহে আগে থেকে বসানো বন্ধ শিফট */
    public function shifts(): Collection
    {
        $used = collect($this->grid)->flatten()->filter(fn ($v) => ctype_digit((string) $v))->unique();

        return Shift::where('is_active', true)->orWhereIn('id', $used)->orderBy('start_time')->get();
    }

    public function editable(): bool
    {
        return app(Roster::class)->canEdit();
    }

    /** রোস্টারে না থাকা দিন: সাধারণ নিয়মে ছুটি কিনা */
    public function usualOff(): array
    {
        $hr = app(HrService::class);
        $holidays = Holiday::whereBetween('date', [$this->week, Carbon::parse($this->week)->addDays(6)->toDateString()])->get()->map(fn ($h) => $h->date->toDateString())->all();

        return collect($this->days())->mapWithKeys(fn ($d) => [$d->toDateString() => $hr->isOff($d, $holidays)])->all();
    }

    /** অনুমোদিত ছুটির দিন: "emp|Y-m-d" => ধরন */
    public function onLeave(): array
    {
        $end = Carbon::parse($this->week)->addDays(6)->toDateString();
        $out = [];
        foreach (LeaveRequest::with('type')->where('status', 'approved')->where('from_date', '<=', $end)->where('to_date', '>=', $this->week)->get() as $l) {
            foreach ($this->days() as $d) {
                if ($d->betweenIncluded($l->from_date, $l->to_date)) {
                    $out[$l->employee_id.'|'.$d->toDateString()] = $l->type?->name ?? 'Leave';
                }
            }
        }

        return $out;
    }

    public function updatedGrid($value, $key): void
    {
        [$id, $date] = array_pad(explode('.', $key), 2, '');
        $this->put((int) $id, [$date], (string) $value);
    }

    /** এক কর্মীর পুরো সপ্তাহ: ছুটির দিন (সাপ্তাহিক/সরকারি) Off, বাকিগুলোতে এই শিফট */
    public function fillWeek(int $id, string $value): void
    {
        if ($value === '') {
            return;
        }
        if ($value === 'clear' || $value === 'off') {
            $this->put($id, array_map(fn ($d) => $d->toDateString(), $this->days()), $value === 'off' ? 'off' : '');

            return;
        }
        $off = array_keys(array_filter($this->usualOff()));
        $this->put($id, array_values(array_diff(array_map(fn ($d) => $d->toDateString(), $this->days()), $off)), $value);
        $this->put($id, $off, 'off');
    }

    private function put(int $employeeId, array $dates, string $value): void
    {
        abort_unless($this->editable(), 403);
        $valid = array_map(fn ($d) => $d->toDateString(), $this->days());
        $e = Employee::find($employeeId); // শাখার স্কোপসহ
        try {
            foreach (array_intersect($dates, $valid) as $d) {
                if ($e) {
                    app(Roster::class)->set($e, $d, $value);
                }
            }
        } catch (Throwable $ex) {
            Notification::make()->title($ex->getMessage())->danger()->send();
        }
        $this->load();
    }

    public function shift(int $weeks): void
    {
        $this->week = Carbon::parse($this->week)->addWeeks($weeks)->toDateString();
        $this->staff = null;
        $this->load();
    }

    public function updatedWeek(): void
    {
        $this->week = self::weekStart($this->week ?: now()->toDateString());
        $this->staff = null;
        $this->load();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('shifts')->label('Shifts')->icon('heroicon-o-clock')->color('gray')
                ->visible(fn () => ShiftResource::canAccess())->url(fn () => ShiftResource::getUrl()),
            Action::make('copy')->label('Copy last week')->icon('heroicon-o-document-duplicate')
                ->visible(fn () => $this->editable())
                ->modalDescription('Puts the shifts of the week before into this week.')
                ->form([Forms\Components\Toggle::make('replace')->label('Replace days already filled in')->helperText('Off: only empty days are filled.')])
                ->action(function (array $data) {
                    abort_unless($this->editable(), 403);
                    $n = app(Roster::class)->copyWeek($this->employees()->modelKeys(), $this->week, (bool) ($data['replace'] ?? false));
                    $this->load();
                    Notification::make()->title($n ? $n.' days copied' : 'Nothing to copy')->{$n ? 'success' : 'warning'}()->send();
                }),
        ];
    }
}
