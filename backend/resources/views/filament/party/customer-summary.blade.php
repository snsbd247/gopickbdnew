{{-- কাস্টমার প্রোফাইলের কার্ড (v1.36.0) — $getState() = CustomerPayments::summary() --}}
@php($s = $getState())
@php($m = fn ($v) => \App\Filament\Support\Ui::money($v))
@include('filament.party.cards', ['cards' => array_values(array_filter([
    ['Total bought', $m($s['bought']), $s['sales'].' shop sale(s)', 'blue'],
    ['Paid', $m($s['paid']), null, 'green'],
    ['Due now', $m($s['due']), $s['due'] > 0 ? 'Receive with the button above' : 'No due', $s['due'] > 0 ? 'red' : 'green'],
    ['Returns', (string) $s['returns'], $s['refunded'] > 0 ? 'Refunded '.$m($s['refunded']) : null, 'amber'],
    ['Last purchase', $s['last'] ? \Carbon\Carbon::parse($s['last'])->format('d M Y') : '—', $s['last'] ? \Carbon\Carbon::parse($s['last'])->diffForHumans() : null, 'purple'],
    $s['wallet'] !== null ? ['Wallet', $m($s['wallet']), 'Advance / store credit', 'gray'] : null,
]))])
