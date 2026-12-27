@php
    use App\Filament\Support\Ui;
    use App\Models\GarageWork;
    use App\Models\RepairPayment;
    use App\Services\Garage\Garage;
    use App\Support\Qty;
    $j = $this->record->loadMissing(['card.vehicle.customer', 'card.comebackOf', 'card.gateBy:id,name', 'works.mechanic:id,name', 'works.supplier:id,name', 'garageParts.product', 'photos', 'approvals.creator:id,name', 'payments.receiver:id,name', 'events.user:id,name', 'creator:id,name', 'order']);
    $c = $j->card;
    $v = $c->vehicle;
    $edit = $this->canWork();
    $state = $this->approval();
    $lines = app(Garage::class)->lines($j);
    $total = Garage::sum($lines);
    $last = $j->approvals->first();
    $others = Garage::openCards($v, $j->id);
    $due = $j->isOpen() ? 0 : app(Garage::class)->due($j);
    $left = $j->garageParts->whereNull('repair_part_id')->count();
@endphp
<x-filament-panels::page>
    <div class="nr-gr-steps" role="list" aria-label="Progress">
        @foreach ($this->steps() as [$name, $done])
            <span role="listitem" class="{{ $done ? 'done' : '' }}"><i aria-hidden="true">{{ $done ? '✓' : $loop->iteration }}</i>{{ $name }}</span>
        @endforeach
    </div>

    @if ($j->isOpen() && in_array($state, ['needed', 'waiting', 'rejected'], true))
        <div class="nr-gr-alert {{ $state }}">
            @if ($state === 'waiting')
                <b>Waiting for the customer.</b> Estimate {{ Ui::money($last->total) }} was sent {{ $last->created_at->diffForHumans() }}. If they agree on the phone, press Get approval and choose “agreed on the phone”.
            @elseif ($state === 'rejected')
                <b>The customer rejected the estimate</b> ({{ Ui::money($last->total) }}).{{ $last->note ? ' They wrote: “'.$last->note.'”' : '' }} Change the work or parts, then ask again.
            @else
                <b>Approval needed.</b> {{ $j->approvals->where('status', 'approved')->isNotEmpty() ? 'Something was added or a price went up after the last approval.' : 'The customer has not approved this estimate.' }} Work cannot start and parts cannot be taken until then.
            @endif
        </div>
    @endif
    @if ($others->isNotEmpty())
        <div class="nr-gr-alert waiting"><b>This vehicle has another open card:</b> @foreach ($others as $o)<a href="{{ \App\Filament\Resources\GarageJobResource::getUrl('view', ['record' => $o->id]) }}">{{ $o->job_no }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</div>
    @endif

    <div class="nr-tk-grid">
        <div style="display:grid;gap:1rem;min-width:0">
            <div class="nr-card">
                <h3 class="nr-ap-h">What the customer wants</h3>
                <p style="white-space:pre-line;margin:0">{{ $j->problem }}</p>
                @if ($c->comebackOf)<p style="margin:.6rem 0 0">{!! Ui::pill('Comeback', 'red')->toHtml() !!} of <a class="nr-link" href="{{ \App\Filament\Resources\GarageJobResource::getUrl('view', ['record' => $c->comeback_of]) }}">{{ $c->comebackOf->job_no }}</a> ({{ $c->comebackOf->created_at->format('d M Y') }})</p>@endif
                @if ($j->note)<p class="nr-empty" style="margin:.5rem 0 0">Private note: {{ $j->note }}</p>@endif
            </div>

            <div class="nr-card">
                <div class="nr-gr-head"><h3 class="nr-ap-h">Check-in</h3><div>{{ $this->addPhotoAction }} {{ $this->checkInAction }}</div></div>
                @if (! $c->checked_in_at)
                    <p class="nr-empty">Not checked in yet. Write the kilometres, fuel and what is inside, and take photos of dents.</p>
                @else
                    <div class="nr-gr-facts">
                        <div><span>Kilometres</span><b>{{ $c->km_in !== null ? number_format($c->km_in) : '—' }}</b></div>
                        <div><span>Fuel</span><b>{{ $c->fuelLabel() ?? '—' }}</b></div>
                        <div><span>Bay</span><b>{{ $c->bay ?: '—' }}</b></div>
                        <div class="wide"><span>Came with it</span><b>{{ implode(', ', $c->items ?? []) ?: '—' }}</b></div>
                    </div>
                @endif
                @if ($j->photos->isNotEmpty())
                    <div class="nr-gr-photos">
                        @foreach ($j->photos as $p)
                            <figure wire:key="ph{{ $p->id }}"><a href="{{ route('admin.garage.photo', $p->id) }}" target="_blank" rel="noopener"><img src="{{ route('admin.garage.photo', $p->id) }}" alt="{{ $p->note ?: 'Vehicle photo '.$loop->iteration }}" loading="lazy"></a>
                                @if ($p->note)<figcaption>{{ $p->note }}</figcaption>@endif
                                @if ($edit)<button type="button" wire:click="mountAction('removePhoto', { id: {{ $p->id }} })" aria-label="Delete photo {{ $loop->iteration }}">×</button>@endif</figure>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="nr-card">
                <div class="nr-gr-head"><h3 class="nr-ap-h">Inspection</h3><div>{{ $this->inspectionAction }}</div></div>
                @if ($c->inspection)<p style="white-space:pre-line;margin:0">{{ $c->inspection }}</p>@else<p class="nr-empty">Nothing written yet.</p>@endif
            </div>

            <div class="nr-card">
                <div class="nr-gr-head"><h3 class="nr-ap-h">Work</h3><div>{{ $this->packageAction }} {{ $this->addWorkAction }}</div></div>
                @forelse ($j->works as $w)
                    <div class="nr-gr-line" wire:key="w{{ $w->id }}">
                        <div class="main">
                            <b>{{ $w->name }}</b>
                            <span class="muted">{{ $w->supplier ? 'Outside: '.$w->supplier->name.' ('.Ui::money($w->outside_cost).')' : ($w->mechanic?->name ?? 'No mechanic yet') }}@if ($w->done_at) · done {{ $w->done_at->format('M j, g:i A') }}@endif</span>
                            @if ($w->note)<span class="muted">{{ $w->note }}</span>@endif
                        </div>
                        <div class="side"><b>{{ Ui::money($w->price) }}</b>{!! Ui::pill(...GarageWork::STATES[$w->status])->toHtml() !!}</div>
                        @if ($edit)
                            <div class="acts">
                                @if ($w->status === 'todo')<button type="button" wire:click="setWork({{ $w->id }}, 'doing')">Start</button>@endif
                                @if ($w->status !== 'done')<button type="button" wire:click="setWork({{ $w->id }}, 'done')">Done</button>@else<button type="button" wire:click="setWork({{ $w->id }}, 'doing')">Open again</button>@endif
                                <button type="button" wire:click="mountAction('editWork', { id: {{ $w->id }} })">Edit</button>
                                @if (! $w->purchase_id)
                                    @if ($this->canOutside() && $w->status !== 'done')<button type="button" wire:click="mountAction('outside', { id: {{ $w->id }} })">Send outside</button>@endif
                                    <button type="button" class="red" wire:click="mountAction('removeWork', { id: {{ $w->id }} })">Remove</button>
                                @endif
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="nr-empty">No work added yet.</p>
                @endforelse
            </div>

            <div class="nr-card">
                <div class="nr-gr-head"><h3 class="nr-ap-h">Parts</h3><div>
                    @if ($edit && $left > 0 && in_array($state, ['approved', 'off'], true))<x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-down-tray" wire:click="takeParts">Take all ({{ $left }})</x-filament::button>@endif
                    {{ $this->addPartAction }}</div></div>
                @forelse ($j->garageParts as $p)
                    <div class="nr-gr-line" wire:key="p{{ $p->id }}">
                        <div class="main"><b>{{ $p->name }}</b><span class="muted">{{ Qty::label($p->qty, $p->unit) }} × {{ Ui::money($p->unit_price) }}</span></div>
                        <div class="side"><b>{{ Ui::money($p->total()) }}</b>{!! Ui::pill($p->repair_part_id ? 'Taken' : 'In estimate', $p->repair_part_id ? 'green' : 'gray')->toHtml() !!}</div>
                        @if ($edit)
                            <div class="acts">
                                @if (! $p->repair_part_id)<button type="button" wire:click="takeParts({{ $p->id }})">Take from stock</button>@else<button type="button" wire:click="returnPart({{ $p->id }})">Put back</button>@endif
                                <button type="button" class="red" wire:click="removePart({{ $p->id }})" wire:confirm="Remove this part?{{ $p->repair_part_id ? ' It goes back to stock.' : '' }}">Remove</button>
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="nr-empty">No parts added yet.</p>
                @endforelse
                @php($plain = $j->parts->whereNotIn('id', $j->garageParts->pluck('repair_part_id')->filter()))
                @foreach ($plain as $p)
                    <div class="nr-gr-line" wire:key="x{{ $p->id }}"><div class="main"><b>{{ $p->name }}</b><span class="muted">{{ Qty::label($p->qty, $p->unit) }} × {{ Ui::money($p->unit_price) }}</span></div><div class="side"><b>{{ Ui::money($p->total()) }}</b></div></div>
                @endforeach
            </div>

            <div class="nr-card">
                <h3 class="nr-ap-h">History</h3>
                <div style="overflow-x:auto"><table class="nr-table" style="width:100%"><tbody>
                    @foreach ($j->events as $e)
                        <tr><td style="white-space:nowrap">{{ $e->created_at->format('M j, g:i A') }}</td>
                            <td>@if ($e->to_status && $e->to_status !== $e->from_status){!! Ui::pill(...array_slice(\App\Models\RepairJob::STATES[$e->to_status], 0, 2))->toHtml() !!} @endif{{ $e->note }}</td>
                            <td class="muted">{{ $e->user?->name ?? 'Customer' }}</td></tr>
                    @endforeach
                </tbody></table></div>
            </div>
        </div>

        <aside class="nr-tk-side nr-gr-side">
            <div class="nr-card">
                <div style="display:flex;justify-content:space-between;gap:.5rem;align-items:flex-start"><h3 class="nr-gr-plate">{{ $v->plate }}</h3>{!! \App\Filament\Resources\GarageJobResource::pill($j) !!}</div>
                <p style="margin:.2rem 0 .6rem">{{ $v->title() }}{{ $v->color ? ', '.$v->color : '' }}</p>
                <dl class="nr-gr-dl">
                    <dt>Customer</dt><dd>{{ $j->name }}<br><a class="nr-link" href="tel:{{ $j->phone }}">{{ $j->phone }}</a></dd>
                    <dt>Opened</dt><dd>{{ $j->created_at->format('d M Y, g:i A') }}</dd>
                    <dt>Ready by</dt><dd @style(['color:#B3261E;font-weight:700' => $j->late()])>{{ $j->promised_on?->format('d M Y') ?? '—' }}{{ $j->late() ? ' (late)' : '' }}</dd>
                    @if ($v->engine_no)<dt>Engine</dt><dd>{{ $v->engine_no }}</dd>@endif
                    @if ($v->chassis_no)<dt>Chassis</dt><dd>{{ $v->chassis_no }}</dd>@endif
                </dl>
                <a class="nr-link" href="{{ $this->vehicleUrl() }}">Vehicle history</a>
            </div>
            <div class="nr-card">
                <h3 class="nr-ap-h">Money</h3>
                @php($b = $this->billNow())
                <dl class="nr-gr-dl">
                    <dt>Labour</dt><dd>{{ Ui::money($j->works->sum('price')) }}</dd>
                    <dt>Parts</dt><dd>{{ Ui::money($total - $j->works->sum('price')) }}</dd>
                    <dt><b>Total</b></dt><dd><b>{{ Ui::money($total) }}</b></dd>
                    @if ($j->advance() > 0)<dt>Advance</dt><dd>{{ Ui::money($j->advance()) }}</dd>@endif
                    @if ($j->order)<dt>Bill</dt><dd>{{ $j->order->order_no }}, {{ Ui::money($j->order->total) }}</dd><dt>Due</dt><dd @style(['color:#B3261E;font-weight:700' => $due > 0])>{{ Ui::money($due) }}</dd>@endif
                    @if ($c->gate_pass_no)<dt>Gate pass</dt><dd>{{ $c->gate_pass_no }}<br><span class="muted">{{ $c->gate_out_at->format('d M Y, g:i A') }}, {{ $c->gateBy?->name }}</span></dd>@endif
                </dl>
                @if ($b['vat'] > 0 && ! $b['vat_inclusive'])<p class="nr-empty" style="margin:.4rem 0 0">VAT is added on the bill.</p>@endif
            </div>
            @if ($j->approvals->isNotEmpty())
                <div class="nr-card">
                    <h3 class="nr-ap-h">Approvals</h3>
                    @foreach ($j->approvals->where('status', '!=', 'replaced')->take(6) as $a)
                        <div class="nr-gr-appr"><b>{{ Ui::money($a->total) }}</b> {!! Ui::pill(ucfirst($a->status), ['approved' => 'green', 'rejected' => 'red', 'waiting' => 'amber'][$a->status] ?? 'gray')->toHtml() !!}
                            <span class="muted">{{ $a->answered_at ? $this->viaLabel($a).' · '.$a->answered_name.' · '.$a->answered_at->format('M j, g:i A') : 'Sent '.$a->created_at->format('M j, g:i A') }}{{ $a->note ? ' · '.$a->note : '' }}</span></div>
                    @endforeach
                </div>
            @endif
        </aside>
    </div>
</x-filament-panels::page>
