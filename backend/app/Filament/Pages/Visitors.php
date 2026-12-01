<?php

namespace App\Filament\Pages;

use App\Services\Analytics\VisitorStats;
use Filament\Pages\Page;

/** সাইটের ভিজিটর: আজ, এখন অনলাইন, ইউনিক, পেজ ভিউ, সোর্স, ডিভাইস, টপ পেজ */
class Visitors extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-eye';
    protected static ?string $title = 'Visitors';
    protected static string $view = 'filament.pages.visitors';

    public int $days = 30;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->canManageCatalog();
    }

    public function setDays(int $days): void
    {
        $this->days = in_array($days, [7, 30, 90], true) ? $days : 30;
    }

    public function stats(): VisitorStats
    {
        return new VisitorStats($this->days);
    }
}
