<x-public-page title="Book an appointment" index>
    <div class="card">
        <h1>Book an appointment</h1>
        @if ($text)<p class="muted" style="white-space:pre-line">{{ $text }}</p>@endif
        @if ($errors->any())<p class="err" role="alert">{{ $errors->first() }}</p>@endif
        @if ($services->isEmpty())
            <p>Online booking is not open right now.</p>
        @else
            <h2 style="margin-top:14px">1. What do you need?</h2>
            <div class="pick">
                @foreach ($services as $x)
                    <a href="{{ url('/book?s='.$x->id) }}" @class(['on' => $s?->id === $x->id]) @if ($s?->id === $x->id) aria-current="true" @endif>
                        <span><b>{{ $x->name }}</b><span class="muted">{{ $x->description }}</span></span>
                        <span style="text-align:right;white-space:nowrap">@if ($x->price !== null)<b>৳{{ number_format($x->price) }}</b>@endif<span class="muted">{{ $x->minutes }} min</span></span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
    @if ($s)
        <div class="card" id="day">
            <h2>2. Which day?</h2>
            @if ($days->isEmpty())
                <p>No free time in the next days. Please call us.</p>
            @else
                <div class="chips">@foreach ($days as $d)<a href="{{ url('/book?s='.$s->id.'&d='.$d->toDateString()) }}#time" @class(['on' => $day?->eq($d)])>{{ $d->isToday() ? 'Today' : $d->format('D') }}<br><b>{{ $d->format('j M') }}</b></a>@endforeach</div>
            @endif
        </div>
    @endif
    @if ($times)
        <form method="post" action="{{ url('/book') }}" class="card" id="time">
            @csrf
            <input type="hidden" name="service_id" value="{{ $s->id }}"><input type="hidden" name="date" value="{{ $day->toDateString() }}">
            <h2>3. What time?</h2>
            <div class="chips" role="radiogroup" aria-label="Time">@foreach ($times as $t)<label><input type="radio" name="time" value="{{ $t }}" required @checked(old('time') === $t)><span>{{ date('g:i A', strtotime($t)) }}</span></label>@endforeach</div>
            <h2 style="margin-top:20px">4. Your details</h2>
            <label class="f" for="name">Name</label><input id="name" name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name">
            <label class="f" for="phone">Mobile number</label><input id="phone" name="phone" type="tel" value="{{ old('phone') }}" placeholder="01XXXXXXXXX" required maxlength="20" autocomplete="tel">
            @if ($garage)<label class="f" for="plate">Number plate</label><input id="plate" name="plate" value="{{ old('plate') }}" maxlength="40" placeholder="Dhaka Metro Ga 12-3456">@endif
            <label class="f" for="note">Anything we should know? <span class="muted">(optional)</span></label><textarea id="note" name="note" rows="2" maxlength="500">{{ old('note') }}</textarea>
            <button>Book</button>
        </form>
    @endif
</x-public-page>
