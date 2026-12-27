{{-- কাস্টমারের ছোট পাতার খোলস (বুকিং, আবেদন...): দোকানের লোগো আর রং; JS লাগে না --}}
@props(['title', 'wide' => false, 'index' => false])
@php($brand = \App\Services\Theme\ThemeColors::brand())
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @unless ($index)<meta name="robots" content="noindex, nofollow">@endunless
    <title>{{ $title }} — {{ \App\Support\Brand::name() }}</title>
    <link rel="icon" href="{{ \App\Support\Brand::favicon() }}">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: color-mix(in srgb, {{ $brand }} 6%, #fff); color: #1F1720; font: 16px/1.5 system-ui, 'Segoe UI', Roboto, sans-serif; }
        main { max-width: {{ $wide ? 720 : 520 }}px; margin: 0 auto; padding: 24px 16px 40px; }
        .logo { text-align: center; margin-bottom: 18px; } .logo img { max-height: 48px; max-width: 220px; object-fit: contain; }
        .card { background: #fff; border-radius: 14px; padding: 20px; margin-bottom: 14px; }
        h1 { font-size: 1.35rem; margin: 0 0 4px; } h2 { font-size: 1.05rem; margin: 0 0 10px; } p { margin: 0 0 8px; } .muted { color: #6B5E66; font-size: .92rem; }
        dl { display: grid; grid-template-columns: auto 1fr; gap: 6px 16px; margin: 0; } dt { color: #6B5E66; } dd { margin: 0; text-align: right; font-weight: 600; overflow-wrap: anywhere; }
        ul { list-style: none; margin: 0; padding: 0; } li { display: flex; justify-content: space-between; gap: 12px; padding: 7px 0; border-top: 1px solid #EFE7EB; } li:first-child { border: 0; }
        label.f { display: block; font-weight: 600; margin: 12px 0 4px; }
        input:not([type=radio]):not([type=checkbox]), textarea, select { width: 100%; min-height: 48px; border: 1px solid #D6CDD2; border-radius: 10px; padding: 8px 12px; font: inherit; background: #fff; } :is(input, textarea, select):focus { outline: 2px solid {{ $brand }}; border-color: transparent; }
        button, .btn { display: block; width: 100%; min-height: 48px; border: 0; border-radius: 10px; background: {{ $brand }}; color: #fff; font: inherit; font-weight: 700; cursor: pointer; margin-top: 16px; text-align: center; text-decoration: none; padding: 12px; }
        .plain { background: #fff; color: #B3261E; border: 1px solid #E5B9B5; }
        .err { color: #B3261E; font-weight: 600; }
        .pick { display: grid; gap: 10px; } .pick a { display: flex; justify-content: space-between; gap: 12px; border: 1px solid #E3D9DE; border-radius: 12px; padding: 12px 14px; color: inherit; text-decoration: none; } .pick a:hover, .pick a.on { border-color: {{ $brand }}; background: color-mix(in srgb, {{ $brand }} 7%, #fff); } .pick b { display: block; }
        .chips { display: grid; grid-template-columns: repeat(auto-fill, minmax(92px, 1fr)); gap: 8px; } .chips a, .chips span { display: block; text-align: center; border: 1px solid #E3D9DE; border-radius: 10px; padding: 10px 6px; color: inherit; text-decoration: none; min-height: 44px; } .chips a.on, .chips input:checked + span { background: {{ $brand }}; border-color: {{ $brand }}; color: #fff; font-weight: 700; } .chips input { position: absolute; opacity: 0; } .chips input:focus-visible + span { outline: 2px solid #1F1720; outline-offset: 2px; } .chips label { position: relative; cursor: pointer; }
        .state { font-size: 1.2rem; font-weight: 700; color: {{ $brand }}; margin: 8px 0; }
    </style>
</head>
<body>
<main>
    <div class="logo">@if ($logo = \App\Support\Brand::logo())<img src="{{ $logo }}" alt="{{ \App\Support\Brand::name() }}">@else<strong>{{ \App\Support\Brand::name() }}</strong>@endif</div>
    @if (session('msg'))<p class="card" role="status" style="font-weight:600">{{ session('msg') }}</p>@endif
    {{ $slot }}
    @if ($phone = app(\App\Services\Settings\SettingsRepository::class)->get('general.phone'))<p class="muted" style="text-align:center">Need help? Call <a href="tel:{{ $phone }}">{{ $phone }}</a></p>@endif
</main>
</body>
</html>
