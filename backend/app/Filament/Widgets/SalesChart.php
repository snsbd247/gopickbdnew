<?php

namespace App\Filament\Widgets;

use App\Services\Report\ReportService;
use Filament\Widgets\ChartWidget;

/** গত ৩০ দিনের বিক্রি আর অর্ডার */
class SalesChart extends ChartWidget
{
    protected static ?string $heading = 'Sales — last 30 days';
    protected static ?int $sort = 2;
    protected int|string|array $columnSpan = 'full';
    protected static ?string $maxHeight = '260px';

    protected function getData(): array
    {
        $daily = (new ReportService(now()->subDays(29)->toDateString(), now()->toDateString()))->daily();

        return [
            'datasets' => [
                ['label' => 'Sales (৳)', 'data' => $daily->pluck('sales')->all(), 'borderColor' => \App\Services\Theme\ThemeColors::adminBrand(), 'backgroundColor' => \App\Services\Theme\ThemeColors::adminBrand().'1f', 'fill' => true, 'tension' => .3, 'yAxisID' => 'y'],
                ['label' => 'Orders', 'data' => $daily->pluck('orders')->all(), 'borderColor' => '#E2A33B', 'backgroundColor' => '#E2A33B', 'tension' => .3, 'yAxisID' => 'y1'],
            ],
            'labels' => $daily->pluck('date')->map(fn ($d) => date('d M', strtotime($d)))->all(),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => ['beginAtZero' => true, 'position' => 'left'],
                'y1' => ['beginAtZero' => true, 'position' => 'right', 'grid' => ['drawOnChartArea' => false], 'ticks' => ['precision' => 0]],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
