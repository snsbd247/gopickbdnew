@php
    use App\Filament\Support\Ui;
    use App\Sync\Node;
@endphp
<x-filament-panels::page>
    @if (Node::isLocal())
        @php($s = $this->localStatus())
        <div class="nr-card">
            <div class="nr-card-head"><h3>This computer</h3>
                {!! Ui::pill($s['online'] ? 'Online' : 'Offline', $s['online'] ? 'green' : 'amber')->toHtml() !!}
            </div>
            <table class="nr-table" style="width: 100%">
                <tbody>
                    <tr><td>Branch</td><td><b>{{ $s['branch'] }}</b></td></tr>
                    <tr><td>Main site</td><td>{{ $s['cloud'] }}</td></tr>
                    <tr><td>Last successful sync</td><td>{{ $s['last_ok'] ? \Illuminate\Support\Carbon::parse($s['last_ok'])->diffForHumans() : 'never' }}</td></tr>
                    <tr><td>Waiting to send</td><td>{{ $s['pending'] }}</td></tr>
                    @if ($s['error'])
                        <tr><td>Last problem</td><td style="color:#b45309">{{ $s['error'] }}</td></tr>
                    @endif
                </tbody>
            </table>
            <p class="nr-muted" style="margin-top:.75rem">Sales, expenses, stock and attendance of this branch are made here and work without internet. Products, prices, staff and settings are changed on the main site — they arrive here automatically.</p>
        </div>
    @else
        @if ($newCode)
            <div class="nr-card" style="border:2px dashed #16a34a">
                <div class="nr-card-head"><h3>Pairing code</h3></div>
                <p style="font-size:1.6rem;font-weight:700;letter-spacing:.15em;font-family:monospace">{{ $newCode }}</p>
                <p class="nr-muted">On the branch computer run (valid 30 minutes, shown once):<br>
                    <code>php artisan sync:pair {{ rtrim(config('app.url'), '/') }} {{ $newCode }}</code></p>
            </div>
        @endif
        <div class="nr-card">
            <div class="nr-card-head"><h3>Branch computers</h3></div>
            <table class="nr-table" style="width: 100%">
                <thead><tr><th>Computer</th><th>Branch</th><th>Status</th><th>Last seen</th><th class="r">Waiting</th><th>Version</th><th></th></tr></thead>
                <tbody>
                    @forelse ($this->devices() as $d)
                        <tr>
                            <td>{{ $d->name }}</td>
                            <td>{{ $d->branch?->name }} {!! Ui::pill($d->branch?->code ?? '', 'gray')->toHtml() !!}</td>
                            <td>{!! ! $d->is_active ? Ui::pill('Revoked', 'gray')->toHtml() : (! $d->paired_at ? Ui::pill('Waiting for pairing', 'amber')->toHtml() : ($d->online() ? Ui::pill('Online', 'green')->toHtml() : Ui::pill('Offline', 'amber')->toHtml())) !!}</td>
                            <td>{{ $d->last_seen_at?->diffForHumans() ?? '—' }}</td>
                            <td class="r">{{ $d->pending }}</td>
                            <td>{{ $d->app_version ?? '—' }}</td>
                            <td class="r">
                                @if ($d->is_active)
                                    {{ ($this->newCodeAction)(['id' => $d->id]) }}
                                    {{ ($this->revokeAction)(['id' => $d->id]) }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="nr-empty">No branch computers yet. Add one for each branch that should keep working without internet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <p class="nr-muted" style="margin-top:.75rem">While a branch has its own computer, that branch's orders, POS shifts, expenses, purchases and stock counts are changed only there (you can still see everything here). Products, prices, staff and settings are changed only here.</p>
        </div>
    @endif

    <div class="nr-card">
        <div class="nr-card-head"><h3>Sync issues</h3></div>
        <table class="nr-table" style="width: 100%">
            <thead><tr><th>When</th><th>What</th><th>Problem</th><th></th></tr></thead>
            <tbody>
                @forelse ($this->issues() as $i)
                    <tr><td>{{ \Illuminate\Support\Carbon::parse($i->created_at)->diffForHumans() }}</td><td>{{ $i->tbl }} #{{ $i->row_id }}</td><td>{{ $i->message }}</td>
                        <td class="r">{{ ($this->resolveAction)(['id' => $i->id]) }}</td></tr>
                @empty
                    <tr><td colspan="4" class="nr-empty">No issues — everything matched.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
