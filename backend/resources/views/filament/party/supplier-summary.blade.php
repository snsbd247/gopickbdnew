{{-- সাপ্লায়ার প্রোফাইলের কার্ড (v1.36.0) — $getState() = SupplierPayments::summary() --}}
@php($s = $getState())
@php($m = fn ($v) => \App\Filament\Support\Ui::money($v))
@include('filament.party.cards', ['cards' => [
    ['Total purchased', $m($s['bought']), $s['purchases'].' received purchase(s)', 'blue'],
    ['Paid', $m($s['paid']), null, 'green'],
    ['Due now', $m($s['due']), $s['due'] > 0 ? 'Pay with the button above' : 'No due', $s['due'] > 0 ? 'red' : 'green'],
    ['Returns', (string) $s['returns'], $s['returned'] > 0 ? 'Value '.$m($s['returned']) : null, 'amber'],
    ['Last purchase', $s['last'] ? \Carbon\Carbon::parse($s['last'])->format('d M Y') : '—', null, 'purple'],
]])
