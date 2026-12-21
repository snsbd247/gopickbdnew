{{-- কাস্টমার/সাপ্লায়ারের Statement ট্যাব (v1.36.0) --}}
@php
    $st = $this->statement();
    $supplier = static::partyType() === 'supplier';
    $money = fn ($v) => \App\Filament\Support\Ui::money($v);
@endphp
<div class="nr-stmt">
    <div class="nr-stmt-bar">
        <label>From <input type="date" wire:model.live="from"></label>
        <label>To <input type="date" wire:model.live="to"></label>
        <span class="sp"></span>
        <a href="{{ $this->link() }}" target="_blank" class="nr-stmt-btn">
            <x-filament::icon icon="heroicon-o-printer" class="h-4 w-4" /> Print / PDF</a>
        <a href="{{ $this->link('csv') }}" class="nr-stmt-btn">
            <x-filament::icon icon="heroicon-o-arrow-down-tray" class="h-4 w-4" /> Excel (CSV)</a>
    </div>
    <div class="nr-stmt-cards">
        <div><span>Opening balance</span><b>{{ $money($st['opening']) }}</b></div>
        <div><span>{{ $supplier ? 'Purchased' : 'Sales / charges' }}</span><b>{{ $money($supplier ? $st['credit'] : $st['debit']) }}</b></div>
        <div><span>{{ $supplier ? 'Paid / returned' : 'Paid / credit' }}</span><b>{{ $money($supplier ? $st['debit'] : $st['credit']) }}</b></div>
        <div class="c"><span>Closing balance</span><b>{{ $money($st['closing']) }}</b></div>
    </div>
    <div class="nr-stmt-wrap">
        <table class="nr-stmt-t">
            <thead><tr><th>Date</th><th>Details</th><th>Ref</th><th class="r">{{ $supplier ? 'Paid / returned' : 'Sale / charge' }}</th><th class="r">{{ $supplier ? 'Purchased' : 'Paid / credit' }}</th><th class="r">Balance</th></tr></thead>
            <tbody>
                <tr class="o"><td></td><td>Opening balance</td><td></td><td></td><td></td><td class="r">{{ $money($st['opening']) }}</td></tr>
                @forelse ($st['rows'] as $r)
                    <tr><td>{{ $r->date->format('d M Y') }}</td><td class="nr-bn">{{ $r->text }}</td><td>{{ $r->ref }}</td>
                        <td class="r">{{ $r->debit ? $money($r->debit) : '' }}</td><td class="r">{{ $r->credit ? $money($r->credit) : '' }}</td><td class="r"><b>{{ $money($r->balance) }}</b></td></tr>
                @empty
                    <tr><td colspan="6" class="e">Nothing in these dates.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="nr-stmt-note">Balance = {{ $supplier ? 'what we still owe the supplier' : 'what the customer still owes (minus = we owe the customer)' }}.</p>
    <style>
        .nr-stmt-bar { display: flex; flex-wrap: wrap; gap: .6rem; align-items: center; margin-bottom: .8rem; }
        .nr-stmt-bar label { font-size: .8rem; color: #6b5e66; display: flex; gap: .35rem; align-items: center; }
        .nr-stmt-bar input { border: 1px solid #e3d6dd; border-radius: .5rem; padding: .35rem .5rem; font-size: .85rem; background: #fff; }
        .nr-stmt-bar .sp { flex: 1; }
        .nr-stmt-btn { display: inline-flex; gap: .35rem; align-items: center; border: 1px solid #e3d6dd; border-radius: .55rem; padding: .4rem .75rem; font-size: .82rem; font-weight: 600; background: #fff; }
        .nr-stmt-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: .6rem; margin-bottom: .8rem; }
        .nr-stmt-cards div { border: 1px solid #eee2e8; border-radius: .7rem; padding: .6rem .8rem; background: #fff; }
        .nr-stmt-cards span { display: block; font-size: .74rem; color: #8a7480; }
        .nr-stmt-cards b { font-size: 1.05rem; }
        .nr-stmt-cards .c b { color: var(--primary-600, #8B1E4F); }
        .nr-stmt-wrap { overflow-x: auto; border: 1px solid #eee2e8; border-radius: .7rem; background: #fff; }
        .nr-stmt-t { width: 100%; border-collapse: collapse; font-size: .84rem; min-width: 640px; }
        .nr-stmt-t th { text-align: left; background: #faf5f8; padding: .55rem .7rem; font-weight: 600; }
        .nr-stmt-t td { padding: .5rem .7rem; border-top: 1px solid #f3eaef; }
        .nr-stmt-t .r { text-align: right; white-space: nowrap; }
        .nr-stmt-t tr.o td { background: #fcf9fb; font-weight: 600; }
        .nr-stmt-t td.e { text-align: center; color: #9b8f96; padding: 1.2rem; }
        .nr-stmt-note { font-size: .76rem; color: #8a7480; margin: .5rem 0 0; }
        .dark .nr-stmt-cards div, .dark .nr-stmt-wrap, .dark .nr-stmt-btn, .dark .nr-stmt-bar input { background: transparent; border-color: #3f3f46; }
        .dark .nr-stmt-t th, .dark .nr-stmt-t tr.o td { background: rgba(255,255,255,.04); }
    </style>
</div>
