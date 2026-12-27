<?php

namespace App\Filament\Resources\RentalResource\Pages;

use App\Filament\Pages\Rentals\RentalCalendar;
use App\Filament\Resources\RentalResource;
use App\Filament\Support\NrListPage;
use App\Models\Rental;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListRentals extends ListRecords
{
    use NrListPage {
        nrButtons as private baseButtons;
    }

    protected static string $resource = RentalResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Rentals', 'subtitle' => 'Bookings, items with customers and returns', 'icon' => 'heroicon-o-key', 'unit' => 'rentals', 'search' => 'Search no., customer or mobile...'];
    }

    public function nrButtons(): array
    {
        return [['label' => 'Calendar', 'icon' => 'heroicon-o-calendar-days', 'url' => RentalCalendar::getUrl()], ...$this->baseButtons()];
    }

    public function nrCards(): array
    {
        $n = fn (string $k) => $this->nrScope(Rental::query(), $k)->count();

        return [
            ['Give today', $n('today'), 'blue', 'heroicon-o-arrow-up-tray', 'today'],
            ['With customers', $n('out'), 'violet', 'heroicon-o-key', 'out'],
            ['Late', $n('late'), 'red', 'heroicon-o-clock', 'late'],
            ['Booked', $n('booked'), 'amber', 'heroicon-o-calendar', 'booked'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'today' => $q->where('status', 'booked')->where('starts_at', '<=', now()->endOfDay()),
            'late' => $q->where('status', 'out')->where('ends_at', '<', now()),
            'out', 'booked' => $q->where('status', $card),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return ['status' => ['All', array_map(fn ($s) => $s[0], Rental::STATES)]];
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->with('customer', 'lines')->when($this->fv('status'), fn ($w, $v) => $w->where('status', $v));
    }

    public function nrSearchColumns(): array
    {
        return ['rental_no'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->where('rental_no', 'like', $like)->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like)));
    }
}
