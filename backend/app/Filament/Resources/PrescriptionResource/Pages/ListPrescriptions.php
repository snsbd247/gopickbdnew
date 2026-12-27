<?php

namespace App\Filament\Resources\PrescriptionResource\Pages;

use App\Filament\Resources\PrescriptionResource;
use App\Filament\Support\NrListPage;
use App\Models\Prescription;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListPrescriptions extends ListRecords
{
    use NrListPage;

    protected static string $resource = PrescriptionResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Prescription register', 'subtitle' => 'Prescription medicines: who got what, when, and from which doctor', 'icon' => 'heroicon-o-clipboard-document-check', 'unit' => 'prescriptions', 'search' => 'Search patient, doctor or bill no...'];
    }

    public function nrButtons(): array
    {
        return [['label' => 'Print this month', 'icon' => 'heroicon-o-printer', 'url' => route('admin.pharmacy.register', ['month' => $this->fv('month') ?: now()->format('Y-m')])]];
    }

    public function nrCards(): array
    {
        return [
            ['Today', Prescription::where('created_at', '>=', today())->count(), 'pink', 'heroicon-o-calendar', 'today'],
            ['This month', Prescription::where('created_at', '>=', now()->startOfMonth())->count(), 'blue', 'heroicon-o-calendar-days', null],
            ['With photo', Prescription::whereNotNull('photo')->count(), 'green', 'heroicon-o-photo', 'photo'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $card === 'photo' ? $q->whereNotNull('photo') : $q->where('created_at', '>=', today());
    }

    public function nrFilters(): array
    {
        return ['month' => ['All months', collect(range(0, 11))->mapWithKeys(fn ($i) => [($m = now()->startOfMonth()->subMonths($i))->format('Y-m') => $m->format('F Y')])->all()]];
    }

    public function nrApply(Builder $q): Builder
    {
        $m = $this->fv('month');

        return $q->with('order.items', 'customer', 'creator')->when($m && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m), function ($q) use ($m) {
            $from = \Illuminate\Support\Carbon::parse($m.'-01');
            $q->whereBetween('created_at', [$from, $from->copy()->endOfMonth()]);
        });
    }

    public function nrSearchColumns(): array
    {
        return ['patient', 'doctor'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->where('patient', 'like', $like)->orWhere('doctor', 'like', $like)->orWhereHas('order', fn ($o) => $o->where('order_no', 'like', $like))->orWhereHas('customer', fn ($c) => $c->where('phone', 'like', $like)));
    }
}
