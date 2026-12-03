<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <div class="flex gap-3">
            <x-filament::button type="submit">Save profile</x-filament::button>
            <x-filament::button tag="a" color="gray" :href="$this->passwordUrl()" icon="heroicon-o-key">Change password</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
