@php
    use App\Services\Theme\ThemeColors;
    $c = $this->current();
    $warn = ThemeColors::warnings($c);
    $line = ThemeColors::mix($c['brand'], '#ffffff', 0.13);
    $onDark = ThemeColors::mix($c['brand_dark'], '#ffffff', 0.09);
@endphp
<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        @if ($warn)
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                @foreach ($warn as $w)
                    <p>⚠ {{ $w }}</p>
                @endforeach
            </div>
        @endif

        {{-- লাইভ প্রিভিউ (সেভ করার আগেই) --}}
        <div class="nr-card" style="padding: 0; overflow: hidden">
            <div class="nr-card-head" style="padding: 12px 16px; margin: 0"><h3>Preview</h3></div>
            <div style="background: {{ $c['brand'] }}; color: #fff; padding: 8px 16px; font-size: 13px; display: flex; justify-content: space-between">
                <span>Home delivery all over Bangladesh</span><span>English | বাংলা</span>
            </div>
            <div style="display: flex; flex-wrap: wrap; gap: 20px; padding: 20px; background: {{ $c['tint'] }}">
                <div style="width: 220px; background: #fff; border: 1px solid {{ $line }}; border-radius: 12px; overflow: hidden">
                    <div style="height: 110px; background: linear-gradient(135deg, {{ $c['hero'] }}, {{ $c['brand'] }}); position: relative">
                        <span style="position: absolute; top: 8px; left: 8px; background: {{ $c['sale'] }}; color: #fff; font-size: 12px; font-weight: 700; padding: 2px 8px; border-radius: 999px">-12%</span>
                    </div>
                    <div style="padding: 12px; color: {{ $c['ink'] }}">
                        <div style="font-weight: 600">Floral Gift Box 75g</div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 8px">
                            <span style="color: {{ $c['brand'] }}; font-weight: 800">৳1,030</span>
                            <span style="background: {{ $c['brand_dark'] }}; color: #fff; border-radius: 8px; padding: 6px 10px">🛒</span>
                        </div>
                        <div style="color: {{ $c['star'] }}; font-size: 13px; margin-top: 4px">★ 4.5</div>
                    </div>
                </div>
                <div style="display: flex; flex-direction: column; gap: 10px; justify-content: center">
                    <span style="background: {{ $c['brand'] }}; color: #fff; border-radius: 999px; padding: 10px 24px; font-weight: 600; text-align: center">Buy Now</span>
                    <span style="background: #fff; color: {{ $c['brand'] }}; border: 1.5px solid {{ $c['brand'] }}; border-radius: 999px; padding: 9px 24px; font-weight: 600; text-align: center">Add to Cart</span>
                    <span style="background: {{ $c['whatsapp'] }}; color: #fff; border-radius: 999px; padding: 10px 24px; font-weight: 600; text-align: center">WhatsApp</span>
                </div>
                <div style="flex: 1 1 200px; align-self: flex-start; background: {{ $c['brand_dark'] }}; color: {{ $onDark }}; border-radius: 12px; padding: 16px; font-size: 14px">
                    <b style="color: #fff">Footer</b><br>About us · Contact · Return policy
                </div>
            </div>
        </div>

        <div>
            <x-filament::button type="submit">Save colours</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
