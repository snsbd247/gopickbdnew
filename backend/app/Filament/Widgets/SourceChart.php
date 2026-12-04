<?php

namespace App\Filament\Widgets;

use App\Services\Report\ReportService;
use Filament\Widgets\ChartWidget;

/** এই মাসের অর্ডার — সোর্স অনুযায়ী */
class SourceChart extends ChartWidget
{
    protected static ?string $heading = 'Orders by source — this month';
    protected static ?int $sort = 3;
    protected static ?string $maxHeight = '240px';

    protected function getData(): array
    {
        $rows = (new ReportService)->bySource();

        return [
            'datasets' => [[
                'label' => 'Orders',
                'data' => $rows->pluck('orders')->all(),
                'backgroundColor' => [\App\Services\Theme\ThemeColors::adminBrand(), '#E2A33B', '#25D366', '#1877F2', '#6B7280'],
            ]],
            'labels' => $rows->pluck('source')->all(),
        ];
    }

    protected function getOptions(): array
    {
        return ['scales' => ['x' => ['display' => false], 'y' => ['display' => false]], 'plugins' => ['legend' => ['position' => 'right']]];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
