{{-- New sale → পণ্য: একটাই ঘরে বারকোড/SKU/সিরিয়াল স্ক্যান অথবা নাম লিখে খোঁজা; নিচে কার্ট (দাম সার্ভারের হিসাবে) --}}
@php($rows = $getLivewire()->cartRows())
<style>
    /* New sale-এর সেকশন (মালিকের দেয়া ডিজাইন, v1.37.0): মাথায় আইকনসহ হালকা রঙের পট্টি */
    .nr-sale-sec .fi-section-header { background: rgba(var(--primary-500), .09); margin: .55rem .55rem 0; border-radius: .55rem; padding: .55rem .9rem; }
    .nr-sale-sec .fi-section-header-icon { color: rgb(var(--primary-600)); }
    .nr-sale-sec .fi-section-header-heading { font-size: 1.02rem; font-weight: 700; }
    .nr-sale-sec .fi-section-content-ctn { border-top: 0 !important; }
    .nr-sale-sec .fi-section-content { padding-top: .9rem; }
    .dark .nr-sale-sec .fi-section-header { background: rgba(var(--primary-400), .12); }
    .ns-empty { display: flex; flex-direction: column; align-items: center; gap: .15rem; }
    .ns-empty .ns-empty-ic { width: 2.6rem; height: 2.6rem; color: rgb(var(--primary-600)); margin-bottom: .2rem; }
    .ns-empty b { font-size: 1.05rem; color: #1f1720; } .dark .ns-empty b { color: #f4f4f5; }

.ns-wrap{display:flex;flex-direction:column;gap:14px}.ns-rel{position:relative}.ns-lbl{display:block;font-size:.875rem;font-weight:500;margin-bottom:4px}.ns-lbl small{font-weight:400;color:#6b6470}
.ns-box{display:flex;align-items:center;gap:8px;border:1.5px solid #d6cdd2;border-radius:10px;background:#fff;padding:0 12px}.ns-box:focus-within{border-color:var(--nr-primary,#8F2252);box-shadow:0 0 0 2px color-mix(in srgb,var(--nr-primary,#8F2252) 18%,transparent)}
.ns-box input{flex:1;border:0;outline:0;background:transparent;padding:11px 0;font-size:1rem;box-shadow:none}.ns-box input:focus{box-shadow:none}.ns-ico{width:20px;height:20px;color:#9a8f96;flex-shrink:0}
.ns-err{color:#B3261E;font-size:.85rem;margin-top:4px}.ns-dd{position:absolute;z-index:40;left:0;right:0;margin-top:4px;max-height:340px;overflow-y:auto;background:#fff;border:1px solid #e5dde1;border-radius:10px;box-shadow:0 10px 24px rgba(0,0,0,.12)}
.ns-opt{display:flex;width:100%;justify-content:space-between;gap:12px;padding:8px 14px;text-align:left;font-size:.875rem;border-bottom:1px solid #f3eef0}.ns-opt.on{background:var(--nr-pink-bg,#FBE6EE)}.ns-opt b{display:block;font-weight:600}.ns-sub{display:block;font-size:.75rem;color:#6b6470}.ns-r{text-align:right;flex-shrink:0}
.ns-empty{border:1.5px dashed #d6cdd2;border-radius:10px;padding:28px 12px;text-align:center;color:#6b6470;font-size:.9rem}
.ns-tbl{width:100%;font-size:.875rem;border-collapse:collapse}.ns-tw{overflow-x:auto;border:1px solid #e5dde1;border-radius:10px}.ns-tbl th{background:#faf6f8;text-align:left;font-size:.72rem;text-transform:uppercase;color:#6b6470;padding:8px 12px}.ns-tbl td{padding:9px 12px;border-top:1px solid #efe7eb;vertical-align:top}.ns-tbl .num{text-align:right;white-space:nowrap}
.ns-qty{display:flex;align-items:center;justify-content:center;gap:4px}.ns-qty button{width:28px;height:28px;border:1px solid #d6cdd2;border-radius:6px;background:#fff;font-weight:600}.ns-qty input{width:64px;text-align:center;border:1px solid #d6cdd2;border-radius:6px;padding:3px}
.ns-chip{display:inline-flex;align-items:center;gap:4px;background:#f3eef0;border-radius:5px;padding:1px 7px;font-family:monospace;font-size:.75rem}.ns-chip button,.ns-del{color:#9a8f96;background:none;border:0}.ns-chip button:hover,.ns-del:hover{color:#B3261E}
.ns-sn{display:flex;flex-wrap:wrap;align-items:center;gap:4px;margin-top:4px}.ns-sn input{width:170px;border:1px solid #d6cdd2;border-radius:5px;padding:2px 6px;font-family:monospace;font-size:.75rem}
.dark .ns-box,.dark .ns-dd,.dark .ns-qty button{background:#1f1f23;border-color:#3a3a40}.dark .ns-tbl th{background:#26262b}.dark .ns-opt.on{background:#33333a}
</style>
<div class="ns-wrap">
    <div wire:ignore x-data="{
            term: '', results: [], active: -1, open: false, busy: false, msg: '', timer: null,
            beep() { try { const a = new (window.AudioContext || window.webkitAudioContext)(); const o = a.createOscillator(); o.frequency.value = 220; o.connect(a.destination); o.start(); setTimeout(() => { o.stop(); a.close(); }, 180); } catch (e) {} },
            search() {
                clearTimeout(this.timer); this.msg = '';
                const t = this.term.trim();
                if (t.length < 2) { this.results = []; this.open = false; return; }
                this.timer = setTimeout(async () => {
                    const r = await $wire.searchProducts(t);
                    if (this.term.trim() !== t) return;
                    this.results = r; this.active = -1; this.open = true;
                }, 250);
            },
            done(res) {
                if (res && res.ok) { this.term = ''; this.results = []; this.open = false; this.msg = ''; }
                else { this.msg = (res && res.msg) || ''; if (this.msg) this.beep(); }
                this.$refs.box.focus();
            },
            async pick(i) { const r = this.results[i]; if (!r) return; this.done(await $wire.addItem(r.key)); },
            async enter() {
                clearTimeout(this.timer);
                if (this.open && this.active >= 0) return this.pick(this.active);
                const t = this.term.trim(); if (!t || this.busy) return;
                this.busy = true;
                try {
                    const res = await $wire.enterCode(t);
                    if (!res.ok && res.msg && !this.open) { this.results = await $wire.searchProducts(t); this.open = this.results.length > 0; }
                    this.done(res);
                } finally { this.busy = false; }
            },
            move(d) { if (!this.open || !this.results.length) return; this.active = (this.active + d + this.results.length) % this.results.length; },
        }"
        x-init="window.addEventListener('keydown', e => {
            if (e.key === 'F2') { e.preventDefault(); $refs.box.focus(); $refs.box.select(); }
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); $wire.saveAndPrint(); }
        })"
        x-on:click.outside="open = false"
        class="ns-rel">
        <label class="ns-lbl">Scan or search product <small>(F2)</small></label>
        <div class="ns-box">
            <x-filament::icon icon="heroicon-o-qr-code" class="ns-ico" />
            <input x-ref="box" type="text" autocomplete="off" x-model="term" x-on:input="search()"
                x-on:keydown.enter.prevent="enter()" x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)"
                x-on:keydown.escape="open = false" x-on:focus="if (results.length) open = true"
                placeholder="Scan barcode / serial, or type product name or SKU" data-sale-search>
            <x-filament::loading-indicator class="ns-ico" x-show="busy" x-cloak />
        </div>
        <p x-show="msg" x-text="msg" x-cloak class="ns-err"></p>

        <div x-show="open" x-cloak class="ns-dd">
            <template x-if="!results.length">
                <div class="ns-opt">No product found</div>
            </template>
            <template x-for="(r, i) in results" :key="r.key">
                <button type="button" x-on:click="pick(i)" x-on:mouseenter="active = i"
                    :class="i === active ? 'ns-opt on' : 'ns-opt'">
                    <span>
                        <b x-text="r.name"></b>
                        <span class="ns-sub">
                            <span x-text="r.variant ? r.variant + ' · ' : ''"></span><span x-text="r.sku || ''"></span>
                            <b x-show="r.place" class="nr-shelf" x-text="'📍 ' + r.place"></b>
                            <span x-show="r.serial" class="nr-pill nr-pill-violet" style="font-size:10px">Serial</span>
                        </span>
                    </span>
                    <span class="ns-r">
                        <b x-text="r.price"></b>
                        <span class="ns-sub" :style="r.out ? 'color:#B3261E' : 'color:#6b6470'" x-text="r.stock !== null ? 'Stock ' + r.stock : ''"></span>
                    </span>
                </button>
            </template>
        </div>
    </div>

    @if (! $rows)
        <div class="ns-empty">
            <x-filament::icon icon="heroicon-o-cube" class="ns-empty-ic" />
            <b>No products yet.</b>
            <span>Scan a barcode or search above to add products.</span>
        </div>
    @else
        <div class="ns-tw">
            <table class="ns-tbl">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th class="num">Price</th>
                        <th style="text-align:center">Qty</th>
                        <th class="num">Total</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr wire:key="cart-{{ $r['id'] }}">
                            <td>
                                <div style="font-weight:600">{{ $r['name'] }}</div>
                                @if ($r['stock'] !== null)
                                    <div class="ns-sub">Stock {{ $r['stock'] }}</div>
                                @endif
                                @if ($r['error'])
                                    <div class="ns-err" style="font-size:.75rem">{{ $r['error'] }}</div>
                                @endif
                                @if ($r['tracked'])
                                    <div class="ns-sn" x-data="{ code: '', msg: '' }">
                                        @foreach ($r['serials'] as $i => $sn)
                                            <span class="ns-chip">
                                                {{ $sn }}
                                                <button type="button" wire:click="removeSerial('{{ $r['id'] }}', {{ $i }})" title="Remove">&times;</button>
                                            </span>
                                        @endforeach
                                        <input type="text" x-model="code" placeholder="Scan serial + Enter" autocomplete="off"
                                            x-on:keydown.enter.prevent="if (code.trim()) { $wire.addSerial('{{ $r['id'] }}', code).then(res => { msg = res.ok ? '' : (res.msg || ''); if (res.ok) code = ''; }) }">
                                        <span x-show="msg" x-text="msg" class="ns-err" style="font-size:.75rem;margin:0"></span>
                                    </div>
                                    @if ($r['serial_hint'])
                                        <div class="ns-sub" style="color:#B45309">{{ $r['serial_hint'] }}</div>
                                    @endif
                                @endif
                            </td>
                            <td class="num">{{ $r['unit_price'] }}</td>
                            <td>
                                <div class="ns-qty">
                                    <button type="button" wire:click="changeQty('{{ $r['id'] }}', -1)" title="Less">−</button>
                                    <input type="number" min="0" step="{{ $r['step'] }}" value="{{ $r['qty'] + 0 }}"
                                        wire:change="setQty('{{ $r['id'] }}', $event.target.value)">
                                    <button type="button" wire:click="changeQty('{{ $r['id'] }}', 1)" title="More">+</button>
                                </div>
                            </td>
                            <td class="num" style="font-weight:600">{{ $r['total'] }}</td>
                            <td class="num">
                                <button type="button" wire:click="removeItem('{{ $r['id'] }}')" class="ns-del" title="Remove">
                                    <x-filament::icon icon="heroicon-o-trash" class="ns-ico" style="color:inherit" />
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
