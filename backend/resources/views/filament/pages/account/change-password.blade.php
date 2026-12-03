<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6" style="max-width: 36rem">
        {{ $this->form }}

        {{-- নতুন পাসওয়ার্ডের শক্তি (শুধু ব্রাউজারে, কিছু পাঠায় না) --}}
        <div x-data="{ score: 0, label: '' }" x-init="
            const el = $root.closest('form').querySelector('input[data-strength]');
            el && el.addEventListener('input', () => {
                const v = el.value; let s = 0;
                if (v.length >= 8) s++;
                if (v.length >= 12) s++;
                if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++;
                if (/\d/.test(v)) s++;
                if (/[^A-Za-z0-9]/.test(v)) s++;
                score = v ? Math.min(4, s) : 0;
                label = v ? ['Too weak', 'Weak', 'Fair', 'Good', 'Strong'][score] : '';
            });
        " class="nr-pw-meter">
            <div class="bar"><i :style="`width: ${score * 25}%`" :class="'s' + score"></i></div>
            <span x-text="label"></span>
        </div>

        <x-filament::button type="submit" icon="heroicon-o-key">Change password</x-filament::button>
        <p class="text-sm text-gray-500">After changing, you will be signed out on all other devices. This device stays signed in.</p>
    </form>
</x-filament-panels::page>
