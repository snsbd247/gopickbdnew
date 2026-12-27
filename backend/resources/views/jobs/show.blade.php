<x-public-page :title="$job->title" index>
    <div class="card">
        <p><a href="{{ url('/jobs') }}" style="color:inherit">‹ All jobs</a></p>
        <h1>{{ $job->title }}</h1>
        <dl style="margin:12px 0">
            <dt>Type</dt><dd>{{ \App\Models\Employee::TYPES[$job->employment_type] ?? $job->employment_type }}</dd>
            @if ($job->place)<dt>Place</dt><dd>{{ $job->place }}</dd>@endif
            @if ($job->salary)<dt>Salary</dt><dd>{{ $job->salary }}</dd>@endif
            <dt>People needed</dt><dd>{{ $job->vacancies }}</dd>
            @if ($job->closes_on)<dt>Last day to apply</dt><dd>{{ $job->closes_on->format('j M Y') }}</dd>@endif
        </dl>
        <p style="white-space:pre-line;overflow-wrap:anywhere">{{ $job->description }}</p>
    </div>
    @if ($done)
        <div class="card" role="status"><p class="state">We got your application</p><p>We will call you if you are chosen for an interview.</p></div>
    @else
        <form method="post" action="{{ $job->url() }}" enctype="multipart/form-data" class="card" id="apply">
            @csrf
            <h2>Apply</h2>
            @if ($errors->any())<p class="err" role="alert">{{ $errors->first() }}</p>@endif
            <label class="f" for="name">Name</label><input id="name" name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name">
            <label class="f" for="phone">Mobile number</label><input id="phone" name="phone" type="tel" value="{{ old('phone') }}" placeholder="01XXXXXXXXX" required maxlength="20" autocomplete="tel">
            <label class="f" for="email">Email <span class="muted">(optional)</span></label><input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="191" autocomplete="email">
            <label class="f" for="address">Address <span class="muted">(optional)</span></label><input id="address" name="address" value="{{ old('address') }}" maxlength="300">
            <label class="f" for="experience">Experience <span class="muted">(optional)</span></label><input id="experience" name="experience" value="{{ old('experience') }}" maxlength="100" placeholder="2 years in a shop">
            <label class="f" for="expected_salary">Salary you want <span class="muted">(optional)</span></label><input id="expected_salary" name="expected_salary" type="number" inputmode="numeric" min="0" value="{{ old('expected_salary') }}">
            <label class="f" for="about">About you <span class="muted">(optional)</span></label><textarea id="about" name="about" rows="4" maxlength="3000">{{ old('about') }}</textarea>
            <label class="f" for="cv">CV <span class="muted">(PDF, Word or picture, up to 5 MB)</span></label><input id="cv" name="cv" type="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
            <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
            <button>Send application</button>
        </form>
    @endif
</x-public-page>
