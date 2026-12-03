@php
    use App\Services\Report\MisReport;
    $menu = $this::menu();
    $t = $this->data();
    $types = $t['types'];
    $numeric = fn (?string $type) => in_array($type, ['money', 'qty', 'int', 'pct'], true);
    $fmt = function ($v, ?string $type) {
        if ($v === null) return '—';
        if ($v === '') return '';
        return match ($type) {
            'money' => ($v < 0 ? '−' : '').'৳'.number_format(abs((float) $v), fmod((float) $v, 1) ? 2 : 0),
            'qty' => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'),
            'int' => number_format((float) $v),
            'pct' => rtrim(rtrim(number_format((float) $v, 1), '0'), '.').'%',
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $v) ? \Carbon\Carbon::parse($v)->format('d M Y') : $v,
            'month' => preg_match('/^\d{4}-\d{2}$/', (string) $v) ? \Carbon\Carbon::parse($v.'-01')->format('M Y') : $v,
            default => $v,
        };
    };
    // ব্যাজের রং: লেখা দেখে
    $badge = function ($v) {
        $s = strtolower((string) $v);
        if (preg_match('/expired|cancel|damag/', $s)) return 'red';
        if (preg_match('/return|adjust|weight|count/', $s)) return 'amber';
        if (preg_match('/^(\d+) days?$/', $s, $m)) return (int) $m[1] <= 15 ? 'amber' : 'green';
        return 'gray';
    };

    // উপরের হিসাব: মোটের সারির প্রথম ৪টা সংখ্যা
    $tones = ['green', 'blue', 'purple', 'yellow'];
    $kpis = [];
    foreach ($t['cols'] as $k => $label) {
        if (count($kpis) < 4 && $t['total'] && $numeric($types[$k] ?? null) && ($t['total'][$k] ?? null) !== null && ($types[$k] ?? '') !== 'pct') {
            $kpis[] = [$label, $fmt($t['total'][$k], $types[$k])];
        }
    }

    // সময় ধরে রিপোর্ট হলে বার চার্ট
    $first = array_key_first($t['cols']);
    $chartKey = collect(['total', 'net', 'sales', 'amount'])->first(fn ($k) => isset($t['cols'][$k]));
    $timeSeries = in_array($types[$first] ?? null, ['date', 'month'], true) || $first === 'hour';
    $bars = ($timeSeries && $chartKey && count($t['rows']) > 1) ? array_map(fn ($r) => [(string) $r[$first], (float) $r[$chartKey]], $t['rows']) : [];
    $maxBar = $bars ? max(1, max(array_map(fn ($b) => abs($b[1]), $bars))) : 1;

    // কোন দ্রুত বাছাই চালু
    $presets = ['today' => 'Today', '7d' => '7 days', 'month' => 'This month', 'lastMonth' => 'Last month', 'year' => 'This year'];
    $range = [
        'today' => [now()->toDateString(), now()->toDateString()],
        '7d' => [now()->subDays(6)->toDateString(), now()->toDateString()],
        'month' => [now()->startOfMonth()->toDateString(), now()->toDateString()],
        'lastMonth' => [now()->subMonthNoOverflow()->startOfMonth()->toDateString(), now()->subMonthNoOverflow()->endOfMonth()->toDateString()],
        'year' => [now()->startOfYear()->toDateString(), now()->toDateString()],
    ];
@endphp

