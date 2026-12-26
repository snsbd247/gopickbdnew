<?php

namespace App\Filament\Resources\OfferResource\Pages;

use App\Filament\Resources\OfferResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Offer;
use App\Models\Order;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;

class ManageOffers extends ManageRecords
{
    use NrListPage;

    protected static string $resource = OfferResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Offers', 'subtitle' => 'Flash sale, buy X get Y, combo and free gift — prices are worked out automatically in the cart', 'icon' => 'heroicon-o-gift', 'unit' => 'offers', 'search' => 'Search offer...'];
    }

    public function nrButtons(): array
    {
        return OfferResource::canCreate() ? [['label' => 'New offer', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true]] : [];
    }

    public function createAction(): \Filament\Actions\CreateAction
    {
        return \Filament\Actions\CreateAction::make()->label('New offer')->modalHeading('New offer')->modalWidth('3xl')
            ->mutateFormDataUsing(fn (array $data) => $data + ['created_by' => auth()->id()]);
    }

    public function nrCards(): array
    {
        $month = Order::where('created_at', '>=', now()->startOfMonth())->whereNotIn('status', [Order::CANCELLED])->whereNotNull('offers');

        return [
            ['Running now', Offer::running()->get()->filter(fn ($o) => $o->state() === 'running')->count(), 'green', 'heroicon-o-bolt', 'running'],
            ['Starts later', Offer::where('is_active', true)->where('starts_at', '>', now())->count(), 'blue', 'heroicon-o-clock', 'scheduled'],
            ['Orders with an offer this month', $month->clone()->count(), 'violet', 'heroicon-o-shopping-bag', null],
            ['Discount this month', Ui::money((float) $month->clone()->sum('offer_discount')), 'pink', 'heroicon-o-receipt-percent', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'running' => $q->running(),
            'scheduled' => $q->where('is_active', true)->where('starts_at', '>', now()),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return ['type' => ['All types', Offer::TYPES]];
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->when($this->fv('type'), fn ($q, $v) => $q->where('type', $v));
    }

    public function nrSearchColumns(): array
    {
        return ['name'];
    }
}
