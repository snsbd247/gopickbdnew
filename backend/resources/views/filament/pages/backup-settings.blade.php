@php
    $b = $this->off();
    $files = $this->files();
    $last = $files[0]['at'] ?? null;
    $drive = $b->lastDone();
    $acc = app(\App\Services\Settings\SettingsRepository::class)->get(\App\Services\Backup\OffsiteBackup::ACCOUNT);
@endphp
<x-filament-panels::page>
    <div class="nr-stats nr-stats-3">
        <div class="nr-stat nr-tone-{{ $last && $last->gt(now()->subHours(26)) ? 'green' : 'red' }}"><div class="nr-stat-body"><div class="nr-stat-label">Last backup on the server</div><div class="nr-stat-value" style="font-size:1.15rem">{{ $last ? $last->format('d M, h:i A') : 'None yet' }}</div></div></div>
        <div class="nr-stat nr-tone-{{ $b->ready() ? 'green' : 'amber' }}"><div class="nr-stat-body"><div class="nr-stat-label">Google Drive</div><div class="nr-stat-value" style="font-size:1.15rem">{{ $b->ready() ? ($acc ?: 'Connected') : ($b->connected() ? 'Set the password' : 'Not connected') }}</div></div></div>
        <div class="nr-stat nr-tone-{{ $drive && $drive->done_at->gt(now()->subHours(48)) ? 'green' : ($b->ready() ? 'red' : 'amber') }}"><div class="nr-stat-body"><div class="nr-stat-label">Last copy in Google Drive</div><div class="nr-stat-value" style="font-size:1.15rem">{{ $drive ? $drive->done_at->format('d M, h:i A') : 'None yet' }}</div></div></div>
    </div>

    @unless ($b->ready())
        <div class="nr-card"><p>A backup is made on the server every night at 3 AM. If the server itself is lost, those copies are lost too. Connect Google Drive below to keep a locked copy outside the server.</p></div>
    @endunless

    <div class="nr-card" style="overflow-x:auto">
        <table class="nr-table" style="width:100%">
            <thead><tr><th>Made</th><th>What</th><th class="r">Size</th><th>Google Drive</th></tr></thead>
            <tbody>
            @forelse ($files as $f)
                <tr><td>{{ $f['at']->format('d M Y, h:i A') }}</td><td>{{ $f['name'] }}</td><td class="r">{{ $f['size'] }}</td>
                    <td>@php($u = $f['up'])
                        @if (! $u)<span class="nr-pill nr-pill-gray">Only on the server</span>
                        @elseif ($u->status === 'done')<span class="nr-pill st-delivered">Sent</span>
                        @elseif ($u->status === 'failed')<span class="nr-pill st-cancelled">Failed</span> <small>{{ $u->error }}</small>
                        @else<span class="nr-pill st-pending">{{ $u->size ? 'Sending '.(int) round($u->sent * 100 / max(1, $u->size)).'%' : 'Waiting' }}</span> <small>{{ $u->error }}</small>@endif</td></tr>
            @empty
                <tr><td colspan="4" class="nr-empty">No backups yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <x-filament::button type="submit">Save</x-filament::button>
    </form>

    <div class="nr-card"><p><b>To open a copy:</b> download the file from Google Drive, open it with 7-Zip (free) and type the backup password. Your developer can restore the shop from it.</p></div>
</x-filament-panels::page>
