@php
    $s = $this->stats();
    $sum = $s->summary();
    $daily = $s->daily();
    $max = max(1, $daily->max('visitors'));
    $sources = $s->bySource();
    $srcTotal = max(1, $sources->sum('sessions'));
    $devices = $s->byDevice();
    $devTotal = max(1, $devices->sum('visitors'));
    $n = fn ($v) => number_format((float) $v);
    $label = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'google' => 'Google', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'direct' => 'Direct / typed', 'search' => 'Other search', 'other' => 'Other sites'];
    $colors = ['#8F2252', '#F06292', '#4CAF7A', '#2F80ED', '#F2B33D', '#9B6CF0', '#94A3B8', '#E07B39'];
@endphp

<x-filament-panels::page>
    <div class="nr-toolbar">
        @foreach ([7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days'] as $d => $text)
            <button type="button" wire:click="setDays({{ $d }})" class="nr-chip {{ $days === $d ? 'is-active' : '' }}">{{ $text }}</button>
        @endforeach
    </div>

    <div class="nr-stats nr-stats-4">
        @foreach ([
            ['Online now', $n($sum['online']), 'last 5 minutes', 'green'],
            ['Today', $n($sum['today_visitors']), $n($sum['today_views']).' page views', 'pink'],
            ['Unique visitors', $n($sum['visitors']), $n($sum['sessions']).' sessions', 'purple'],
            ['Page views', $n($sum['views']), $sum['pages_per_session'].' pages / session · conversion '.($sum['conversion'] ?? '—').'%', 'blue'],
        ] as [$t, $v, $h, $tone])
            <div class="nr-stat nr-tone-{{ $tone }}">
                <div class="nr-stat-body">
                    <div class="nr-stat-label">{{ $t }}</div>
                    <div class="nr-stat-value">{{ $v }}</div>
                    <div class="nr-stat-hint">{{ $h }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="nr-card">
        <div class="nr-card-head"><h3>Daily visitors</h3></div>
        @if ($sum['views'] === 0)
            <p class="nr-empty">No visits recorded yet. Visits are counted from the storefront automatically.</p>
        @else
            <div class="nr-bars" role="img" aria-label="Daily visitors">
                @foreach ($daily as $d)
                    <div class="nr-bar" style="height: {{ max(2, round($d['visitors'] / $max * 100)) }}%" title="{{ $d['date'] }}: {{ $d['visitors'] }} visitors, {{ $d['views'] }} views"></div>
                @endforeach
            </div>
            <div class="nr-bars-axis"><span>{{ $daily->first()['date'] }}</span><span>{{ $daily->last()['date'] }}</span></div>
        @endif
    </div>

    <div class="nr-grid-2">
        <div class="nr-card">
            <div class="nr-card-head"><h3>Where visitors come from</h3></div>
            @forelse ($sources as $i => $r)
                <div class="nr-meter">
                    <span class="nr-dot" style="background: {{ $colors[$i % 8] }}"></span>
                    <span class="nr-meter-label">{{ $label[$r['source']] ?? ucfirst($r['source']) }}</span>
                    <span class="nr-meter-track"><span style="width: {{ round($r['sessions'] / $srcTotal * 100) }}%; background: {{ $colors[$i % 8] }}"></span></span>
                    <span class="nr-meter-num">{{ round($r['sessions'] / $srcTotal * 100) }}% ({{ $n($r['sessions']) }})</span>
                </div>
            @empty
                <p class="nr-empty">No data yet.</p>
            @endforelse
        </div>
        <div class="nr-card">
            <div class="nr-card-head"><h3>Devices</h3></div>
            @forelse ($devices as $i => $r)
                <div class="nr-meter">
                    <span class="nr-dot" style="background: {{ $colors[$i % 8] }}"></span>
                    <span class="nr-meter-label">{{ ucfirst($r['device']) }}</span>
                    <span class="nr-meter-track"><span style="width: {{ round($r['visitors'] / $devTotal * 100) }}%; background: {{ $colors[$i % 8] }}"></span></span>
                    <span class="nr-meter-num">{{ round($r['visitors'] / $devTotal * 100) }}% ({{ $n($r['visitors']) }})</span>
                </div>
            @empty
                <p class="nr-empty">No data yet.</p>
            @endforelse
        </div>
    </div>

    <div class="nr-card">
        <div class="nr-card-head"><h3>Top pages</h3></div>
        <div class="nr-table-wrap">
            <table class="nr-table">
                <thead><tr><th>Page</th><th>Type</th><th class="r">Views</th><th class="r">Visitors</th></tr></thead>
                <tbody>
                    @forelse ($s->topPages(15) as $r)
                        <tr>
                            <td><a href="{{ url($r['path']) }}" target="_blank" rel="noopener">{{ $r['path'] }}</a></td>
                            <td><span class="nr-pill nr-pill-gray">{{ str_replace('_', ' ', $r['type']) }}</span></td>
                            <td class="r">{{ $n($r['views']) }}</td>
                            <td class="r">{{ $n($r['visitors']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="nr-empty">No data yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
