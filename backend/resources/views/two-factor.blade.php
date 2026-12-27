<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $name }} — 2-step login</title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; font-family: Inter, system-ui, -apple-system, "Segoe UI", sans-serif; background: #f6f5f8; color: #1f2937; }
  .card { width: 100%; max-width: 420px; background: #fff; border-radius: 18px; box-shadow: 0 10px 40px rgba(17, 24, 39, .08); padding: 32px 28px; text-align: center; }
  .logo { height: 52px; max-width: 200px; object-fit: contain; }
  .shop { font-weight: 700; font-size: 20px; }
  h1 { font-size: 21px; margin: 18px 0 6px; }
  p { margin: 0 0 16px; line-height: 1.5; color: #4b5563; font-size: 15px; }
  input[type=text] { width: 100%; height: 58px; font-size: 26px; letter-spacing: .25em; text-align: center; border: 1px solid #d6d1dc; border-radius: 12px; }
  input[type=text]:focus { outline: 3px solid {{ $brand }}33; border-color: {{ $brand }}; }
  label { display: flex; gap: 9px; align-items: center; justify-content: center; margin: 14px 0; font-size: 14.5px; color: #374151; min-height: 30px; }
  label input { width: 18px; height: 18px; }
  .btn { width: 100%; height: 50px; border: 0; border-radius: 12px; font-size: 16px; font-weight: 700; color: #fff; background: {{ $brand }}; cursor: pointer; }
  .err { color: #b91c1c; font-size: 14px; margin: 10px 0 0; }
  .out { border: 0; background: none; color: #6b7280; font-size: 14px; text-decoration: underline; cursor: pointer; padding: 12px; margin-top: 8px; }
  small { display: block; margin-top: 14px; color: #6b7280; font-size: 13px; line-height: 1.5; }
</style>
</head>
<body>
<main class="card">
  @if ($logo)<img class="logo" src="{{ $logo }}" alt="{{ $name }}">@else<div class="shop">{{ $name }}</div>@endif
  <h1>Enter your login code</h1>
  <p>Hello {{ $user->name }}. Open the authenticator app on your phone and type the 6-digit code.</p>
  <form method="post" action="{{ route('two-factor.verify') }}">
    @csrf
    <input type="text" name="code" aria-label="Login code" autocomplete="one-time-code" inputmode="text" autofocus required maxlength="20" placeholder="000000">
    @error('code')<p class="err" role="alert">{{ $message }}</p>@enderror
    <label><input type="checkbox" name="trust" value="1"> Don't ask again on this device for {{ $days }} days</label>
    <button class="btn">Continue</button>
  </form>
  <small>Lost your phone? Type one of your recovery codes instead, or ask the Super Admin to reset your 2-step login.</small>
  <form method="post" action="{{ route('subscription.logout') }}">@csrf<button class="out">Sign out</button></form>
</main>
</body>
</html>
