@php
    $s = $this->session();
    $q = $s ? $this->quote() : null;
    $m = fn ($v) => '৳'.number_format((float) $v, 2);
    $paidSum = collect($payments)->sum(fn ($p) => (float) ($p['amount'] ?? 0));
    // মোবাইলে কার্টের লাইনে পণ্যের ছবি
    $thumbs = $q ? \App\Models\Product::with('mainImage')->whereIn('id', collect($q['lines'])->pluck('product_id')->filter())->get()
        ->mapWithKeys(fn ($p) => [$p->id => $p->mainImage ? \Storage::disk('public')->url($p->mainImage->path) : null]) : collect();
    $cust = $s ? $this->customer() : null;
    $cashChange = collect($payments)->sum(fn ($p) => ($p['method'] ?? '') === 'cash' && ($p['tendered'] ?? '') !== '' && $p['tendered'] !== null ? max(0, (float) $p['tendered'] - (float) $p['amount']) : 0);
@endphp
<x-filament-panels::page>
    <style>
        .pos-wrap { display: grid; grid-template-columns: minmax(0, 1fr) 400px; gap: 14px; align-items: start; }
        @media (max-width: 1100px) { .pos-wrap { grid-template-columns: minmax(0, 1fr); } .pos-wrap > * { min-width: 0; } .pos-cart { position: static; } }
        /* মোবাইলে প্রোডাক্টের তালিকা নিজের ভেতরে স্ক্রল করবে, যাতে কার্ট নিচে খুঁজতে না হয় */
        @media (max-width: 767px) { .pos-grid { grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); padding-right: 2px; } .pos-row2 { grid-template-columns: minmax(0,1fr) minmax(0,1fr); } }
        .pos-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .pos-search { flex: 1; min-width: 220px; font-size: 16px; padding: 10px 14px; border-radius: 12px; border: 1px solid #e7d7df; }
        .pos-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 10px; margin-top: 12px; }
        .pos-tile { background: #fff; border: 1px solid #f1e4ea; border-radius: 12px; padding: 8px; text-align: left; cursor: pointer; transition: box-shadow .15s; }
        .pos-tile:hover { box-shadow: 0 4px 14px rgba(120, 20, 60, .12); }
        .pos-tile img, .pos-tile .ph { width: 100%; aspect-ratio: 1; object-fit: cover; border-radius: 8px; background: #f7eef2; }
        .pos-tile b { display: block; font-size: 13px; line-height: 1.25; margin-top: 6px; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
        .pos-tile small { color: #6b7280; font-size: 12px; }
        .pos-tile .pr { color: var(--nr-primary); font-weight: 700; font-size: 14px; }
        .pos-tile.out { opacity: .5; }
        .pos-tile .sku { display: block; font-size: 11px; color: #6b7280; letter-spacing: .02em; margin: 1px 0 2px; font-variant-numeric: tabular-nums; }
        .pos-tile .stk-other { display: block; font-size: 11px; color: #1d4ed8; margin-top: 1px; } /* Multi-branch: অন্য শাখার স্টক */
        .pos-cart { position: sticky; top: 76px; }
        .pos-line { display: grid; grid-template-columns: 1fr auto auto; gap: 6px; align-items: center; padding: 8px 0; border-bottom: 1px dashed #eee; }
        .pos-line .nm { font-size: 13px; font-weight: 600; }
        .pos-line .sub { font-size: 12px; color: #6b7280; }
        .pos-line .err { font-size: 12px; color: #b91c1c; }
        .pos-qty { display: flex; align-items: center; gap: 4px; }
        .pos-sn { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 3px; }
        .pos-sn span { font: 600 11px/1 ui-monospace, monospace; background: #EEF6F1; color: #166534; border-radius: 6px; padding: 3px 4px 3px 6px; }
        .pos-sn button { margin-left: 3px; color: #b91c1c; font-weight: 700; }
        .pos-qty input { width: 52px; text-align: center; padding: 4px; border: 1px solid #e5e7eb; border-radius: 8px; }
        .pos-qty button { width: 26px; height: 26px; border-radius: 8px; background: #f6edf1; font-weight: 700; }
        .pos-tot { width: 100%; font-size: 14px; }
        .pos-tot td { padding: 3px 0; }
        .pos-tot td.r { text-align: right; }
        .pos-tot tr.g td { font-size: 22px; font-weight: 800; color: #111; border-top: 2px solid #111; padding-top: 8px; }
        .pos-in { width: 100%; padding: 8px 10px; border: 1px solid #e5e7eb; border-radius: 10px; font-size: 14px; }
        .pos-btn { padding: 10px 14px; border-radius: 12px; font-weight: 700; font-size: 14px; }
        .pos-pay { background: var(--nr-primary); color: #fff; width: 100%; font-size: 18px; padding: 14px; }
        .pos-pay:disabled { opacity: .5; }
        .pos-ghost { background: #f6edf1; color: #5E0A2E; }
        .pos-row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        .pos-pm { display: grid; grid-template-columns: 110px 1fr 28px; gap: 6px; margin-bottom: 6px; }
        .pos-pm .ex { grid-column: 1 / 3; display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }
        .pos-modal { position: fixed; inset: 0; background: rgba(20, 5, 12, .45); z-index: 50; display: flex; align-items: center; justify-content: center; }
        .pos-modal > div { background: #fff; border-radius: 16px; padding: 18px; width: min(520px, 94vw); max-height: 86vh; overflow: auto; }
        .pos-chip { padding: 6px 12px; border-radius: 999px; background: #fff; border: 1px solid #ecdbe3; font-size: 13px; white-space: nowrap; }
        .pos-chip.on { background: var(--nr-primary); color: #fff; border-color: var(--nr-primary); }
        .pos-chips { display: flex; gap: 6px; overflow-x: auto; padding-bottom: 4px; margin-top: 10px; }
        .pos-line.hit { animation: posHit 1.2s ease-out; }
        @keyframes posHit { 0% { background: #fde68a; } 100% { background: transparent; } }
        .pos-scanhint { font-size: 12px; color: #6b7280; margin-top: 6px; }
        .pos-wt { display: inline-block; margin-top: 3px; font-size: 11px; font-weight: 700; color: #0f766e; background: #ccfbf1; border-radius: 999px; padding: 1px 8px; }
        .pos-search.bad { border-color: #dc2626; box-shadow: 0 0 0 3px rgba(220, 38, 38, .15); }

        /*
            স্থির স্ক্রিন (মালিকের অনুরোধ 2026-12-03): বড় স্ক্রিনে (≥১১০০px চওড়া, ≥৫৬০px উঁচু) পুরো পেজ নড়বে না।
            শুধু প্রোডাক্টের গ্রিড আর কার্টের আইটেম তালিকা নিজের ভেতরে স্ক্রল করবে। উচ্চতা JS (fit) মেপে দেয়।
        */
        html.nr-pos-fixed, html.nr-pos-fixed body { overflow: hidden; }
        html.nr-pos-fixed .pos-wrap { align-items: stretch; height: var(--pos-h, 70vh); }
        html.nr-pos-fixed .pos-wrap > .nr-card { display: flex; flex-direction: column; min-height: 0; overflow: hidden; }
        html.nr-pos-fixed .pos-grid { flex: 1 1 auto; min-height: 0; overflow-y: auto; align-content: start; padding: 2px 4px 4px 2px; }
        html.nr-pos-fixed .pos-wrap > .nr-card > :not(.pos-grid):not(.pos-lines) { flex: none; }
        html.nr-pos-fixed .pos-cart { position: static; }
        html.nr-pos-fixed .pos-lines { flex: 1 1 auto; min-height: 0; overflow-y: auto; padding-right: 4px; }
        html.nr-pos-fixed .pos-foot { flex: none; border-top: 1px solid #f1e4ea; margin-top: 4px; }
        html.nr-pos-fixed .pos-holds .pos-bar { flex-wrap: nowrap; overflow-x: auto; padding-bottom: 2px; }
        .pos-holds { margin-top: 10px; }
        /* শিফট চালু থাকলে পেজের "POS" শিরোনাম লাগে না (টপবারে আছে) */
        .fi-page:has(.pos-wrap) .fi-header { display: none; }
        .fi-page:has(.pos-wrap) > section { padding-top: .5rem !important; }
        .pos-act { display: grid; grid-template-columns: auto auto minmax(0, 1fr); gap: 8px; margin-top: 10px; }
        .pos-act .pos-ghost { padding-inline: 12px; }
        .pos-act .pos-pay { margin: 0; }

        /* ফুল স্ক্রিন: সাইড মেনু, টপবার আর পেজের শিরোনাম লুকায় */
        html.nr-pos-full .fi-sidebar, html.nr-pos-full .fi-topbar, html.nr-pos-full .fi-header,
        html.nr-pos-full .fi-sidebar-close-overlay { display: none !important; }
        html.nr-pos-full .fi-main-ctn { padding-inline-start: 0 !important; margin-inline-start: 0 !important; }
        html.nr-pos-full .fi-main { max-width: none !important; padding-top: .6rem !important; }
        html.nr-pos-full .fi-page > section { padding-top: 0 !important; }

        /* ছোট স্ক্রিন: উপর-নিচে, প্রোডাক্ট নিজের ভেতরে স্ক্রল, নিচে কার্টের বার */
        @media (max-width: 1099px) {
            .pos-grid { max-height: 55vh; overflow-y: auto; align-content: start; }
            .pos-wrap.has-cart { padding-bottom: 64px; }
        }
        .pos-mbar { display: none; }
        @media (max-width: 1099px) {
            .pos-mbar { display: flex; position: fixed; left: 10px; right: 10px; bottom: 10px; z-index: 30; align-items: center; justify-content: space-between; gap: 10px;
                background: var(--nr-primary); color: #fff; border-radius: 14px; padding: 8px 8px 8px 16px; font-weight: 700; box-shadow: 0 8px 24px rgba(0, 0, 0, .25); }
            .pos-mbar .go { display: flex; align-items: center; gap: 10px; color: #fff; font-weight: 700; min-width: 0; }
            .pos-mbar .go svg { width: 26px; height: 26px; flex: none; }
            .pos-mbar .go i { width: 1px; align-self: stretch; background: rgba(255, 255, 255, .4); }
            .pos-mbar .go small { font-weight: 500; opacity: .8; font-size: 13px; }
            .pos-mbar .pay { background: #fff; color: var(--nr-maroon-2, var(--nr-primary)); border-radius: 12px; padding: 10px 22px; font-size: 18px; font-weight: 800; }
            .pos-mbar .pay:disabled { opacity: .6; }
        }

        /* মোবাইলের জন্য যা শুধু ছোট স্ক্রিনে দেখায় */
        .pos-mhead, .pos-scanbtn, .pos-add, .pos-chead, .pos-who, .pos-offrow, .pos-line .th, .pos-tot .m, .pos-shiftbg { display: none; }

        /* =========== মোবাইল POS (মালিকের নমুনা 2026-12-04) =========== */
        @media (max-width: 767px) {
            /* টপবার: ☰ · POS · ● Shift on · ⛶ · ঘণ্টা · ছবি */
            html.nr-pos-page .fi-topbar .fi-global-search { display: none !important; }
            .pos-mhead { display: flex; align-items: center; gap: 10px; position: fixed; top: 0; left: 3.3rem; right: 7.6rem; height: 3.8rem; z-index: 25; color: #fff; }
            .pos-mhead > b { font-size: 21px; font-weight: 800; }
            .pos-mshift { display: inline-flex; align-items: center; gap: 7px; border: 1.5px solid rgba(255, 255, 255, .55); background: rgba(255, 255, 255, .1); color: #fff; border-radius: 999px; padding: 5px 12px; font-size: 13px; font-weight: 600; white-space: nowrap; }
            .pos-mshift i { width: 9px; height: 9px; border-radius: 50%; background: #4ADE80; box-shadow: 0 0 0 3px rgba(74, 222, 128, .25); }
            .pos-mfull { color: #fff; padding: 6px; }
            .pos-mfull svg { width: 24px; height: 24px; }
            html.nr-pos-full .pos-mhead { left: 0; right: 0; padding: 0 14px; background: var(--nr-maroon-2, var(--nr-primary)); }
            html.nr-pos-full .fi-main { padding-top: 4.3rem !important; }

            /* শিফটের মেনু: পিলে চাপলে উপর থেকে নামে */
            .pos-shiftbar { display: none !important; }
            .pos-shiftbar.open { display: flex !important; flex-direction: column; align-items: stretch; position: fixed; top: 3.9rem; left: 10px; right: 10px; z-index: 40; background: #fff; border-radius: 14px; padding: 12px; box-shadow: 0 14px 40px rgba(0, 0, 0, .25); }
            .pos-shiftbar.open > span[style*="flex: 1"] { display: none; }
            .pos-shiftbar.open .pos-chip, .pos-shiftbar.open .fi-btn { width: 100%; justify-content: center; padding: 10px; }
            .pos-shiftbg { display: block; position: fixed; inset: 0; z-index: 39; background: rgba(0, 0, 0, .3); }

            .pos-wrap { gap: 0; }
            .pos-wrap > .nr-card:first-child { background: transparent; border: 0; box-shadow: none; padding: 0; }
            .pos-scanhint { display: none; }

            /* সার্চ: বাঁয়ে বারকোড বাটন, ডানে খোঁজার আইকন */
            .pos-bar { flex-wrap: nowrap; }
            .pos-scanbtn { display: flex; align-items: center; justify-content: center; flex: none; width: 50px; height: 48px; border-radius: 14px; background: var(--nr-tint-2); color: var(--nr-primary); }
            .pos-scanbtn svg { width: 26px; height: 26px; }
            .pos-search { min-width: 0; height: 48px; border-radius: 14px; border-color: var(--nr-card-border); box-shadow: 0 2px 8px rgba(0, 0, 0, .05); padding-right: 42px;
                background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23555' stroke-width='2.2' stroke-linecap='round'%3E%3Ccircle cx='11' cy='11' r='7'/%3E%3Cpath d='m20 20-3.5-3.5'/%3E%3C/svg%3E") no-repeat right 12px center / 22px; font-size: 15px; }
            .pos-search::-webkit-search-cancel-button { display: none; }

            /* ক্যাটাগরি */
            .pos-chips { gap: 8px; margin-top: 12px; scrollbar-width: none; }
            .pos-chip { border: 0; background: var(--nr-tint-2); color: var(--nr-text); font-weight: 600; padding: 8px 16px; font-size: 13.5px; }
            .pos-chip.on { background: var(--nr-maroon-2, var(--nr-primary)); color: #fff; }

            /* পণ্য: দুই কলাম, বাঁয়ে ছবি, ডানে নাম/দাম/স্টক, নিচে "+ Add" */
            .pos-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; max-height: 52vh; }
            .pos-tile { display: grid; grid-template-columns: 58px minmax(0, 1fr); column-gap: 8px; align-content: start; padding: 8px; border-radius: 14px; border-color: var(--nr-card-border); box-shadow: 0 2px 8px rgba(0, 0, 0, .04); }
            .pos-tile img, .pos-tile .ph { grid-row: 1 / span 5; width: 58px; height: 58px; border-radius: 10px; }
            .pos-tile b { margin-top: 0; font-size: 13px; }
            .pos-tile .pr { font-size: 15px; font-weight: 800; }
            .pos-tile .stk { display: block; font-size: 11.5px; }
            .pos-tile .stk i { display: none; }
            .pos-tile .pos-wt { justify-self: start; }
            .pos-add { display: inline-block; justify-self: end; margin-top: 6px; background: var(--nr-maroon-2, var(--nr-primary)); color: #fff; border-radius: 999px; padding: 4px 12px; font-size: 12.5px; font-weight: 700; grid-column: 1 / -1; }

            /* কার্ট */
            .pos-cart { margin-top: 14px; border-radius: 22px 22px 14px 14px !important; padding: 10px 12px 12px !important; }
            .pos-cart::before { content: ''; display: block; width: 46px; height: 5px; border-radius: 9px; background: #D5D9D6; margin: 0 auto 10px; }
            .pos-chead { display: flex; align-items: center; gap: 8px; background: var(--nr-tint-2); border-radius: 12px; padding: 10px 12px; margin-bottom: 4px; }
            .pos-chead > svg { width: 24px; height: 24px; color: var(--nr-primary); flex: none; }
            .pos-chead b { font-size: 16px; }
            .pos-chead .clr { display: inline-flex; align-items: center; gap: 4px; color: #DC2626; font-weight: 700; font-size: 13px; }
            .pos-chead .clr svg { width: 17px; height: 17px; }
            .pos-chead .hold { color: var(--nr-muted); font-size: 12.5px; font-weight: 600; }
            .pos-who { display: flex; align-items: center; gap: 10px; width: 100%; padding: 12px 4px; border-bottom: 1px solid var(--nr-tint-4); text-align: left; font-size: 13.5px; }
            .pos-who > svg { width: 20px; height: 20px; color: var(--nr-primary); flex: none; }
            .pos-who > span { flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            .pos-who b { font-weight: 600; }
            .pos-who .chev, .pos-offrow .chev { width: 18px; height: 18px; flex: none; color: #555; transition: transform .2s; }
            .pos-who .chev.up { transform: rotate(180deg); }
            .pos-whobox, .pos-offbox { display: none !important; }
            .pos-whobox.open, .pos-offbox.open { display: grid !important; margin-top: 8px; }

            .pos-line { grid-template-columns: 44px minmax(0, 1fr) auto auto; gap: 8px; padding: 10px 0; border-bottom: 1px solid var(--nr-tint-4); }
            .pos-line .th { display: block; width: 44px; height: 44px; border-radius: 8px; object-fit: cover; background: var(--nr-tint-2); }
            .pos-line .nm { font-size: 13px; line-height: 1.25; }
            .pos-qty { gap: 3px; }
            .pos-qty button { width: 30px; height: 30px; background: var(--nr-tint-2); color: var(--nr-primary); font-size: 18px; line-height: 1; }
            .pos-qty input { width: 34px; border: 0; padding: 4px 0; font-weight: 600; }
            .pos-line > div:last-child { min-width: 0 !important; display: flex; align-items: center; gap: 4px; }
            .pos-line > div:last-child b { color: var(--nr-primary); font-size: 14px; white-space: nowrap; }
            .pos-line > div:last-child button { color: #555 !important; font-size: 15px; }

            .pos-offrow { display: flex; align-items: center; gap: 10px; width: 100%; padding: 13px 4px; border-bottom: 1px solid var(--nr-tint-4); font-size: 14px; }
            .pos-offrow > svg:first-child { width: 22px; height: 22px; flex: none; }
            .pos-offrow b { flex: 1; text-align: left; font-weight: 700; }
            .pos-offrow span { color: var(--nr-primary); font-size: 13px; }
            .pos-tot { margin-top: 10px; font-size: 15px; min-width: 0 !important; }
            .pos-tot tr.d td { color: #DC2626; }
            .pos-tot tr.g td { border-top: 0; background: var(--nr-tint-2); color: var(--nr-maroon-2, var(--nr-primary)); font-size: 16px; padding: 12px; }
            .pos-tot tr.g td:first-child { border-radius: 10px 0 0 10px; }
            .pos-tot tr.g td:last-child { border-radius: 0 10px 10px 0; font-size: 22px; }
            .pos-tot .m { display: inline; font-weight: 600; }
            .pos-act { display: none; }

            /* নিচের Pay বার: পুরো চওড়া */
            .pos-mbar { left: 0; right: 0; bottom: 0; border-radius: 18px 18px 0 0; padding: 12px 12px calc(12px + env(safe-area-inset-bottom)) 18px; background: var(--nr-maroon-2, var(--nr-primary)); }
            .pos-wrap.has-cart { padding-bottom: 84px; }
        }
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
            full: false,
            shift: false, {{-- মোবাইল: শিফটের মেনু খোলা --}}
            {{-- স্থির স্ক্রিন: pos-wrap-এর উচ্চতা = জানালার নিচ পর্যন্ত বাকি জায়গা --}}
            fit() {
                const w = this.$refs.wrap, html = document.documentElement;
                const on = !! w && window.innerWidth >= 1100 && window.innerHeight >= 560;
                html.classList.toggle('nr-pos-fixed', on);
                if (! on) { if (w) w.style.removeProperty('--pos-h'); return; }
                const top = w.getBoundingClientRect().top + window.scrollY;
                w.style.setProperty('--pos-h', Math.max(380, window.innerHeight - top - 14) + 'px');
            },
            {{-- ফুল স্ক্রিন: সাইড মেনু আর টপবার লুকায়। পছন্দটা এই ব্রাউজারে মনে থাকে (kiosk কম্পিউটারে একবার চাপলেই হয়) --}}
            syncFull() {
                this.full = !! document.fullscreenElement || localStorage.getItem('nr-pos-full') === '1';
                document.documentElement.classList.toggle('nr-pos-full', this.full);
                requestAnimationFrame(() => this.fit());
            },
            toggleFull() {
                if (this.full) {
                    localStorage.removeItem('nr-pos-full');
                    if (document.fullscreenElement) document.exitFullscreen?.();
                } else {
                    localStorage.setItem('nr-pos-full', '1');
                    document.documentElement.requestFullscreen?.().catch(() => {});
                }
                this.syncFull();
            },
            init() {
                document.documentElement.classList.add('nr-pos-page');
                this.syncFull();
                document.addEventListener('fullscreenchange', () => {
                    {{-- Esc চেপে ফুল স্ক্রিন থেকে বের হলে সাইড মেনুও ফিরে আসে --}}
                    if (! document.fullscreenElement) localStorage.removeItem('nr-pos-full');
                    this.syncFull();
                });
                window.addEventListener('resize', () => this.fit());
                {{-- Livewire আপডেটে উপরের বার বদলাতে পারে, তাই আবার মাপা --}}
                Livewire.hook('commit', ({ succeed }) => succeed(() => requestAnimationFrame(() => this.fit())));
            },
            destroy() { document.documentElement.classList.remove('nr-pos-fixed', 'nr-pos-full', 'nr-pos-page'); },
            printUrl: null,
            {{-- ট্যাব/মোবাইল (মালিক 2026-12-04): Android/iPad-এর ব্রাউজার লুকানো iframe-এর প্রিন্টে পুরো POS পেজ ছাপে।
                 তাই সেখানে রসিদ নতুন ট্যাবে খোলে, প্রিন্ট শেষে ট্যাব বন্ধ হয়। পপ-আপ আটকালে "Print receipt" বাটন। --}}
            touch() {
                return /Android|iPad|iPhone|iPod/i.test(navigator.userAgent)
                    || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
                    || matchMedia('(hover: none) and (pointer: coarse)').matches;
            },
            popupUrl(url) { return url + (url.includes('?') ? '&' : '?') + 'popup=1'; },
            print(url) {
                if (this.touch()) {
                    const w = window.open(this.popupUrl(url), '_blank');
                    this.printUrl = w ? null : url;
                    return;
                }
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

    {{-- পপ-আপ আটকালে: চাপলে রসিদ/ইনভয়েস নতুন ট্যাবে (ব্যবহারকারীর চাপ, তাই ব্রাউজার আটকায় না) --}}
    <a x-show="printUrl" x-cloak :href="printUrl && popupUrl(printUrl)" target="_blank" x-on:click="setTimeout(() => printUrl = null, 50)"
       class="pos-printnow" style="position: fixed; left: 50%; bottom: 5.5rem; transform: translateX(-50%); z-index: 60; background: var(--nr-maroon-2, #0e4f24); color: #fff; font-weight: 700; padding: .8rem 1.4rem; border-radius: 999px; box-shadow: 0 6px 20px rgba(0,0,0,.25)">🖨 Print receipt</a>

    {{-- মোবাইল (মালিকের নমুনা 2026-12-04): টপবারে "POS", শিফট চালু পিল, ফুল স্ক্রিন --}}
    <div class="pos-mhead">
        <b>POS</b>
        @if ($s)
            <button type="button" class="pos-mshift" x-on:click="shift = ! shift" :aria-expanded="shift"><i></i>Shift on</button>
        @endif
        <span style="flex: 1"></span>
        <button type="button" class="pos-mfull" x-on:click="toggleFull()" :aria-label="full ? 'Exit full screen' : 'Full screen'">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 9V5a1 1 0 0 1 1-1h4M15 4h4a1 1 0 0 1 1 1v4M20 15v4a1 1 0 0 1-1 1h-4M9 20H5a1 1 0 0 1-1-1v-4"/></svg>
        </button>
    </div>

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
                <p>No counter yet. @if (\App\Filament\Resources\PosTerminalResource::canCreate())<a class="text-primary-600 underline" href="{{ \App\Filament\Resources\PosTerminalResource::getUrl() }}">Add a counter</a>@else Ask a manager to add a counter.@endif</p>
            @endif
        </div>
    @else
        <div class="pos-shiftbg" x-show="shift" x-cloak x-on:click="shift = false"></div>
        <div class="pos-bar pos-shiftbar" :class="shift && 'open'" style="margin-bottom: 10px">
            <span class="nr-pill nr-pill-cod">{{ $s->terminal->name }} · {{ $s->terminal->warehouse?->name }}</span>
            <span class="nr-empty">Shift opened {{ $s->opened_at->format('h:i A') }}</span>
            <span style="flex: 1"></span>
            @if ($lastOrderId)
                {{-- শেষ বিক্রি দুই ধরনে (মালিক 2026-12-04): থার্মাল রসিদ বা A4 ইনভয়েস --}}
                <button type="button" wire:click="printReceipt" class="pos-chip" title="Print the last sale on the POS (thermal) printer">🧾 Reprint receipt</button>
                <button type="button" wire:click="printInvoice" class="pos-chip" title="Print the last sale as an A4 invoice">📄 A4 invoice</button>
            @endif
            {{ $this->dueAction }}
            @if (\App\Services\GiftCard\GiftCards::on()){{ $this->giftCardAction }}@endif
            {{ $this->cashAction }}
            {{ $this->closeAction }}
            <button type="button" class="pos-chip" x-on:click="toggleFull()" x-text="full ? '✕ Exit full screen' : '⛶ Full screen'">⛶ Full screen</button>
        </div>

        <div class="pos-wrap {{ $cart ? 'has-cart' : '' }}" x-ref="wrap">
            {{-- বাম: প্রোডাক্ট --}}
            <div class="nr-card">
                <div class="pos-bar">
                    <button type="button" class="pos-scanbtn" aria-label="Scan barcode" x-on:click="$refs.search.focus()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2M7 8v8M10.5 8v8M14 8v8M17 8v8"/></svg>
                    </button>
                    {{-- wire:model নয়: সার্ভারের উত্তর এসে চলমান স্ক্যানের লেখা মুছে না দেয় --}}
                    <input type="search" class="pos-search" x-ref="search" autofocus autocomplete="off" x-init="$el.focus()" x-on:pos-focus.window="$el.focus()"
                        :class="bad && 'bad'"
                        placeholder="Scan barcode or type product name…"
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
                            @php($md = $p->relationLoaded('medicine') ? $p->medicine : null)
                            @if ($md)<small class="sku">{{ $md->line() }}@if ($md->company)<br>{{ $md->company }}@endif</small>
                            @elseif ($p->sku)<small class="sku">SKU: {{ $p->sku }}</small>@endif
                            @if ($md)
                                @php($one = $p->batch?->mrp ?? (float) $p->price)
                                <span class="pr">{{ $m($one * $md->strip_size) }}@if ($md->strip_size > 1)<small>/strip</small>@endif</span>
                                <small class="stk"><i> · </i>{{ $p->shop_stock > 0 ? $md->pack($p->shop_stock) : 'No stock' }}</small>
                                @if ($p->batch?->expiry_date)<small class="nr-ph-exp {{ $p->batch->expiry_date->lte(today()->addDays(90)) ? 'soon' : '' }}">Exp {{ $p->batch->expiry_date->format('m/Y') }}</small>@endif
                                @if ($md->rx)<span class="pos-wt">Rx</span>@endif
                            @else
                            <span class="pr">{{ $m($p->effectivePrice()) }}@if ($p->unitLabel())<small>/{{ $p->unitLabel() }}</small>@endif</span>
                            <small class="stk"><i> · </i>{{ $p->has_variants ? $p->variants->count().' options' : 'Stock: '.\App\Support\Qty::label($p->shop_stock, $p->unitLabel()) }}</small>
                            @endif
                            @if ($p->place)<small class="nr-shelf" title="Shelf">📍 {{ $p->place }}</small>@endif
                            @if ($p->other_stock)<small class="stk-other" title="Stock in other branches">Other branches: {{ $p->other_stock }}</small>@endif
                            @if ($p->isWeighed())<span class="pos-wt">⚖ by weight</span>@endif
                            <span class="pos-add">+ Add</span>
                        </button>
                    @empty
                        <p class="nr-empty">No products.</p>
                    @endforelse
                </div>
            </div>

            {{-- ডান: কার্ট --}}
            <div class="nr-card pos-cart" x-data="{ who: false, off: false }">
                {{-- মোবাইল: কার্টের মাথা --}}
                <div class="pos-chead">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h3l2.7 12.4a1.5 1.5 0 0 0 1.5 1.1h8.6a1.5 1.5 0 0 0 1.5-1.1L21 7H6"/></svg>
                    <b>Cart ({{ count($q['lines']) }} {{ count($q['lines']) === 1 ? 'item' : 'items' }})</b>
                    <span style="flex: 1"></span>
                    @if ($cart)
                        <button type="button" wire:click="hold" class="hold" title="Hold this cart">⏸ Hold</button>
                        <button type="button" wire:click="clearCart" wire:confirm="Clear this cart?" class="clr">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/></svg>Clear cart</button>
                    @endif
                </div>
                <button type="button" class="pos-who" x-on:click="who = ! who">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>
                    <span>Customer: <b>{{ $cust ? $cust->name.' ('.$cust->phone.')' : ($phone ? ($customerName ?: 'New customer').' ('.$phone.')' : 'Walk-in customer') }}</b></span>
                    <svg class="chev" :class="who && 'up'" viewBox="0 0 20 20" fill="currentColor"><path d="M5.3 7.3a1 1 0 0 1 1.4 0L10 10.6l3.3-3.3a1 1 0 1 1 1.4 1.4l-4 4a1 1 0 0 1-1.4 0l-4-4a1 1 0 0 1 0-1.4z"/></svg>
                </button>
                <div class="pos-row2 pos-whobox" :class="who && 'open'" style="margin-bottom: 8px">
                    <input type="tel" class="pos-in" placeholder="Customer phone (optional)" wire:model.live.debounce.500ms="phone">
                    <input type="text" class="pos-in" placeholder="Name" wire:model.blur="customerName">
                </div>
                @if ($cust)
                    <p class="nr-empty" style="margin: -2px 0 8px">
                        {{ $cust->name }} · {{ $cust->total_orders }} orders
                        @if (($due = \App\Services\Pos\PosService::customerDue($cust)) > 0) · <b style="color: #b91c1c">Due {{ $m($due) }}</b>@endif
                        @if (\App\Services\Wallet\WalletService::on()) · Wallet {{ $m(app(\App\Services\Wallet\WalletService::class)->balanceOf($cust)) }}@endif
                    </p>
                @endif

                @if (\App\Services\Membership\Membership::on() && $phone !== '')
                    @if ($cust?->member_no)
                        <p class="nr-empty" style="margin: -2px 0 8px"><b>★ {{ $cust->tier?->name ?? 'Member' }}</b>{{ $cust->tier ? ' · '.$cust->tier->percent().' discount' : '' }}{{ ($q['coupon'] ?? null) && $cust->tier ? ' (not with a coupon)' : '' }}</p>
                    @elseif (\App\Support\Permissions::can('members', 'create') && ! \App\Sync\Node::isLocal() && \App\Support\Phone::normalize($phone))
                        <div class="pos-chips" style="margin: 0 0 8px"><button type="button" class="pos-chip" wire:click="makeMember">★ Add as member</button></div>
                    @endif
                @endif
                @if ($cust && \App\Services\Pharmacy\Pharmacy::on())
                    <div class="pos-chips" style="margin: 0 0 8px">
                        <button type="button" class="pos-chip" wire:click="repeatLast">↻ Last bill again</button>
                        <button type="button" class="pos-chip" wire:click="addRegular">↻ Regular medicines</button>
                    </div>
                @endif
                @php($meds = \App\Services\Pharmacy\Pharmacy::of(collect($q['lines'])->pluck('product_id')))

                <div class="pos-lines">
                @forelse ($q['lines'] as $i => $line)
                    @php($key = ($line['product_id'] ?? 0).'-'.($line['variant_id'] ?? 0))
                    <div class="pos-line {{ $key === $lastKey ? 'hit' : '' }}" wire:key="line-{{ $key }}-{{ \App\Support\Qty::fmt($line['qty'] ?? 1) }}" @if ($key === $lastKey) x-init="$el.scrollIntoView({ block: 'nearest' })" @endif>
                        @php($th = $thumbs[$line['product_id'] ?? 0] ?? null)
                        @if ($th)<img class="th" src="{{ $th }}" alt="" loading="lazy">@else<span class="th"></span>@endif
                        <div>
                            <div class="nm">{{ $line['name'] ?? 'Item' }}</div>
                            <div class="sub">{{ $line['variant_label'] ?? '' }} @isset($line['unit_price']) {{ $m($line['unit_price']) }}@if (! empty($line['unit']))/{{ $line['unit'] }}@endif @endisset @if (! empty($line['wholesale']))<span class="nr-pre" title="Retail {{ $m($line['retail_price'] ?? 0) }}">Dealer</span>@endif</div>
                            @isset($q['errors']['items.'.$i])<div class="err">{{ $q['errors']['items.'.$i] }}</div>@endisset
                            @if ($md = $meds->get($line['product_id'] ?? 0))
                                <div class="nr-ph-pack">
                                    <span>{{ $md->pack((float) ($line['qty'] ?? 0)) }}</span>
                                    @if ($md->strip_size > 1)<button type="button" wire:click="addPack('{{ $key }}', 'strip')" title="{{ $md->strip_size }} pcs">+ Strip</button>@endif
                                    @if ($md->boxSize() > $md->strip_size)<button type="button" wire:click="addPack('{{ $key }}', 'box')" title="{{ $md->boxSize() }} pcs">+ Box</button>@endif
                                    <button type="button" wire:click="$set('altFor', {{ (int) $line['product_id'] }})" title="Same generic and strength, other companies">Same medicine</button>
                                </div>
                            @endif
                            @if (! empty($cart[$key]['serials']))
                                <div class="pos-sn">@foreach ($cart[$key]['serials'] as $sn)<span>{{ $sn }}<button type="button" wire:click="removeSerial('{{ $key }}', @js($sn))" title="Remove this piece">×</button></span>@endforeach</div>
                            @endif
                        </div>
                        @if (isset($cart[$key]['serials']))
                            <div class="pos-qty"><span class="sub">× {{ count($cart[$key]['serials']) }}</span></div>
                        @elseif (! empty($line['weighed']))
                            {{-- ওজনের পণ্য: দশমিক ঘর, +/− নেই --}}
                            <div class="pos-qty">
                                <input type="number" min="0" step="0.001" inputmode="decimal" style="width: 78px" value="{{ \App\Support\Qty::fmt($line['qty'] ?? 0) }}" wire:change="setQty('{{ $key }}', $event.target.value)">
                                <span class="sub">{{ $line['unit'] ?? '' }}</span>
                            </div>
                        @else
                            <div class="pos-qty">
                                <button type="button" wire:click="setQty('{{ $key }}', {{ (int) ($line['qty'] ?? 1) - 1 }})">−</button>
                                <input type="number" min="0" value="{{ \App\Support\Qty::fmt($line['qty'] ?? 1) }}" wire:change="setQty('{{ $key }}', $event.target.value)">
                                <button type="button" wire:click="setQty('{{ $key }}', {{ (int) ($line['qty'] ?? 1) + 1 }})">+</button>
                            </div>
                        @endif
                        <div style="text-align: right; min-width: 74px">
                            <b>{{ isset($line['line_total']) ? $m($line['line_total']) : '—' }}</b>
                            <button type="button" wire:click="remove('{{ $key }}')" title="Remove" style="color: #b91c1c; margin-left: 4px">✕</button>
                        </div>
                    </div>
                @empty
                    <p class="nr-empty" style="padding: 24px 0; text-align: center">Scan or tap a product to start.</p>
                @endforelse
                </div>

                <div class="pos-foot">
                @if ($cart)
                    <button type="button" class="pos-offrow" x-on:click="off = ! off">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 8a2 2 0 0 0 2-2h14a2 2 0 0 0 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 0-2 2H5a2 2 0 0 0-2-2v-2a2 2 0 0 0 0-4z"/><path d="M9 9h.01M15 15h.01M15 9l-6 6"/></svg>
                        <b>Discount / Coupon</b>
                        <span>{{ $coupon ?: ((float) $discount > 0 ? $m($discount) : 'Enter coupon code') }}</span>
                        <svg class="chev" viewBox="0 0 20 20" fill="currentColor"><path d="M7.3 5.3a1 1 0 0 1 1.4 0l4 4a1 1 0 0 1 0 1.4l-4 4a1 1 0 1 1-1.4-1.4L10.6 10 7.3 6.7a1 1 0 0 1 0-1.4z"/></svg>
                    </button>
                    <div class="pos-row2 pos-offbox" :class="off && 'open'" style="margin: 10px 0">
                        <input type="number" step="0.01" min="0" class="pos-in" placeholder="Discount ৳" wire:model.live.debounce.500ms="discount">
                        <input type="text" class="pos-in" placeholder="Coupon" wire:model.live.debounce.700ms="coupon">
                    </div>
                    @foreach (['discount', 'coupon'] as $f)
                        @isset($q['errors'][$f])<p class="nr-empty" style="color: #b91c1c">{{ $q['errors'][$f] }}</p>@endisset
                    @endforeach
                    <table class="pos-tot">
                        <tr><td>Subtotal</td><td class="r">{{ $m($q['subtotal']) }}</td></tr>
                        @if (($q['member_discount'] ?? 0) > 0)<tr class="d"><td>{{ $q['member_tier'] }} member discount</td><td class="r">− {{ $m($q['member_discount']) }}</td></tr>@endif
                        @if ((float) $q['discount'] - ($q['member_discount'] ?? 0) > 0.004)<tr class="d"><td>Discount</td><td class="r">− {{ $m((float) $q['discount'] - ($q['member_discount'] ?? 0)) }}</td></tr>@endif
                        @if ((float) ($q['vat'] ?? 0) > 0)<tr><td>VAT {{ $q['vat_inclusive'] ? '(included)' : '' }}</td><td class="r">{{ $m($q['vat']) }}</td></tr>@endif
                        <tr class="g"><td>Total<span class="m"> (payable)</span></td><td class="r">{{ $m($q['total']) }}</td></tr>
                    </table>
                    <div class="pos-act">
                        <button type="button" wire:click="hold" class="pos-btn pos-ghost" title="Hold this cart">⏸ Hold</button>
                        <button type="button" wire:click="clearCart" wire:confirm="Clear this cart?" class="pos-btn pos-ghost" title="Clear this cart">✕ Clear</button>
                        <button type="button" wire:click="startPay" class="pos-btn pos-pay" @disabled($q['errors'])>Pay {{ $m($q['total']) }}</button>
                    </div>
                @endif

                @if ($this->holds()->isNotEmpty())
                    <div class="pos-holds">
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
        </div>

        {{-- ছোট স্ক্রিন: নিচে কার্টের বার, চাপলে কার্টে যায় --}}
        @if ($cart && $q['lines'])
            <div class="pos-mbar">
                <button type="button" class="go" x-on:click="document.querySelector('.pos-cart')?.scrollIntoView({ behavior: 'smooth' })">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h3l2.7 12.4a1.5 1.5 0 0 0 1.5 1.1h8.6a1.5 1.5 0 0 0 1.5-1.1L21 7H6"/></svg>
                    <span>{{ count($q['lines']) }} {{ count($q['lines']) === 1 ? 'item' : 'items' }}</span>
                    <i></i>
                    <span><small>Total:</small> {{ $m($q['total']) }}</span>
                </button>
                <button type="button" class="pay" wire:click="startPay" @disabled($q['errors'])>Pay →</button>
            </div>
        @endif

        {{-- ওজনের বক্স (plan.md §১৪.ঙ-ক): পাল্লা দেখে ওজন লিখে Enter --}}
        @if ($weighKey && ($wp = $this->weighProduct()))
            <div class="pos-modal" wire:click.self="cancelWeight">
                <div style="width: min(380px, 94vw)">
                    <h3 style="font-weight: 800; font-size: 18px">⚖ {{ $wp->name }}</h3>
                    <p class="nr-empty" style="margin: 2px 0 12px">{{ $m($wp->effectivePrice()) }} / {{ $wp->unitLabel() ?? 'unit' }} — enter the weight from the scale.</p>
                    <div style="display: flex; gap: 8px; align-items: center">
                        <input type="number" step="0.001" min="0" inputmode="decimal" class="pos-in" style="font-size: 22px; font-weight: 700"
                            placeholder="0.000" wire:model="weight" x-init="setTimeout(() => $el.focus(), 80)" x-on:keydown.enter.prevent="$wire.confirmWeight()" x-on:keydown.escape.prevent="$wire.cancelWeight()">
                        <b style="font-size: 18px">{{ $wp->unitLabel() ?? '' }}</b>
                    </div>
                    @error('weight')<p class="nr-empty" style="color: #b91c1c; margin-top: 6px">{{ $message }}</p>@enderror
                    <div class="pos-row2" style="margin-top: 14px">
                        <button type="button" wire:click="cancelWeight" class="pos-btn pos-ghost">Cancel</button>
                        <button type="button" wire:click="confirmWeight" class="pos-btn pos-pay" style="font-size: 16px; padding: 10px">Add</button>
                    </div>
                </div>
            </div>
        @endif

        {{-- ভ্যারিয়েন্ট বাছাই --}}
        @if ($pickProduct)
            <div class="pos-modal" wire:click.self="$set('pickProduct', null)">
                <div>
                    <h3 style="font-weight: 800; margin-bottom: 10px">Choose an option</h3>
                    <div class="pos-grid">
                        @foreach ($this->variantChoices() as $v)
                            <button type="button" wire:click="pickVariant({{ $v->id }})" class="pos-tile {{ ($v->shop_stock ?? 0) <= 0 ? 'out' : '' }}">
                                <b>{{ collect($v->options)->filter()->implode(' / ') ?: $v->sku }}</b>
                                @if ($v->sku)<small class="sku">SKU: {{ $v->sku }}</small>@endif
                                <span class="pr">{{ $m($v->effectivePrice()) }}</span>
                                <small> · Stock {{ $v->shop_stock }}</small>
                                @if ($v->place)<small class="nr-shelf" title="Shelf">📍 {{ $v->place }}</small>@endif
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif

        {{-- একই জেনেরিক আর শক্তির অন্য কোম্পানির ওষুধ --}}
        @if ($altFor)
            @php($af = \App\Models\Product::with('medicine')->find($altFor))
            <div class="pos-modal" wire:click.self="$set('altFor', null)">
                <div>
                    <h3 style="font-weight: 800; font-size: 18px">Same medicine, other companies</h3>
                    <p class="nr-empty" style="margin: 2px 0 12px">{{ $af?->medicine?->line() }}</p>
                    <div class="pos-grid" style="max-height: 60vh">
                        @forelse ($this->alternatives() as $v)
                            <button type="button" wire:click="takeAlternative({{ $v->id }})" class="pos-tile" wire:key="alt{{ $v->id }}">
                                <b>{{ $v->name }}</b>
                                <small class="sku">{{ $v->medicine->company }}</small>
                                <span class="pr">{{ $m((float) $v->price * $v->medicine->strip_size) }}@if ($v->medicine->strip_size > 1)<small>/strip</small>@endif</span>
                                <small class="stk">{{ $v->medicine->pack($v->shop_stock) }}</small>
                                @if ($v->place)<small class="nr-shelf" title="Shelf">📍 {{ $v->place }}</small>@endif
                            </button>
                        @empty
                            <p class="nr-empty">No other company's medicine with the same generic and strength is in stock.</p>
                        @endforelse
                    </div>
                    <button type="button" wire:click="$set('altFor', null)" class="pos-btn pos-ghost" style="margin-top: 14px">Close</button>
                </div>
            </div>
        @endif

        {{-- পেমেন্ট --}}
        @if ($paying && $q && $q['lines'])
            <div class="pos-modal" wire:click.self="$set('paying', false)">
                <div>
                    <h3 style="font-weight: 800; font-size: 20px">Payment — {{ $m($q['total']) }}</h3>
                    <p class="nr-empty" style="margin-bottom: 12px">Split between methods if needed. Unpaid part becomes the customer's due (phone needed).</p>
                    @if ($rxn = $this->rxNames($q['lines']))
                        @php($must = app(\App\Services\Pharmacy\Pharmacy::class)->needRx())
                        <div class="nr-ph-rx">
                            <b>Prescription{{ $must ? '' : ' (optional)' }}</b> <span class="nr-empty">{{ implode(', ', $rxn) }}</span>
                            <div class="pos-row2" style="margin-top: 8px">
                                <input type="text" class="pos-in" maxlength="160" placeholder="Doctor's name" aria-label="Doctor's name" wire:model="rx.doctor">
                                <input type="text" class="pos-in" maxlength="120" placeholder="Patient's name" aria-label="Patient's name" wire:model="rx.patient">
                                <input type="text" class="pos-in" maxlength="20" placeholder="Age" aria-label="Patient's age" wire:model="rx.age">
                                <label class="pos-chip" style="text-align: center; cursor: pointer">{{ $rxPhoto ? '✓ Photo added' : '📷 Photo of the prescription' }}<input type="file" accept="image/*" capture="environment" wire:model="rxPhoto" style="display: none"></label>
                            </div>
                            <span wire:loading wire:target="rxPhoto" class="nr-empty">Uploading the photo…</span>
                            @error('rxPhoto')<p class="nr-empty" style="color: #b91c1c">{{ $message }}</p>@enderror
                        </div>
                    @endif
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
                        <button type="button" wire:click="complete" wire:loading.attr="disabled" wire:target="complete, rxPhoto" class="pos-btn pos-pay">✓ Complete sale</button>
                    </div>
                </div>
            </div>
        @endif
    @endunless
    </div>
</x-filament-panels::page>
