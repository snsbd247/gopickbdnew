{{-- অনলাইন স্টোর বন্ধ (শুধু POS — plan.md §১৪.গ): দোকানের পরিচয় পাতা। সব তথ্য সেটিং থেকে (White-label)। --}}
<!DOCTYPE html>
<html lang="{{ $bn ? 'bn' : 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $name }}</title>
    <link rel="icon" href="{{ $favicon }}">
    <style>
        :root { --brand: {{ $brand }}; --dark: {{ $dark }}; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px;
               font-family: system-ui, -apple-system, "Segoe UI", "Noto Sans Bengali", sans-serif; color: #2b2b2b;
               background: linear-gradient(160deg, color-mix(in srgb, var(--brand) 10%, #fff), #fff 60%); }
        .card { width: 100%; max-width: 520px; background: #fff; border-radius: 20px; padding: 36px 32px; text-align: center;
                box-shadow: 0 10px 40px rgba(0,0,0,.08); border: 1px solid color-mix(in srgb, var(--brand) 18%, #fff); }
        .logo { max-height: 72px; max-width: 240px; margin: 0 auto 16px; display: block; }
        h1 { margin: 0 0 6px; font-size: 26px; color: var(--dark); }
        .tag { margin: 0 0 18px; color: #666; }
        .about { margin: 0 0 22px; line-height: 1.6; color: #444; }
        .rows { text-align: left; display: grid; gap: 12px; margin: 0 0 24px; padding: 0; list-style: none; }
        .rows li { display: flex; gap: 12px; align-items: flex-start; }
        .rows b { min-width: 92px; color: var(--dark); font-weight: 600; }
        .rows a { color: var(--brand); text-decoration: none; }
        .btns { display: flex; flex-wrap: wrap; gap: 10px; justify-content: center; }
        .btn { display: inline-block; padding: 10px 18px; border-radius: 999px; background: var(--brand); color: #fff; text-decoration: none; font-weight: 600; font-size: 14px; }
        .btn.ghost { background: #fff; color: var(--brand); border: 1px solid var(--brand); }
        .note { margin-top: 22px; font-size: 13px; color: #888; }
    </style>
</head>
<body>
<main class="card">
    @if ($logo)<img class="logo" src="{{ $logo }}" alt="{{ $name }}">@endif
    <h1>{{ $name }}</h1>
    @if ($tagline)<p class="tag">{{ $tagline }}</p>@endif
    @if ($about)<p class="about">{{ $about }}</p>@endif

    <ul class="rows">
        @if ($address)<li><b>{{ $bn ? 'ঠিকানা' : 'Address' }}</b><span>{!! nl2br(e($address)) !!}</span></li>@endif
        @if ($phone)<li><b>{{ $bn ? 'ফোন' : 'Phone' }}</b><a href="tel:{{ $phone }}">{{ $phone }}</a></li>@endif
        @if ($email)<li><b>{{ $bn ? 'ইমেইল' : 'Email' }}</b><a href="mailto:{{ $email }}">{{ $email }}</a></li>@endif
        @if ($hours)<li><b>{{ $bn ? 'খোলার সময়' : 'Open' }}</b><span>{{ $hours }}</span></li>@endif
    </ul>

    <div class="btns">
        @if ($map)<a class="btn" href="{{ $map }}" target="_blank" rel="noopener">{{ $bn ? 'ম্যাপে দেখুন' : 'Find us on the map' }}</a>@endif
        @foreach ($social as $label => $url)
            <a class="btn ghost" href="{{ $url }}" target="_blank" rel="noopener">{{ $label }}</a>
        @endforeach
    </div>

    <p class="note">{{ $bn ? 'অনলাইন অর্ডার এখন বন্ধ — দোকানে এসে কিনুন।' : 'Online orders are not available right now — please visit our shop.' }}</p>
</main>
</body>
</html>
