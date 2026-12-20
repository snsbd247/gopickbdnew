@php
    $st = $this->stats();
@endphp
<x-filament-panels::page>
    <div class="nr-rd-stats">
        <div class="nr-card"><span>Notifications on (all devices)</span><b>{{ number_format($st['total']) }}</b></div>
        <div class="nr-card"><span>Logged-in customers (order updates + offers)</span><b>{{ number_format($st['customers']) }}</b></div>
        <div class="nr-card"><span>Visitors (offers only)</span><b>{{ number_format($st['guests']) }}</b></div>
    </div>

    <div class="nr-card nr-ap-help">
        <b>How customers get the app</b>
        <p>On a phone, the website shows an <i>Install app</i> button (Android/Chrome), or on iPhone: Share → <i>Add to Home Screen</i>. The app opens your website full-screen with your logo and colours (Settings → Theme / Brand).</p>
        <p>Customers turn on notifications from <i>My account</i>. Logged-in customers get a notification when an order is confirmed, shipped, delivered or cancelled. Offers you send from here go to everyone who turned them on.</p>
    </div>

    <div class="nr-card">
        <h3 class="nr-ap-h">Sent notifications</h3>
        @php $rows = $this->campaigns(); @endphp
        @if ($rows->isEmpty())
            <p class="nr-empty">Nothing sent yet. Use <b>Send a notification</b> above.</p>
        @else
            <div style="overflow-x:auto">
            <table class="nr-table" style="width:100%">
                <thead><tr><th>Date</th><th>Title / message</th><th>Page</th><th class="r">Sent</th><th class="r">Shown</th><th>By</th></tr></thead>
                <tbody>
                @foreach ($rows as $c)
                    <tr>
                        <td style="white-space:nowrap">{{ $c->created_at?->format('M j, Y g:i A') }}</td>
                        <td><b>{{ $c->title }}</b><br><span class="nr-empty">{{ $c->body }}</span></td>
                        <td>{{ $c->url ?: '/' }}</td>
                        <td class="r">{{ number_format($c->sent) }}</td>
                        <td class="r">{{ number_format($c->opened) }}</td>
                        <td>{{ $c->creator?->name ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>
