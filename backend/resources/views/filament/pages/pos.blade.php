@php
    $s = $this->session();
    $q = $s ? $this->quote() : null;
    $m = fn ($v) => '৳'.number_format((float) $v, 2);
    $paidSum = collect($payments)->sum(fn ($p) => (float) ($p['amount'] ?? 0));
    $cashChange = collect($payments)->sum(fn ($p) => ($p['method'] ?? '') === 'cash' && ($p['tendered'] ?? '') !== '' && $p['tendered'] !== null ? max(0, (float) $p['tendered'] - (float) $p['amount']) : 0);
@endphp
<x-filament-panels::page>
    <style>
        .pos-wrap { display: grid; grid-template-columns: minmax(0, 1fr) 400px; gap: 14px; align-items: start; }
        @media (max-width: 1100px) { .pos-wrap { grid-template-columns: minmax(0, 1fr); } .pos-wrap > * { min-width: 0; } .pos-cart { position: static; } }
        /* মোবাইলে প্রোডাক্টের তালিকা নিজের ভেতরে স্ক্রল করবে, যাতে কার্ট নিচে খুঁজতে না হয় */
        @media (max-width: 767px) { .pos-grid { max-height: 52vh; overflow-y: auto; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); padding-right: 2px; } .pos-row2 { grid-template-columns: minmax(0,1fr) minmax(0,1fr); } }
        .pos-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .pos-search { flex: 1; min-width: 220px; font-size: 16px; padding: 10px 14px; border-radius: 12px; border: 1px solid #e7d7df; }
        .pos-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 10px; margin-top: 12px; }
        .pos-tile { background: #fff; border: 1px solid #f1e4ea; border-radius: 12px; padding: 8px; text-align: left; cursor: pointer; transition: box-shadow .15s; }
        .pos-tile:hover { box-shadow: 0 4px 14px rgba(120, 20, 60, .12); }
        .pos-tile img, .pos-tile .ph { width: 100%; aspect-ratio: 1; object-fit: cover; border-radius: 8px; background: #f7eef2; }
        .pos-tile b { display: block; font-size: 13px; line-height: 1.25; margin-top: 6px; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
        .pos-tile small { color: #6b7280; font-size: 12px; }
        .pos-tile .pr { color: #9C1C4E; font-weight: 700; font-size: 14px; }
        .pos-tile.out { opacity: .5; }
        .pos-cart { position: sticky; top: 76px; }
        .pos-line { display: grid; grid-template-columns: 1fr auto auto; gap: 6px; align-items: center; padding: 8px 0; border-bottom: 1px dashed #eee; }
        .pos-line .nm { font-size: 13px; font-weight: 600; }
        .pos-line .sub { font-size: 12px; color: #6b7280; }
        .pos-line .err { font-size: 12px; color: #b91c1c; }
        .pos-qty { display: flex; align-items: center; gap: 4px; }
        .pos-qty input { width: 52px; text-align: center; padding: 4px; border: 1px solid #e5e7eb; border-radius: 8px; }
        .pos-qty button { width: 26px; height: 26px; border-radius: 8px; background: #f6edf1; font-weight: 700; }
        .pos-tot { width: 100%; font-size: 14px; }
        .pos-tot td { padding: 3px 0; }
        .pos-tot td.r { text-align: right; }
        .pos-tot tr.g td { font-size: 22px; font-weight: 800; color: #111; border-top: 2px solid #111; padding-top: 8px; }
        .pos-in { width: 100%; padding: 8px 10px; border: 1px solid #e5e7eb; border-radius: 10px; font-size: 14px; }
        .pos-btn { padding: 10px 14px; border-radius: 12px; font-weight: 700; font-size: 14px; }
        .pos-pay { background: #9C1C4E; color: #fff; width: 100%; font-size: 18px; padding: 14px; }
        .pos-pay:disabled { opacity: .5; }
        .pos-ghost { background: #f6edf1; color: #5E0A2E; }
        .pos-row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        .pos-pm { display: grid; grid-template-columns: 110px 1fr 28px; gap: 6px; margin-bottom: 6px; }
        .pos-pm .ex { grid-column: 1 / 3; display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }
        .pos-modal { position: fixed; inset: 0; background: rgba(20, 5, 12, .45); z-index: 50; display: flex; align-items: center; justify-content: center; }
        .pos-modal > div { background: #fff; border-radius: 16px; padding: 18px; width: min(520px, 94vw); max-height: 86vh; overflow: auto; }
        .pos-chip { padding: 6px 12px; border-radius: 999px; background: #fff; border: 1px solid #ecdbe3; font-size: 13px; white-space: nowrap; }
        .pos-chip.on { background: #9C1C4E; color: #fff; border-color: #9C1C4E; }
        .pos-chips { display: flex; gap: 6px; overflow-x: auto; padding-bottom: 4px; margin-top: 10px; }
        .pos-line.hit { animation: posHit 1.2s ease-out; }
        @keyframes posHit { 0% { background: #fde68a; } 100% { background: transparent; } }
        .pos-scanhint { font-size: 12px; color: #6b7280; margin-top: 6px; }
        .pos-search.bad { border-color: #dc2626; box-shadow: 0 0 0 3px rgba(220, 38, 38, .15); }
    </style>

    {{--
        বারকোড স্ক্যানার (plan.md §১৪.ঘ):
        - স্ক্যানার কিবোর্ডের মতো খুব দ্রুত কোড লিখে Enter চাপে। সার্চ বক্সে থাকলে সরাসরি, অন্য ঘরে থাকলেও দ্রুত-টাইপ দেখে চিনে নেয়।
        - প্রতিটা স্ক্যান সারিতে যায় (await), তাই দ্রুত পরপর ৫ বার স্ক্যান = QTY ৫, কোনোটা হারায় না।
        - রসিদ: লুকানো iframe-এ খুলে প্রিন্ট (popup blocker নেই)। Chrome --kiosk-printing হলে ডায়ালগও আসে না।
    --}}
    <div x-data="{
            chain: Promise.resolve(),
            buf: '', last: 0, times: [],
            sound: @js($this->scanSound()),
            bad: false,
            ctx: null,
            beep(ok) {
                if (! this.sound) return;
                try {
                    this.ctx = this.ctx || new (window.AudioContext || window.webkitAudioContext)();
                    const o = this.ctx.createOscillator(), g = this.ctx.createGain();
                    o.type = ok ? 'sine' : 'square';
                    o.frequency.value = ok ? 1250 : 220;
                    g.gain.value = 0.08;
                    o.connect(g); g.connect(this.ctx.destination);
                    o.start(); o.stop(this.ctx.currentTime + (ok ? 0.08 : 0.3));
                } catch (e) {}
            },
            send(code) {
                code = (code || '').trim();
                if (! code) return;
                this.chain = this.chain.then(() => $wire.scan(code)).then(() => {
                    {{-- নামে খুঁজে একাধিক ফল হলে লেখাটা বক্সে ফিরিয়ে দেয় --}}
                    const el = this.$refs.search;
                    if (el && ! el.value && $wire.search) el.value = $wire.search;
                }).catch(() => {});
            },
            {{-- সার্চ বক্সের বাইরে স্ক্যান: দ্রুত (<৪০ms/অক্ষর) টাইপ হওয়া ≥৪ অক্ষর + Enter --}}
            key(e) {
                const search = this.$refs.search;
                if (! search || e.target === search) return;
                const now = performance.now();
                if (e.key === 'Enter') {
                    const fast = this.buf.length >= 4 && this.times.length >= 3 && this.times.reduce((a, b) => a + b, 0) / this.times.length < 40;
                    if (fast) {
                        e.preventDefault(); e.stopPropagation();
                        const t = e.target;
                        if (t && 'value' in t && typeof t.value === 'string' && t.value.endsWith(this.buf)) {
                            t.value = t.value.slice(0, -this.buf.length);
                            t.dispatchEvent(new Event('input', { bubbles: true }));
                        }
                        this.send(this.buf);
                    }
                    this.buf = ''; this.times = [];
                    return;
                }
                if (e.key.length !== 1) return;
                if (now - this.last > 100) { this.buf = ''; this.times = []; } else { this.times.push(now - this.last); }
                this.last = now;
                this.buf += e.key;
            },
            print(url) {
                const f = document.createElement('iframe');
                f.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden';
                f.src = url;
                document.body.appendChild(f);
                setTimeout(() => f.remove(), 60000);
                this.$nextTick(() => this.$refs.search?.focus());
            },
        }"
        x-on:keydown.window.capture="key($event)"
        x-on:pos-scan.window="beep($event.detail.ok); bad = ! $event.detail.ok; setTimeout(() => bad = false, 900); $refs.search?.focus()"
        x-on:pos-print.window="print($event.detail.url)">

    @unless ($s)
        {{-- শিফট খোলা --}}
        <div class="nr-card" style="max-width: 480px">
            <h3 style="font-size: 20px; font-weight: 800; margin-bottom: 4px">Open your shift</h3>
            <p class="nr-empty" style="margin-bottom: 14px">Count the cash in the drawer and choose your counter.</p>
            @if ($this->terminals())
                <label class="nr-field" style="display: block; margin-bottom: 10px"><span class="nr-empty">Counter</span>
                    <select wire:model="terminalId" class="pos-in">
                        @foreach ($this->terminals() as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="nr-field" style="display: block; margin-bottom: 14px"><span class="nr-empty">Opening cash (৳)</span>
                    <input type="number" step="0.01" min="0" wire:model="openingCash" class="pos-in">
                </label>
                @error('openingCash')<p class="nr-empty" style="color: #b91c1c">{{ $message }}</p>@enderror
                <button type="button" wire:click="openShift" class="pos-btn pos-pay">Open shift</button>
            @else
                <p>No counter yet. @if (auth()->user()->canManageCatalog())<a class="text-primary-600 underline" href="{{ \App\Filament\Resources\PosTerminalResource::getUrl() }}">Add a counter</a>@else Ask a manager to add a counter.@endif</p>
            @endif
        </div>
    @else
        <div class="pos-bar" style="margin-bottom: 10px">
            <span class="nr-pill nr-pill-cod">{{ $s->terminal->name }} · {{ $s->terminal->warehouse?->name }}</span>
            <span class="nr-empty">Shift opened {{ $s->opened_at->format('h:i A') }}</span>
            <span style="flex: 1"></span>
            @if ($lastOrderId)
                <button type="button" wire:click="printReceipt" class="pos-chip" title="Print the last sale's receipt again">🖨 Reprint last receipt</button>
            @endif
            {{ $this->dueAction }}
            {{ $this->cashAction }}
            {{ $this->closeAction }}
            <button type="button" class="pos-chip" onclick="document.documentElement.requestFullscreen?.()">⛶ Full screen</button>
        </div>

        <div class="pos-wrap">
            {{-- বাম: প্রোডাক্ট --}}
            <div class="nr-card">
                <div class="pos-bar">
                    {{-- wire:model নয়: সার্ভারের উত্তর এসে চলমান স্ক্যানের লেখা মুছে না দেয় --}}
                    <input type="search" class="pos-search" x-ref="search" autofocus autocomplete="off" x-init="$el.focus()" x-on:pos-focus.window="$el.focus()"
                        :class="bad && 'bad'"
                        placeholder="Scan barcode or search name / SKU — Enter to add"
                        x-on:input.debounce.300ms="$wire.set('search', $el.value)"
                        x-on:keydown.enter.prevent="const c = $el.value; $el.value = ''; send(c)">
                </div>
                <p class="pos-scanhint">Scan the same item again to add one more. Type <b>5*</b> then scan to add 5 at once.</p>
                <div class="pos-chips">
                    <button type="button" wire:click="$set('category', null)" class="pos-chip {{ ! $category ? 'on' : '' }}">All</button>
                    @foreach ($this->categories() as $c)
                        <button type="button" wire:click="$set('category', {{ $c->id }})" class="pos-chip {{ $category === $c->id ? 'on' : '' }}">{{ $c->name }}</button>
                    @endforeach
                </div>
                <div class="pos-grid">
                    @forelse ($this->products() as $p)
                        <button type="button" wire:click="add({{ $p->id }})" class="pos-tile {{ $p->shop_stock <= 0 ? 'out' : '' }}">
                            @if ($p->mainImage)
                                <img src="{{ \Storage::disk('public')->url($p->mainImage->path) }}" alt="" loading="lazy">
                            @else
                                <div class="ph"></div>
                            @endif
                            <b>{{ $p->name }}</b>
                            <span class="pr">{{ $m($p->effectivePrice()) }}</span>
                            <small> · {{ $p->has_variants ? $p->variants->count().' options' : 'Stock '.$p->shop_stock }}</small>
                        </button>
                    @empty
                        <p class="nr-empty">No products.</p>
                    @endforelse
                </div>
            </div>

            {{-- ডান: কার্ট --}}
            <div class="nr-card pos-cart">
                <div class="pos-row2" style="margin-bottom: 8px">
                    <input type="tel" class="pos-in" placeholder="Customer phone (optional)" wire:model.live.debounce.500ms="phone">
                    <input type="text" class="pos-in" placeholder="Name" wire:model.blur="customerName">
                </div>
                @if ($cust = $this->customer())
                    <p class="nr-empty" style="margin: -2px 0 8px">
                        {{ $cust->name }} · {{ $cust->total_orders }} orders
                        @if (($due = \App\Services\Pos\PosService::customerDue($cust)) > 0) · <b style="color: #b91c1c">Due {{ $m($due) }}</b>@endif
                        @if (\App\Services\Wallet\WalletService::on()) · Wallet {{ $m(app(\App\Services\Wallet\WalletService::class)->balanceOf($cust)) }}@endif
                    </p>
                @endif

                @forelse ($q['lines'] as $i => $line)
                    @php $key = ($line['product_id'] ?? 0).'-'.($line['variant_id'] ?? 0); @endphp
                    <div class="pos-line {{ $key === $lastKey ? 'hit' : '' }}" wire:key="line-{{ $key }}-{{ $line['qty'] ?? 1 }}">
                        <div>
                            <div class="nm">{{ $line['name'] ?? 'Item' }}</div>
                            <div class="sub">{{ $line['variant_label'] ?? '' }} @isset($line['unit_price']) {{ $m($line['unit_price']) }} @endisset</div>
                            @isset($q['errors']['items.'.$i])<div class="err">{{ $q['errors']['items.'.$i] }}</div>@endisset
                        </div>
                        <div class="pos-qty">
                            <button type="button" wire:click="setQty('{{ $key }}', {{ (int) ($line['qty'] ?? 1) - 1 }})">−</button>
                            <input type="number" min="0" value="{{ $line['qty'] ?? 1 }}" wire:change="setQty('{{ $key }}', $event.target.value)">
                            <button type="button" wire:click="setQty('{{ $key }}', {{ (int) ($line['qty'] ?? 1) + 1 }})">+</button>
                        </div>
                        <div style="text-align: right; min-width: 74px">
                            <b>{{ isset($line['line_total']) ? $m($line['line_total']) : '—' }}</b>
                            <button type="button" wire:click="remove('{{ $key }}')" title="Remove" style="color: #b91c1c; margin-left: 4px">✕</button>
                        </div>
                    </div>
                @empty
                    <p class="nr-empty" style="padding: 24px 0; text-align: center">Scan or tap a product to start.</p>
                @endforelse

                @if ($cart)
                    <div class="pos-row2" style="margin: 10px 0">
                        <input type="number" step="0.01" min="0" class="pos-in" placeholder="Discount ৳" wire:model.live.debounce.500ms="discount">
                        <input type="text" class="pos-in" placeholder="Coupon" wire:model.live.debounce.700ms="coupon">
                    </div>
                    @foreach (['discount', 'coupon'] as $f)
                        @isset($q['errors'][$f])<p class="nr-empty" style="color: #b91c1c">{{ $q['errors'][$f] }}</p>@endisset
                    @endforeach
                    <table class="pos-tot">
                        <tr><td>Subtotal</td><td class="r">{{ $m($q['subtotal']) }}</td></tr>
                        @if ((float) $q['discount'] > 0)<tr><td>Discount</td><td class="r">− {{ $m($q['discount']) }}</td></tr>@endif
                        @if ((float) ($q['vat'] ?? 0) > 0)<tr><td>VAT {{ $q['vat_inclusive'] ? '(included)' : '' }}</td><td class="r">{{ $m($q['vat']) }}</td></tr>@endif
                        <tr class="g"><td>Total</td><td class="r">{{ $m($q['total']) }}</td></tr>
                    </table>
                    <div class="pos-row2" style="margin-top: 10px">
                        <button type="button" wire:click="hold" class="pos-btn pos-ghost">⏸ Hold</button>
                        <button type="button" wire:click="clearCart" wire:confirm="Clear this cart?" class="pos-btn pos-ghost">✕ Clear</button>
                    </div>
                    <button type="button" wire:click="startPay" class="pos-btn pos-pay" style="margin-top: 10px" @disabled($q['errors'])>Pay {{ $m($q['total']) }}</button>
                @endif

                @if ($this->holds()->isNotEmpty())
                    <div style="margin-top: 14px">
                        <p class="nr-empty" style="margin-bottom: 6px">Held carts</p>
                        <div class="pos-bar">
                            @foreach ($this->holds() as $h)
                                <button type="button" wire:click="recall({{ $h->id }})" class="pos-chip">▶ {{ $h->label }} ({{ count($h->cart['items'] ?? []) }})</button>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

        {{-- ভ্যারিয়েন্ট বাছাই --}}
        @if ($pickProduct)
            <div class="pos-modal" wire:click.self="$set('pickProduct', null)">
                <div>
                    <h3 style="font-weight: 800; margin-bottom: 10px">Choose an option</h3>
                    <div class="pos-grid">
                        @foreach ($this->variantChoices() as $v)
                            <button type="button" wire:click="pickVariant({{ $v->id }})" class="pos-tile {{ ($v->shop_stock ?? 0) <= 0 ? 'out' : '' }}">
                                <b>{{ collect($v->options)->filter()->implode(' / ') ?: $v->sku }}</b>
                                <span class="pr">{{ $m($v->effectivePrice()) }}</span>
                                <small> · Stock {{ $v->shop_stock }}</small>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif

        {{-- পেমেন্ট --}}
        @if ($paying && $q && $q['lines'])
            <div class="pos-modal" wire:click.self="$set('paying', false)">
                <div>
                    <h3 style="font-weight: 800; font-size: 20px">Payment — {{ $m($q['total']) }}</h3>
                    <p class="nr-empty" style="margin-bottom: 12px">Split between methods if needed. Unpaid part becomes the customer's due (phone needed).</p>
                    @foreach ($payments as $i => $p)
                        <div class="pos-pm">
                            <select class="pos-in" wire:model.live="payments.{{ $i }}.method">
                                @foreach (\App\Models\OrderPayment::METHODS as $k => $label)
                                    @if ($k !== 'wallet' || (\App\Services\Wallet\WalletService::on() && $this->customer()))
                                        <option value="{{ $k }}">{{ $label }}</option>
                                    @endif
                                @endforeach
                            </select>
                            <input type="number" step="0.01" min="0" class="pos-in" placeholder="Amount" wire:model.live.debounce.400ms="payments.{{ $i }}.amount">
                            <button type="button" wire:click="removePaymentRow({{ $i }})" style="color: #b91c1c">✕</button>
                            <div class="ex">
                                @if (($p['method'] ?? '') === 'cash')
                                    <input type="number" step="0.01" min="0" class="pos-in" placeholder="Cash given (for change)" wire:model.live.debounce.400ms="payments.{{ $i }}.tendered">
                                @else
                                    <input type="text" class="pos-in" placeholder="{{ ($p['method'] ?? '') === 'card' ? 'Card last 4 / slip no.' : 'TrxID / reference' }}" wire:model.blur="payments.{{ $i }}.reference">
                                @endif
                            </div>
                        </div>
                    @endforeach
                    <button type="button" wire:click="addPaymentRow" class="pos-chip">+ Another method</button>

                    <table class="pos-tot" style="margin-top: 12px">
                        <tr><td>Paid</td><td class="r">{{ $m($paidSum) }}</td></tr>
                        @if ($paidSum < (float) $q['total'] - 0.001)
                            <tr><td style="color: #b91c1c">Due (credit)</td><td class="r" style="color: #b91c1c">{{ $m((float) $q['total'] - $paidSum) }}</td></tr>
                        @endif
                        @if ($cashChange > 0)
                            <tr class="g"><td>Change to give</td><td class="r">{{ $m($cashChange) }}</td></tr>
                        @endif
                    </table>
                    <div class="pos-row2" style="margin-top: 14px">
                        <button type="button" wire:click="$set('paying', false)" class="pos-btn pos-ghost">Back</button>
                        <button type="button" wire:click="complete" wire:loading.attr="disabled" class="pos-btn pos-pay">✓ Complete sale</button>
                    </div>
                </div>
            </div>
        @endif
    @endunless
    </div>
</x-filament-panels::page>
