@php($secret = $this->secret())
<x-filament-panels::page>
<div style="max-width: 40rem" class="nr-tfa">
    @if ($codes)
        <div class="nr-card">
            <h3>Save your recovery codes</h3>
            <p>If you lose your phone, each code lets you sign in <b>once</b>. Write them down or print them now — they are not shown again.</p>
            <div class="codes">@foreach ($codes as $c)<code>{{ $c }}</code>@endforeach</div>
            <div class="row">
                <button type="button" class="nr-ol-btn" x-data x-on:click="navigator.clipboard.writeText(@js(implode("\n", $codes))); $el.innerText = 'Copied'"><x-filament::icon icon="heroicon-o-clipboard" />Copy</button>
                <button type="button" class="nr-ol-btn solid" wire:click="$set('codes', [])">I saved them</button>
            </div>
        </div>
    @elseif ($secret)
        <div class="nr-card">
            <h3>Scan with your authenticator app</h3>
            <ol>
                <li>Install <b>Google Authenticator</b>, <b>Microsoft Authenticator</b> or <b>Authy</b> on your phone (free).</li>
                <li>In the app choose “Add” → “Scan a QR code”.</li>
                <li>Type the 6-digit code from the app below.</li>
            </ol>
            <div class="qr">{!! $secret['qr'] !!}</div>
            <p>Cannot scan? Type this key in the app: <code>{{ $secret['key'] }}</code></p>
            <form wire:submit="confirm">
                <label for="tfa-code">6-digit code</label>
                <input id="tfa-code" type="text" wire:model="code" class="nr-wc-input" inputmode="numeric" autocomplete="one-time-code" maxlength="10" placeholder="000000" required>
                @error('code')<p class="err">{{ $message }}</p>@enderror
                <button type="submit" class="nr-ol-btn solid"><x-filament::icon icon="heroicon-o-shield-check" />Turn on</button>
            </form>
        </div>
    @else
        <div class="nr-card">
            <h3>{{ $this->on() ? '2-step login is on' : 'Protect your account with a second step' }}
                <span class="nr-pill {{ $this->on() ? 'st-delivered' : 'nr-pill-gray' }}">{{ $this->on() ? 'On' : 'Off' }}</span></h3>
            <p>After the password, you also type a 6-digit code from an app on your phone. Someone who learns your password still cannot get in. It is free and needs no SMS.</p>
            @if ($this->required())<p><b>{{ $this->on() ? 'Your role must use 2-step login, so it cannot be turned off.' : 'Your role must use 2-step login. Please turn it on to continue.' }}</b></p>@endif
            <label for="tfa-pw">Your current password</label>
            <input id="tfa-pw" type="password" wire:model="password" class="nr-wc-input" autocomplete="current-password">
            @error('password')<p class="err">{{ $message }}</p>@enderror
            <div class="row">
                @if ($this->on())
                    <button type="button" class="nr-ol-btn" wire:click="renew"><x-filament::icon icon="heroicon-o-arrow-path" />New recovery codes</button>
                    @unless ($this->required())<button type="button" class="nr-ol-btn" wire:click="disable" wire:confirm="Turn off 2-step login?"><x-filament::icon icon="heroicon-o-x-circle" />Turn off</button>@endunless
                @else
                    <button type="button" class="nr-ol-btn solid" wire:click="start"><x-filament::icon icon="heroicon-o-shield-check" />Set up</button>
                @endif
            </div>
        </div>
    @endif
</div>
</x-filament-panels::page>
