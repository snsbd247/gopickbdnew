<x-public-page title="Check your number">
    <form method="post" action="{{ url('/book/verify') }}" class="card">
        @csrf
        <h1>Check your number</h1>
        <p class="muted">We sent a 6-digit code by SMS to {{ $phone }}.</p>
        @if ($errors->any())<p class="err" role="alert">{{ $errors->first() }}</p>@endif
        <label class="f" for="code">Code</label><input id="code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code" autofocus>
        <button>Finish booking</button>
        <p style="text-align:center;margin-top:12px"><a href="{{ url('/book') }}">Start again</a></p>
    </form>
</x-public-page>
