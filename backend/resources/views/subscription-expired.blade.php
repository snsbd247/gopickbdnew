<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $name }} — Subscription expired</title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px;
         font-family: system-ui, -apple-system, "Segoe UI", "Noto Sans Bengali", sans-serif; background: #f6f5f8; color: #1f2937; }
  .card { width: 100%; max-width: 460px; background: #fff; border-radius: 18px; box-shadow: 0 10px 40px rgba(17, 24, 39, .08); padding: 32px 28px; text-align: center; }
  .logo { height: 56px; max-width: 180px; object-fit: contain; }
  .initial { width: 56px; height: 56px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; color: #fff; font-size: 24px; font-weight: 700; background: {{ $brand }}; }
  .shop { font-weight: 600; margin: 10px 0 0; color: #374151; }
  .icon { width: 64px; height: 64px; margin: 22px auto 6px; border-radius: 50%; background: #fdecec; color: #dc2626; display: flex; align-items: center; justify-content: center; }
  h1 { font-size: 22px; margin: 10px 0 6px; }
  .bn { font-size: 18px; margin: 0 0 14px; color: #b91c1c; font-weight: 600; }
  p { margin: 0 0 6px; line-height: 1.55; color: #4b5563; font-size: 15px; }
  .date { display: inline-block; margin: 10px 0 4px; padding: 6px 14px; border-radius: 999px; background: #fef2f2; color: #b91c1c; font-weight: 600; font-size: 14px; }
  .pay { margin: 20px 0 0; text-align: left; border: 1px solid #ece9f1; border-radius: 14px; padding: 16px 18px; background: #fbfaff; }
  .pay h2 { font-size: 15px; margin: 0 0 10px; }
  .row { display: flex; justify-content: space-between; gap: 12px; padding: 6px 0; border-top: 1px dashed #e5e7eb; font-size: 14px; }
  .row:first-of-type { border-top: 0; }
  .row span { color: #6b7280; }
  .row b { text-align: right; white-space: pre-line; }
  .row a { color: {{ $brand }}; text-decoration: none; }
  .note { margin-top: 8px; font-size: 13px; color: #6b7280; white-space: pre-line; }
  form { margin: 22px 0 0; }
  button { border: 0; border-radius: 10px; padding: 12px 26px; font-size: 15px; font-weight: 600; color: #fff; background: {{ $brand }}; cursor: pointer; }
  .foot { margin-top: 18px; font-size: 12px; color: #9ca3af; }
</style>
</head>
<body>
<main class="card">
  @if ($logo)
    <img class="logo" src="{{ $logo }}" alt="{{ $name }}">
  @else
    <span class="initial">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
  @endif
  <p class="shop">{{ $name }}</p>

  <div class="icon" aria-hidden="true">
    <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
  </div>
  <h1>Your subscription has expired</h1>
  <p class="bn">সাবস্ক্রিপশনের মেয়াদ শেষ হয়ে গেছে</p>
  @if ($expired)
    <span class="date">Expired on {{ $expired->format('d M Y') }}</span>
  @endif
  <p style="margin-top:12px">Please pay the subscription fee to keep using the software. Everything starts working again as soon as it is renewed — no data is lost.</p>
  <p>সফটওয়্যার চালু রাখতে পেমেন্ট করুন। পেমেন্টের পর মেয়াদ বাড়ানো হলেই আবার সব চালু হবে, কোনো ডেটা মুছবে না।</p>

  @if (array_filter($pay))
    <section class="pay">
      <h2>How to pay / পেমেন্ট করবেন যেভাবে</h2>
      @if ($pay['amount'])<div class="row"><span>Amount / পরিমাণ</span><b>{{ $pay['amount'] }}</b></div>@endif
      @if ($pay['pay_to'])<div class="row"><span>Pay to / পাঠাবেন</span><b>{{ $pay['pay_to'] }}</b></div>@endif
      @if ($pay['phone'])<div class="row"><span>Contact / যোগাযোগ</span><b><a href="tel:{{ preg_replace('/[^0-9+]/', '', $pay['phone']) }}">{{ $pay['phone'] }}</a></b></div>@endif
      @if ($pay['note'])<div class="note">{{ $pay['note'] }}</div>@endif
    </section>
  @endif

  <form method="POST" action="{{ route('subscription.logout') }}">
    @csrf
    <button type="submit">Sign out / লগআউট</button>
  </form>
  <p class="foot">Smart POS 365</p>
</main>
</body>
</html>
