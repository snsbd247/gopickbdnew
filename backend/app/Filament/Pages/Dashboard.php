<?php

namespace App\Filament\Pages;

use App\Services\Report\DashboardData;
use Filament\Pages\Dashboard as BaseDashboard;

/** অ্যাডমিন ড্যাশবোর্ড — মালিকের স্যাম্পল (design/Dashboard.png) অনুযায়ী */
class Dashboard extends BaseDashboard
{
    protected static ?string $navigationIcon = 'heroicon-o-home';
    protected static string $view = 'filament.pages.dashboard';

    /** উপরের তারিখ: today | yesterday | 7d | month */
    public string $range = 'today';

    /** Sales Overview: week | month | last_month | year */
    public string $period = 'month';

    /** রোলের পার্মিশন — না থাকলে লগইনের পরে প্রথম খোলা যায় এমন পেজে (LandingRedirect) */
    public static function canAccess(): bool
    {
        return \App\Support\Permissions::canOpen(static::class);
    }

    public function getHeading(): string
    {
        return '';
    }

    public function getWidgets(): array
    {
        return [];
    }

    public function updatedRange(string $v): void
    {
        $this->range = array_key_exists($v, DashboardData::RANGES) ? $v : 'today';
    }

    public function updatedPeriod(string $v): void
    {
        $this->period = array_key_exists($v, DashboardData::PERIODS) ? $v : 'month';
    }

    public function data(): DashboardData
    {
        return app(DashboardData::class);
    }

    public function greeting(): string
    {
        $h = (int) now()->format('G');

        return match (true) {
            $h < 12 => 'Good Morning',
            $h < 17 => 'Good Afternoon',
            default => 'Good Evening',
        };
    }

    public function rangeLabel(string $key): string
    {
        [$f, $t] = DashboardData::range($key);

        return $f->format('M j, Y').' – '.$t->format('M j, Y');
    }
}
