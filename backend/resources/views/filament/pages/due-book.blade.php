@php
    $t = $this->totals();
    $m = fn ($v) => '৳ '.\App\Services\Report\DashboardData::bdt((float) $v);
@endphp
<x-filament-panels::page>
    <div class="nr-stats nr-stats-4">
        @foreach ([
            ['Total due', $m($t['due']), 'shop bills not yet paid', 'pink'],
            ['Customers', number_format($t['customers']), 'who owe you', 'purple'],
            ['Instalments overdue', number_format($t['overdue']), 'date passed, not paid', $t['overdue'] ? 'orange' : 'green'],
            ['Collected this month', $m($t['collected_month']), 'due collections', 'green'],
        ] as [$label, $value, $hint, $tone])
            <div class="nr-stat nr-tone-{{ $tone }}">
                <div class="nr-stat-body">
                    <div class="nr-stat-label">{{ $label }}</div>
                    <div class="nr-stat-value">{{ $value }}</div>
                    <div class="nr-stat-hint">{{ $hint }}</div>
                </div>
            </div>
        @endforeach
    </div>

    {{ $this->table }}
</x-filament-panels::page>
