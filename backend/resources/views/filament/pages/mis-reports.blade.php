@php
    use App\Services\Report\MisReport;
    $menu = $this::menu();
    $t = $this->data();
    $fmt = function ($v, ?string $type) {
        if ($v === null || $v === '') return $v === null && $type ? '—' : '';
        return match ($type) {
            'money' => ($v < 0 ? '−' : '').'৳'.number_format(abs((float) $v), fmod((float) $v, 1) ? 2 : 0),
            'qty' => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'),
            'int' => number_format((float) $v),
            'pct' => rtrim(rtrim(number_format((float) $v, 1), '0'), '.').'%',
            default => $v,
        };
    };
@endphp

<x-filament-panels::page class="nr-mis">
    {{-- প্রিন্টে উপরে দোকানের নাম, রিপোর্ট আর তারিখ --}}
    <div class="nr-mis-print-head">
        <strong>{{ \App\Support\Brand::name() }}</strong>
        <span>{{ MisReport::title($cat, $r) }} · {{ \Carbon\Carbon::parse($from)->format('d M Y') }} – {{ \Carbon\Carbon::parse($to)->format('d M Y') }}</span>
        @if ($this::ownOnly())<span>Cashier: {{ auth()->user()->name }}</span>@endif
    </div>

    <nav class="nr-mis-cats" aria-label="Report groups">
        @foreach ($menu as $key => $list)
            <button type="button" wire:click="$set('cat', '{{ $key }}')" @class(['on' => $key === $cat])>
                <x-filament::icon :icon="MisReport::CATALOG[$key][1]" />{{ MisReport::CATALOG[$key][0] }}
            </button>
        @endforeach
    </nav>

    <div class="nr-mis-bar">
        @if (count($menu[$cat] ?? []) > 1)
            <select wire:model.live="r" aria-label="Report" class="nr-mis-select">
                @foreach ($menu[$cat] as $slug => $title)
                    <option value="{{ $slug }}">{{ $title }}</option>
                @endforeach
            </select>
        @endif
        <label>From <input type="date" wire:model.live="from" max="{{ now()->toDateString() }}"></label>
        <label>To <input type="date" wire:model.live="to" max="{{ now()->toDateString() }}"></label>
        <span class="nr-mis-presets">
            @foreach (['today' => 'Today', '7d' => '7 days', 'month' => 'This month', 'lastMonth' => 'Last month', 'year' => 'This year'] as $k => $label)
                <button type="button" wire:click="preset('{{ $k }}')">{{ $label }}</button>
            @endforeach
        </span>
    </div>

    <div wire:loading.class="nr-mis-busy">
        @if (! empty($t['cards']))
            <div class="nr-mis-cards">
                @foreach ($t['cards'] as [$label, $value, $type, $hint])
                    <div class="nr-mis-card">
                        <span>{{ $label }}</span>
                        <b @class(['neg' => is_numeric($value) && $value < 0])>{{ $fmt($value, $type) }}</b>
                        <small>{{ $hint }}</small>
                    </div>
                @endforeach
            </div>
            <h3 class="nr-mis-sub">{{ $t['subtitle'] ?? '' }}</h3>
        @endif

        <div class="nr-card nr-mis-table-card">
            @if ($t['rows'] === [])
                <p class="nr-empty">No data for this period.</p>
            @else
                <table class="nr-mis-table">
                    <thead><tr>
                        @foreach ($t['cols'] as $k => $label)
                            <th @class(['num' => isset($t['types'][$k])])>{{ $label }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($t['rows'] as $row)
                            <tr>
                                @foreach ($t['cols'] as $k => $label)
                                    <td data-label="{{ $label }}" @class(['num' => isset($t['types'][$k]), 'neg' => isset($t['types'][$k]) && is_numeric($row[$k] ?? null) && $row[$k] < 0])>{{ $fmt($row[$k] ?? '', $t['types'][$k] ?? null) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                    @if ($t['total'])
                        <tfoot><tr>
                            @foreach ($t['cols'] as $k => $label)
                                @php($v = $t['total'][$k] ?? '')
                                <td data-label="{{ $label }}" @class(['num' => isset($t['types'][$k]), 'blank' => $v === '' || $v === null])>{{ $v === null ? '' : $fmt($v, $t['types'][$k] ?? null) }}</td>
                            @endforeach
                        </tr></tfoot>
                    @endif
                </table>
            @endif
            @if ($t['note'])<p class="nr-mis-note">{{ $t['note'] }}</p>@endif
        </div>
    </div>

</x-filament-panels::page>
