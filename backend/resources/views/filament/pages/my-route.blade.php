@php
    use App\Filament\Support\Ui;
    use App\Models\SrRoute;
    $routes = $this->myRoutes();
    $cur = $this->current();
    $outlets = $this->outlets();
    $pg = $this->progress();
    $today = App\Services\FieldSales\FieldSales::dayKey();
    $done = $outlets->filter(fn ($o) => $o['visit'])->count();
@endphp
<x-filament-panels::page>
    <div class="nr-rd-stats">
        <div class="nr-card"><span>Sales this month</span><b>{{ Ui::money($pg['sales']) }}</b></div>
        <div class="nr-card"><span>Target</span><b>{{ $pg['target'] > 0 ? Ui::money($pg['target']).' · '.$pg['pct'].'%' : 'Not set' }}</b></div>
        <div class="nr-card"><span>Visits / orders this month</span><b>{{ $pg['visits'] }} / {{ $pg['ordered'] }}</b></div>
        <div class="nr-card"><span>Today on this route</span><b>{{ $done }} / {{ $outlets->count() }}</b></div>
    </div>
    @if ($pg['target'] > 0)
        <div class="nr-fs-bar"><i style="width: {{ min(100, $pg['pct']) }}%"></i></div>
    @endif

    @if ($routes->isEmpty())
        <div class="nr-card nr-empty">No route is given to you yet. Ask the office to add your route (Customers → SR routes).</div>
    @else
        <div class="nr-fs-routes">
            @foreach ($routes as $r)
                <button type="button" wire:click="$set('route', {{ $r->id }})" @class(['nr-vm-tab', 'is-on' => $cur?->id === $r->id])>
                    {{ $r->name }} ({{ $r->customers_count }}){{ $r->runsOn($today) ? ' · today' : '' }}
                </button>
            @endforeach
            <span style="margin-left:auto">{{ $this->addShopAction }}</span>
        </div>

        <div class="nr-rd-list">
            @forelse ($outlets as $row)
                @php $c = $row['customer']; $v = $row['visit']; @endphp
                <div @class(['nr-card', 'nr-rd-item', 'nr-fs-done' => $v])>
                    <div class="nr-rd-top">
                        <b>{{ $c->business_name ?: $c->name }}</b>
                        @if ($c->dealer_status === 'approved')
                            {!! Ui::pill('Dealer', 'violet')->toHtml() !!}
                        @endif
                        @if ($v)
                            {!! Ui::pill(App\Models\SrVisit::RESULTS[$v->result].' '.$v->visited_at->format('g:i A'), $v->result === 'ordered' ? 'green' : 'gray')->toHtml() !!}
                        @endif
                    </div>
                    <div class="nr-rd-name">{{ $c->name }} · <a href="tel:{{ $c->phone }}">{{ $c->phone }}</a></div>
                    @if ($c->address)
                        <div class="nr-rd-addr">{{ $c->address }}</div>
                    @endif
                    <div class="nr-rd-actions">
                        {{ ($this->orderAction)(['id' => $c->id]) }}
                        {{ ($this->noOrderAction)(['id' => $c->id]) }}
                    </div>
                </div>
            @empty
                <div class="nr-card nr-empty">No shops on this route yet. Use <b>Add shop</b>.</div>
            @endforelse
        </div>
    @endif
</x-filament-panels::page>
