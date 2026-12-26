{{-- Orders তালিকার চোখ আইকন → পপ-আপে অর্ডারের বিস্তারিত (শুধু দেখা; কাজ করার বাটন পুরো পাতায়) --}}
@php
    use App\Filament\Resources\OrderResource;
    use App\Models\Order;
    use App\Services\Report\DashboardData;
    use Illuminate\Support\Facades\Storage;

    $money = fn ($v) => '৳ '.DashboardData::bdt((float) $v);
    $ship = $o->latestShipment;
    $place = collect([
        $o->area,
        $o->upazila ? \App\Support\BdLocations::label($o->upazila, $o->district) : null,
        $o->district ? \App\Support\BdLocations::label($o->district) : $o->deliveryZone?->name,
    ])->filter()->implode(', ');
    $payStatus = ['unpaid' => 'Unpaid', 'partial' => 'Partially paid', 'paid' => 'Paid', 'refunded' => 'Refunded'][$o->payment_status] ?? ucfirst((string) $o->payment_status);
@endphp

<div class="nr-od nr-qv">
    <div class="nr-qv-top">
        {{ OrderResource::statusPill($o) }}
        {{ OrderResource::sourcePill((string) $o->source) }}
        <span class="nr-qv-date">{{ $o->created_at->format('M j, Y · h:i A') }}</span>
    </div>

    <div class="nr-od-two">
        <section class="nr-card">
            <div class="nr-card-head"><h3 class="nr-od-h"><x-filament::icon icon="heroicon-o-user" />Customer</h3></div>
            <ul class="nr-od-list">
                <li><x-filament::icon icon="heroicon-o-user" /><span class="nr-bn">{{ $o->name }}</span></li>
                @if ($o->phone)
                    <li><x-filament::icon icon="heroicon-o-phone" /><a class="nr-od-link" href="tel:{{ $o->phone }}">{{ $o->phone }}</a></li>
                @endif
                @if ($o->address || $place)
                    <li class="top"><x-filament::icon icon="heroicon-o-map-pin" /><span class="nr-bn">{{ $o->address }}@if ($place)<small>{{ $place }}</small>@endif</span></li>
                @endif
            </ul>
        </section>

        <section class="nr-card">
            <div class="nr-card-head"><h3 class="nr-od-h"><x-filament::icon icon="heroicon-o-truck" />Payment &amp; Courier</h3></div>
            <dl class="nr-od-dl">
                <div><dt>Payment</dt><dd>{{ OrderResource::paymentHtml($o) }}</dd></div>
                <div><dt>Payment Status</dt><dd><span class="nr-pill {{ $o->payment_status === 'paid' ? 'st-shipped' : 'st-cancelled' }}">{{ $payStatus }}</span></dd></div>
                <div><dt>Courier</dt><dd>{{ OrderResource::courierHtml($o) }}</dd></div>
                @if ($ship?->tracking_code)
                    <div><dt>Tracking</dt><dd>
                        @if ($ship->tracking_url)
                            <a class="nr-od-link" href="{{ $ship->tracking_url }}" target="_blank" rel="noopener">{{ $ship->tracking_code }}</a>
                        @else{{ $ship->tracking_code }}@endif
                    </dd></div>
                @endif
            </dl>
        </section>
    </div>

    <section class="nr-card">
        <div class="nr-card-head"><h3 class="nr-od-h"><x-filament::icon icon="heroicon-o-clipboard-document-list" />Order Items ({{ $o->items->count() }})</h3></div>
        <ul class="nr-qv-items">
            @foreach ($o->items as $it)
                @php($img = $it->product?->mainImage?->path)
                <li>
                    <img src="{{ $img ? Storage::disk('public')->url($img) : \App\Support\Brand::placeholder() }}" alt="" loading="lazy" @unless ($img) data-ph @endunless>
                    <div>
                        <strong class="nr-bn">{{ $it->product?->name ?: $it->product_name }}</strong>
                        @if ($it->variant_label)<span class="nr-bn">{{ $it->variant_label }}</span>@endif
                        <span>{{ $money($it->unit_price) }} × {{ $it->qtyLabel() }}</span>
                    </div>
                    <b>{{ $money($it->line_total) }}</b>
                </li>
            @endforeach
        </ul>
        <div class="nr-od-totals">
            <div><span>Items Total</span><b>{{ $money($o->subtotal) }}</b></div>
            <div><span>Delivery Charge</span><b>{{ $money($o->delivery_charge) }}</b></div>
            @if ((float) $o->discount > 0)<div><span>Discount</span><b>- {{ $money($o->discount) }}</b></div>@endif
            @if ((float) $o->advance_paid > 0)<div><span>Paid in advance</span><b>- {{ $money($o->advance_paid) }}</b></div>@endif
            <div class="grand"><span>Grand Total</span><b>{{ $money($o->total) }}</b></div>
        </div>
    </section>

    @if ($o->customer_note || $o->admin_note)
        <section class="nr-card">
            <div class="nr-card-head"><h3 class="nr-od-h"><x-filament::icon icon="heroicon-o-document-text" />Notes</h3></div>
            @if ($o->customer_note)<p class="nr-od-note nr-bn">{{ $o->customer_note }}</p>@endif
            @if ($o->admin_note)<p class="nr-od-note admin nr-bn"><b>Staff:</b> {!! nl2br(e($o->admin_note)) !!}</p>@endif
        </section>
    @endif
</div>
