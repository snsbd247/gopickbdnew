{{-- অর্ডার পাতা: অটো কলের চেষ্টা আর ফল (plan.md §৯.ক); টেস্ট মোডে কাস্টমারের চাপা নকল করার বাটন --}}
@php($svc = app(\App\Services\AutoCall\AutoCallService::class))
@php($tries = \App\Models\AutoCall::where('order_id', $o->id)->orderBy('attempt')->get())
<section class="nr-card nr-ac-card" wire:key="ac-{{ $o->id }}-{{ $tries->map(fn ($c) => $c->status.$c->outcome)->implode('-') }}">
    <div class="nr-card-head">
        <h3 class="nr-od-h"><x-filament::icon icon="heroicon-o-phone-arrow-down-left" />Auto call</h3>
        @if ($svc->testMode())<span class="nr-pill nr-pill-gray">Test mode</span>@endif
    </div>
    @forelse ($tries as $c)
        @php([$label, $tone] = $c->badge())
        <p class="nr-od-mini">
            <b>Try {{ $c->attempt }}</b> · <span class="nr-ac t-{{ $tone }}">{{ $label }}</span>
            @if ($c->called_at) · {{ $c->called_at->format('M j, h:i A') }}@endif
            @if ($c->note)<br><span class="sub">{{ $c->note }}</span>@endif
        </p>
        @if ($svc->testMode() && $c->status === \App\Models\AutoCall::CALLING)
            <div class="nr-ac-sim">
                <span class="sub">Test: what the customer pressed</span>
                <button type="button" class="nr-chip" wire:click="simulateAutoCall({{ $c->id }}, '1')">1 · Confirm</button>
                <button type="button" class="nr-chip" wire:click="simulateAutoCall({{ $c->id }}, '2')">2 · Cancel</button>
                <button type="button" class="nr-chip" wire:click="simulateAutoCall({{ $c->id }}, '3')">3 · Talk</button>
                <button type="button" class="nr-chip" wire:click="simulateAutoCall({{ $c->id }}, 'none')">No answer</button>
            </div>
        @endif
    @empty
        <p class="nr-empty">No auto call for this order{{ ($why = $svc->skipReason($o)) ? ' ('.$why.')' : '' }}.</p>
    @endforelse
</section>
