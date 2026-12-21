{{-- New sale (মডিউল store_sales): কাস্টমারের ফোন আগে → নাম/ঠিকানা/ইমেইল নিজে থেকে; পণ্য; পেমেন্ট; সেভ = ইনভয়েস --}}
<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit" icon="heroicon-o-check" wire:loading.attr="disabled">Save invoice</x-filament::button>
            <x-filament::button type="button" color="gray" icon="heroicon-o-document-text" wire:click="saveAndPrint" wire:loading.attr="disabled">Save &amp; print A4</x-filament::button>
            <x-filament::button type="button" color="gray" icon="heroicon-o-printer" wire:click="saveAndReceipt" wire:loading.attr="disabled">Save &amp; print receipt</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
