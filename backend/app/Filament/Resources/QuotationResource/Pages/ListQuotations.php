<?php

namespace App\Filament\Resources\QuotationResource\Pages;

use App\Filament\Resources\QuotationResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Quotation;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListQuotations extends ListRecords
{
    use NrListPage;

    protected static string $resource = QuotationResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Quotations', 'subtitle' => 'Written prices for customers — print, send a link, turn into a sale or an order', 'icon' => 'heroicon-o-document-text',
            'unit' => 'quotations', 'search' => 'Search number, name or phone...'];
    }

    public function nrButtons(): array
    {
        return QuotationResource::canCreate() ? [['label' => 'New quotation', 'icon' => 'heroicon-o-plus', 'url' => QuotationResource::getUrl('create'), 'solid' => true]] : [];
    }

    public function nrCards(): array
    {
        $month = Quotation::where('created_at', '>=', now()->startOfMonth());
        $n = (clone $month)->count();
        $won = (clone $month)->whereIn('status', [Quotation::ACCEPTED, Quotation::CONVERTED])->count();

        return [
            ['No answer yet', $this->nrScope(Quotation::query(), Quotation::SENT)->count(), 'blue', 'heroicon-o-clock', Quotation::SENT],
            ['Accepted', Quotation::where('status', Quotation::ACCEPTED)->count(), 'green', 'heroicon-o-check-circle', Quotation::ACCEPTED],
            ['Quoted (month)', Ui::money((float) (clone $month)->sum('total')), 'pink', 'heroicon-o-banknotes', null],
            ['Won (month)', $n ? round($won / $n * 100).'%' : '—', 'violet', 'heroicon-o-trophy', Quotation::CONVERTED],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        $live = fn (Builder $w) => $w->whereNull('valid_until')->orWhere('valid_until', '>=', today());

        return match ($card) {
            Quotation::EXPIRED => $q->whereIn('status', [Quotation::DRAFT, Quotation::SENT])->where('valid_until', '<', today()),
            Quotation::DRAFT, Quotation::SENT => $q->where('status', $card)->where($live),
            default => $q->where('status', $card),
        };
    }

    public function nrFilters(): array
    {
        return ['state' => ['All statuses', array_map(fn ($s) => $s[0], Quotation::STATES)]];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->with('order:id,order_no');
        if ($s = $this->fv('state')) {
            $this->nrScope($q, $s);
        }

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['quote_no', 'name', 'phone'];
    }
}
