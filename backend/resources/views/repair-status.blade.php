{{-- মেরামতের অবস্থা: /job/{token} আর /repair (জব নম্বর + ফোন) --}}
@php
    $brand = \App\Services\Theme\ThemeColors::brand();
    $states = \App\Models\RepairJob::STATES;
    $phone = app(\App\Services\Settings\SettingsRepository::class)->get('general.phone');
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Repair status — {{ \App\Support\Brand::name() }}</title>
    <link rel="icon" href="{{ \App\Support\Brand::favicon() }}">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: color-mix(in srgb, {{ $brand }} 6%, #fff); color: #1F1720; font: 16px/1.5 system-ui, 'Segoe UI', Roboto, sans-serif; }
        main { max-width: 520px; margin: 0 auto; padding: 24px 16px 40px; }
        .logo { text-align: center; margin-bottom: 18px; } .logo img { max-height: 48px; max-width: 220px; object-fit: contain; }
        .card { background: #fff; border-radius: 14px; padding: 20px; margin-bottom: 14px; }
        h1 { font-size: 1.35rem; margin: 0 0 4px; } h2 { font-size: 1rem; margin: 0 0 8px; } p { margin: 0 0 8px; } .muted { color: #6B5E66; font-size: .92rem; }
        .state { font-size: 1.25rem; font-weight: 700; color: {{ $brand }}; margin: 10px 0 4px; }
        dl { display: grid; grid-template-columns: auto 1fr; gap: 6px 16px; margin: 0; } dt { color: #6B5E66; } dd { margin: 0; text-align: right; font-weight: 600; }
        ul { list-style: none; margin: 0; padding: 0; } li { display: flex; justify-content: space-between; gap: 12px; padding: 7px 0; border-top: 1px solid #EFE7EB; } li:first-child { border: 0; }
        label { display: block; font-weight: 600; margin: 12px 0 4px; }
        input { width: 100%; min-height: 48px; border: 1px solid #D6CDD2; border-radius: 10px; padding: 8px 12px; font: inherit; } input:focus { outline: 2px solid {{ $brand }}; border-color: transparent; }
        button, .btn { display: block; width: 100%; min-height: 48px; border: 0; border-radius: 10px; background: {{ $brand }}; color: #fff; font: inherit; font-weight: 700; cursor: pointer; margin-top: 16px; text-align: center; text-decoration: none; padding: 12px; }
        .err { color: #B3261E; font-weight: 600; }
    </style>
</head>
<body>
<main>
    <div class="logo">@if ($logo = \App\Support\Brand::logo())<img src="{{ $logo }}" alt="{{ \App\Support\Brand::name() }}">@else<strong>{{ \App\Support\Brand::name() }}</strong>@endif</div>
    @if (! $j)
        <form method="post" action="{{ url('/repair') }}" class="card">
            @csrf
            <h1>Repair status</h1>
            <p class="muted">Type the job number from your slip and your mobile number.</p>
            @if ($errors->any())<p class="err" role="alert">{{ $errors->first() }}</p>@endif
            <label for="job">Job number</label><input id="job" name="job" value="{{ old('job') }}" placeholder="JC-00001" required maxlength="20" autocomplete="off">
            <label for="phone">Mobile number</label><input id="phone" name="phone" type="tel" value="{{ old('phone') }}" placeholder="01XXXXXXXXX" required maxlength="20">
            <button>Check</button>
        </form>
    @else
        <div class="card">
            <h1>{{ $j->card ? $j->card->vehicle->plate : $j->device() }}</h1>
            @if ($j->card)<p>{{ $j->card->vehicle->title() }}</p>@endif
            <p class="muted">{{ $j->card ? 'Job card' : 'Job' }} {{ $j->job_no }} · received {{ $j->created_at->format('d M Y') }}</p>
            <p class="state">{{ $j->card ? (['received' => 'We have your vehicle', 'diagnosing' => 'We are checking your vehicle', 'repairing' => 'Work is going on', 'delivered' => $j->card->gate_pass_no ? 'Delivered' : 'Bill is ready'][$j->status] ?? $states[$j->status][2]) : $states[$j->status][2] }}</p>
            @if ($j->isOpen() && $j->status !== 'ready' && $j->promised_on)<p class="muted">Expected by {{ $j->promised_on->format('d M Y') }}</p>@endif
        </div>
        @if (session('msg'))<p class="card" role="status" style="font-weight:600">{{ session('msg') }}</p>@endif
        @if ($ask)
            <form method="post" action="{{ url('/job/'.$j->token) }}" class="card">
                @csrf
                <input type="hidden" name="approval" value="{{ $ask->id }}">
                <h2>Please check this estimate</h2>
                <ul>@foreach ($ask->lines as $l)<li><span>{{ $l['name'] }}@if (! empty($l['qty'])) <span class="muted">× {{ $l['qty'] }}</span>@endif</span><b>৳{{ number_format($l['amount'], 2) }}</b></li>@endforeach
                    <li><b>Total</b><b>৳{{ number_format($ask->total, 2) }}</b></li></ul>
                <p class="muted">Work starts after you approve. If something more is needed, we will ask you again.</p>
                <button name="answer" value="approve">Approve</button>
                <label for="note">If you do not agree, tell us why</label><input id="note" name="note" maxlength="500">
                <button name="answer" value="reject" style="background:#fff;color:#B3261E;border:1px solid #E5B9B5">Reject</button>
            </form>
        @endif
        @if ($bill && (($j->estimate && ! $ask) || ($j->status === 'ready' && $bill['total'] > 0) || $j->advance() > 0))
            <div class="card"><dl>
                @if ($j->status === 'ready' && $bill['total'] > 0)
                    <dt>Bill</dt><dd>৳{{ number_format($bill['total'], 2) }}</dd>
                @elseif ($j->estimate && ! $ask)
                    <dt>Estimated cost</dt><dd>৳{{ number_format($j->estimate, 2) }}</dd>
                @endif
                @if ($j->advance() > 0)<dt>Advance paid</dt><dd>৳{{ number_format($j->advance(), 2) }}</dd>@endif
                @if ($j->status === 'ready' && $bill['total'] > 0)<dt>To pay</dt><dd>৳{{ number_format(max(0, $bill['total'] - $j->advance()), 2) }}</dd>@endif
            </dl></div>
        @endif
        <div class="card">
            <h2>History</h2>
            <ul>@foreach ($j->events->whereNotNull('to_status')->filter(fn ($e) => $e->from_status !== $e->to_status) as $e)<li><span>{{ $states[$e->to_status][0] ?? $e->to_status }}</span><span class="muted">{{ $e->created_at->format('d M, g:i A') }}</span></li>@endforeach</ul>
        </div>
    @endif
    @if ($phone)<a class="btn" href="tel:{{ $phone }}">Call us: {{ $phone }}</a>@endif
</main>
</body>
</html>
