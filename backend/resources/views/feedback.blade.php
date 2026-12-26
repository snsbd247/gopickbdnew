{{-- ডেলিভারির পর ফিডব্যাক (মডিউল feedback): /r/{token} — হালকা পাতা, JS ছাড়াও চলে --}}
@php($brand = \App\Services\Theme\ThemeColors::brand())
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Rate your order — {{ \App\Support\Brand::name() }}</title>
    <link rel="icon" href="{{ \App\Support\Brand::favicon() }}">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: color-mix(in srgb, {{ $brand }} 6%, #fff); color: #1F1720; font: 16px/1.5 system-ui, 'Segoe UI', Roboto, sans-serif; }
        main { max-width: 520px; margin: 0 auto; padding: 24px 16px 40px; }
        .logo { text-align: center; margin-bottom: 18px; } .logo img { max-height: 48px; max-width: 220px; object-fit: contain; }
        .card { background: #fff; border-radius: 14px; padding: 20px; margin-bottom: 14px; }
        h1 { font-size: 1.35rem; margin: 0 0 4px; } p { margin: 0 0 10px; } .muted { color: #6B5E66; font-size: .92rem; }
        fieldset { border: 0; margin: 0; padding: 0; } legend { font-weight: 600; padding: 0; margin-bottom: 4px; }
        .stars { display: inline-flex; flex-direction: row-reverse; justify-content: flex-end; }
        .stars input { position: absolute; opacity: 0; width: 1px; height: 1px; }
        .stars label { font-size: 2.4rem; line-height: 1; padding: 4px 5px; color: #D9CFD4; cursor: pointer; }
        .stars.sm label { font-size: 1.7rem; padding: 6px 5px; }
        .stars label:hover, .stars label:hover ~ label, .stars input:checked ~ label { color: #F5A524; }
        .stars input:focus-visible + label { outline: 3px solid {{ $brand }}; border-radius: 6px; }
        textarea { width: 100%; border: 1px solid #D6CDD2; border-radius: 10px; padding: 10px 12px; font: inherit; margin-top: 8px; }
        textarea:focus { outline: 2px solid {{ $brand }}; border-color: transparent; }
        button { width: 100%; min-height: 48px; border: 0; border-radius: 10px; background: {{ $brand }}; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        .err { color: #B3261E; font-weight: 600; } .p { border-top: 1px solid #EFE7EB; padding-top: 14px; margin-top: 14px; }
    </style>
</head>
<body>
<main>
    <div class="logo">@if ($logo = \App\Support\Brand::logo())<img src="{{ $logo }}" alt="{{ \App\Support\Brand::name() }}">@else<strong>{{ \App\Support\Brand::name() }}</strong>@endif</div>
    @if ($f->answered_at)
        <div class="card" style="text-align:center">
            <h1>Thank you!</h1>
            <p>{{ $f->rating <= 2 ? 'We are sorry it was not good. We will contact you soon.' : 'Your answer helps us do better.' }}</p>
            <p class="muted">You gave {{ $f->rating }} out of 5 stars.</p>
        </div>
    @else
        <form method="post" action="{{ url('/r/'.$f->token) }}">
            @csrf
            <div class="card">
                <h1>How was your order?</h1>
                <p class="muted">Order {{ $f->order->order_no }}</p>
                @error('rating')<p class="err">{{ $message }}</p>@enderror
                <fieldset><legend>Your rating</legend>
                    <div class="stars">@foreach ([5, 4, 3, 2, 1] as $n)<input type="radio" name="rating" id="s{{ $n }}" value="{{ $n }}" @checked((int) old('rating') === $n) required><label for="s{{ $n }}" aria-label="{{ $n }} stars">★</label>@endforeach</div>
                </fieldset>
                <textarea name="comment" rows="3" maxlength="2000" aria-label="Comment" placeholder="Tell us more (optional)">{{ old('comment') }}</textarea>
            </div>
            @if ($items->isNotEmpty())
                <div class="card">
                    <h1 style="font-size:1.1rem">Rate the products <span class="muted">(optional)</span></h1>
                    @foreach ($items as $i)
                        <div class="p"><fieldset><legend>{{ $i->product_name }}</legend>
                            <div class="stars sm">@foreach ([5, 4, 3, 2, 1] as $n)<input type="radio" name="p[{{ $i->product_id }}][rating]" id="p{{ $i->product_id }}s{{ $n }}" value="{{ $n }}"><label for="p{{ $i->product_id }}s{{ $n }}" aria-label="{{ $n }} stars">★</label>@endforeach</div>
                            <textarea name="p[{{ $i->product_id }}][comment]" rows="2" maxlength="1000" aria-label="Review of {{ $i->product_name }}" placeholder="Your review"></textarea>
                        </fieldset></div>
                    @endforeach
                </div>
            @endif
            <button>Send</button>
        </form>
    @endif
</main>
</body>
</html>
