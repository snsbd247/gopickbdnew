@php
    use App\Filament\Support\Ui;
    $rows = app(\App\Services\Budget\Budgets::class)->rows($this->at());
    $with = $rows->where('limit', '>', 0);
    $can = \App\Support\Permissions::can('budgets', 'edit');
    [$limit, $spent] = [$with->sum('limit'), $with->sum('spent')];
@endphp
<x-filament-panels::page>
    <div class="nr-card" style="display:flex;flex-wrap:wrap;gap:.6rem;align-items:center">
        <button type="button" class="nr-chip" wire:click="step(-1)" aria-label="Month before">‹</button>
        <label><span class="sr-only">Month</span><input type="month" wire:model.live="month" class="nr-select"></label>
        <button type="button" class="nr-chip" wire:click="step(1)" aria-label="Month after">›</button>
        @if ($can)<span style="margin-left:auto;display:flex;gap:.5rem;flex-wrap:wrap"><x-filament::button color="gray" wire:click="copyLast">Copy last month</x-filament::button><x-filament::button wire:click="save">Save</x-filament::button></span>@endif
    </div>
    <div class="nr-rd-stats">
        <div class="nr-card"><span>Budget</span><b>{{ Ui::money($limit) }}</b></div>
        <div class="nr-card"><span>Spent of it</span><b>{{ Ui::money($spent) }}</b></div>
        <div class="nr-card"><span>Left</span><b>{{ Ui::money($limit - $spent) }}</b></div>
        <div class="nr-card"><span>Spent without a limit</span><b>{{ Ui::money($rows->where('limit', '<=', 0)->sum('spent')) }}</b></div>
    </div>
    <form class="nr-card" wire:submit="save" style="min-width:0">
        <table class="nr-table nr-cm-table" style="width:100%">
            <thead><tr><th>Expense</th><th class="r">Limit</th><th class="r">Spent</th><th class="r">Left</th><th style="min-width:9rem">Used</th></tr></thead>
            <tbody>
            @foreach ($rows as $r)
                <tr wire:key="a{{ $r['account']->id }}">
                    <td><b>{{ $r['account']->name }}</b></td>
                    <td class="r" data-l="Limit">@if ($can)<input type="number" min="0" step="any" inputmode="decimal" class="nr-select" style="width:8.5rem;text-align:right" wire:model="limits.{{ $r['account']->id }}" placeholder="No limit" aria-label="Limit for {{ $r['account']->name }}">@else<span>{{ $r['limit'] > 0 ? Ui::money($r['limit']) : '—' }}</span>@endif</td>
                    <td class="r" data-l="Spent"><span>{{ $r['spent'] != 0 ? Ui::money($r['spent']) : '—' }}</span></td>
                    <td class="r" data-l="Left"><span @style(['color:#B3261E;font-weight:700' => $r['limit'] > 0 && $r['left'] < 0])>{{ $r['limit'] > 0 ? Ui::money($r['left']) : '—' }}</span></td>
                    <td data-l="Used"><span>{!! Ui::bar($r['pct'])->toHtml() !!}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="nr-empty" style="margin-top:10px">Spent comes from the books, all branches together. You are told once at 80% and once at 100%. Cost of goods is not here.</p>
    </form>
</x-filament-panels::page>
