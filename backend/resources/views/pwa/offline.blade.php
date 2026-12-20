<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $name }} — Offline</title>
<style>
  body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: #f7f7f8; color: #1f2937; text-align: center; padding: 24px; box-sizing: border-box; }
  .box { max-width: 360px; }
  img { width: 72px; height: 72px; object-fit: contain; border-radius: 50%; background: #fff; }
  h1 { font-size: 20px; margin: 16px 0 8px; }
  p { font-size: 15px; color: #6b7280; margin: 0 0 4px; line-height: 1.5; }
  button { margin-top: 20px; border: 0; border-radius: 10px; padding: 12px 24px; font-size: 15px; font-weight: 600; color: #fff; background: {{ $brand }}; cursor: pointer; }
</style>
</head>
<body>
<div class="box">
  <img src="/pwa-icon-192.png" alt="{{ $name }}">
  <h1>You are offline</h1>
  <p>Please check your internet connection and try again.</p>
  <p>আপনার ইন্টারনেট সংযোগ নেই। সংযোগ দেখে আবার চেষ্টা করুন।</p>
  <button type="button" onclick="location.reload()">Try again / আবার চেষ্টা</button>
</div>
</body>
</html>
