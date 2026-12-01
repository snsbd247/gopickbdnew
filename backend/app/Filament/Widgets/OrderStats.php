<?php

namespace App\Filament\Widgets;

use App\Models\Order;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class OrderStats extends BaseWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $today = Order::whereDate('created_at', today());
        $notCancelled = fn ($q) => $q->whereNotIn('status', [Order::CANCELLED, Order::RETURNED]);
        $month = Order::where('created_at', '>=', now()->startOfMonth());

        return [
            Stat::make("Today's orders", (clone $today)->count())
                ->description('Landing page: '.(clone $today)->where('source', Order::SOURCE_LANDING)->count())
                ->color('primary'),
            Stat::make('Pending', Order::where('status', Order::PENDING)->count())
                ->description('Needs confirmation call')->color('warning'),
            Stat::make("Today's sales", '৳'.number_format((float) $notCancelled(clone $today)->sum('total')))
                ->description('Excluding cancelled/returned')->color('success'),
            Stat::make('This month', '৳'.number_format((float) $notCancelled(clone $month)->sum('total')))
                ->description((clone $month)->count().' orders'),
            Stat::make('Return rate (30 days)', $this->returnRate())
                ->description('Returned ÷ (delivered + returned)')->color('danger'),
        ];
    }

    private function returnRate(): string
    {
        $s = (new \App\Services\Report\ReportService(now()->subDays(29)->toDateString(), now()->toDateString()))->summary();

        return $s['return_rate'] === null ? '—' : $s['return_rate'].'%';
    }
}