<x-filament-panels::page class="nr-mis">
    {{-- প্রিন্টে উপরে দোকানের নাম, রিপোর্ট আর তারিখ --}}
    <div class="nr-mis-print-head">
        <strong>{{ \App\Support\Brand::name() }}</strong>
        <span>{{ MisReport::title($cat, $r) }} · {{ \Carbon\Carbon::parse($from)->format('d M Y') }} – {{ \Carbon\Carbon::parse($to)->format('d M Y') }}</span>
        @if ($this::ownOnly())<span>Cashier: {{ auth()->user()->name }}</span>@endif
    </div>

    <nav class="nr-mis-cats" aria-label="Report groups" x-data x-init="$nextTick(() => $el.querySelector('.on')?.scrollIntoView({ inline: 'center', block: 'nearest' }))">
        @foreach ($menu as $key => $list)
            <button type="button" wire:click="$set('cat', '{{ $key }}')" @class(['on' => $key === $cat])>
                <x-filament::icon :icon="MisReport::CATALOG[$key][1]" />{{ MisReport::CATALOG[$key][0] }}
            </button>
        @endforeach
    </nav>

    <section class="nr-card nr-mis-tools">
        @if (count($menu[$cat] ?? []) > 1)
            <div class="nr-mis-reports" role="tablist" aria-label="Reports" x-data x-init="$nextTick(() => $el.querySelector('.on')?.scrollIntoView({ inline: 'center', block: 'nearest' }))">
                @foreach ($menu[$cat] as $slug => $title)
                    <button type="button" role="tab" aria-selected="{{ $slug === $r ? 'true' : 'false' }}" wire:click="$set('r', '{{ $slug }}')" @class(['on' => $slug === $r])>{{ $title }}</button>
                @endforeach
            </div>
        @endif
        <div class="nr-mis-dates">
            <div class="nr-mis-range">
                <x-filament::icon icon="heroicon-o-calendar-days" />
                <input type="date" wire:model.live="from" max="{{ now()->toDateString() }}" aria-label="From">
                <span>→</span>
                <input type="date" wire:model.live="to" max="{{ now()->toDateString() }}" aria-label="To">
            </div>
            <div class="nr-mis-presets">
                @foreach ($presets as $k => $label)
                    <button type="button" wire:click="preset('{{ $k }}')" @class(['on' => $range[$k] === [$from, $to]])>{{ $label }}</button>
                @endforeach
            </div>
        </div>
    </section>

    <div class="nr-mis-body" wire:loading.class="nr-mis-busy">
        @if (! empty($t['cards']))
            <div class="nr-mis-stats">
                @foreach ($t['cards'] as [$label, $value, $type, $hint, $icon, $tone])
                    <div class="nr-stat nr-tone-{{ $tone }}">
                        <span class="nr-icon-box"><x-filament::icon :icon="$icon" class="nr-icon" /></span>
                        <div class="nr-stat-body">
                            <div class="nr-stat-label">{{ $label }}</div>
                            <div @class(['nr-stat-value', 'neg' => $value < 0])>{{ $fmt($value, $type) }}</div>
                            <div class="nr-stat-hint">{{ $hint }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        @elseif ($kpis)
            <div class="nr-mis-kpis">
                @foreach ($kpis as $i => [$label, $value])
                    <div class="nr-mis-kpi nr-tone-{{ $tones[$i % 4] }}"><span>{{ $label }}</span><b>{{ $value }}</b></div>
                @endforeach
            </div>
        @endif

        @if ($bars)
            <section class="nr-card nr-mis-chart">
                <div class="nr-card-head"><h3>{{ $t['cols'][$chartKey] }} by {{ ($types[$first] ?? '') === 'month' ? 'month' : ($first === 'hour' ? 'hour' : 'day') }}</h3><span class="nr-mis-count">{{ count($bars) }} {{ ($types[$first] ?? '') === 'month' ? 'months' : ($first === 'hour' ? 'hours' : 'days') }}</span></div>
                <div class="nr-mis-bars" role="img" aria-label="{{ $t['cols'][$chartKey] }} chart">
                    @foreach ($bars as [$label, $v])
                        <div class="bar" title="{{ $fmt($label, $types[$first] ?? null) }}: {{ $fmt($v, 'money') }}">
                            <i @class(['neg' => $v < 0]) style="height: {{ max(2, round(abs($v) / $maxBar * 100)) }}%"></i>
                        </div>
                    @endforeach
                </div>
                <div class="nr-mis-axis"><span>{{ $fmt($bars[0][0], $types[$first] ?? null) }}</span><span>{{ $fmt(end($bars)[0], $types[$first] ?? null) }}</span></div>
            </section>
        @endif

        <section class="nr-card nr-mis-table-card">
            <div class="nr-card-head nr-mis-table-head">
                <h3>{{ $t['subtitle'] ?? MisReport::title($cat, $r) }}</h3>
                <span class="nr-mis-count">{{ number_format(count($t['rows'])) }} {{ count($t['rows']) === 1 ? 'row' : 'rows' }}</span>
            </div>
            @if ($t['rows'] === [])
                <div class="nr-mis-empty">
                    <x-filament::icon icon="heroicon-o-document-magnifying-glass" />
                    <p>No data for this period.</p>
                    <small>Try a wider date range, like "This year".</small>
                </div>
            @else
                <div class="nr-mis-scroll">
                    <table class="nr-mis-table">
                        <thead><tr>
                            @foreach ($t['cols'] as $k => $label)
                                <th @class(['num' => $numeric($types[$k] ?? null)])>{{ $label }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                            @foreach ($t['rows'] as $row)
                                <tr>
                                    @foreach ($t['cols'] as $k => $label)
                                        @php($v = $row[$k] ?? '')
                                        <td data-label="{{ $label }}" @class(['num' => $numeric($types[$k] ?? null), 'neg' => $numeric($types[$k] ?? null) && is_numeric($v) && $v < 0])>
                                            @if (($types[$k] ?? null) === 'badge' && $v !== '')
                                                <span class="nr-mis-badge b-{{ $badge($v) }}">{{ $v }}</span>
                                            @else
                                                {{ $fmt($v, $types[$k] ?? null) }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                        @if ($t['total'])
                            <tfoot><tr>
                                @foreach ($t['cols'] as $k => $label)
                                    @php($v = $t['total'][$k] ?? '')
                                    <td data-label="{{ $label }}" @class(['num' => $numeric($types[$k] ?? null), 'blank' => $v === '' || $v === null, 'neg' => is_numeric($v) && $v < 0])>{{ $v === null ? '' : $fmt($v, in_array($types[$k] ?? null, ['date', 'month', 'badge'], true) ? null : ($types[$k] ?? null)) }}</td>
                                @endforeach
                            </tr></tfoot>
                        @endif
                    </table>
                </div>
            @endif
            @if ($t['note'])
                <p class="nr-mis-note"><x-filament::icon icon="heroicon-m-information-circle" />{{ $t['note'] }}</p>
            @endif
        </section>
    </div>
</x-filament-panels::page>
