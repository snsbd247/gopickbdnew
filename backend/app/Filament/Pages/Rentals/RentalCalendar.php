<?php

namespace App\Filament\Pages\Rentals;

use App\Services\Rentals\Rentals;
use App\Support\Permissions;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

/** কোন জিনিস কোন দিন কয়টা খালি (১৪ দিন) */
class RentalCalendar extends Page
{
    public const DAYS = 14;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $title = 'Rental calendar';
    protected static ?string $slug = 'rental-calendar';
    protected static string $view = 'filament.rentals.calendar';
    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public string $from = '';

    public static function canAccess(): bool
    {
        return Rentals::on() && Permissions::canOpen(static::class);
    }

    public function mount(): void
    {
        $this->from = $this->start()->toDateString();
    }

    public function start(): CarbonImmutable
    {
        return preg_match('/^20\d{2}-\d{2}-\d{2}$/', $this->from) && strtotime($this->from) ? CarbonImmutable::parse($this->from)->startOfDay() : CarbonImmutable::today();
    }

    public function step(int $by): void
    {
        $this->from = $this->start()->addDays($by > 0 ? self::DAYS : -self::DAYS)->toDateString();
    }
}
