<?php

namespace App\Filament\Resources\ReturnRequestResource\Pages;

use App\Filament\Resources\ReturnRequestResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\ReturnRequest;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListReturnRequests extends ListRecords
{
    use NrListPage;

    protected static string $resource = ReturnRequestResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Returns', 'subtitle' => 'Customer returns and courier returns (RTO) — approve, receive and check items, then refund', 'icon' => 'heroicon-o-arrow-uturn-left', 'unit' => 'returns', 'search' => 'Search return no...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Damage', 'icon' => 'heroicon-o-exclamation-triangle', 'url' => \App\Filament\Resources\DamageRecordResource::getUrl()],
            ['label' => 'Report', 'icon' => 'heroicon-o-chart-bar', 'url' => \App\Filament\Pages\ReturnsReport::getUrl()],
            ['label' => 'New Return', 'icon' => 'heroicon-o-plus', 'url' => ReturnRequestResource::getUrl('create'), 'solid' => true],
        ];
    }

    public function nrCards(): array
    {
        $c = fn (string $s) => ReturnRequest::where('status', $s)->count();
        $m0 = now()->startOfMonth();

        return [
            ['New', $c('requested'), 'amber', 'heroicon-o-inbox', 'requested'],
            ['Awaiting parcel', $c('approved'), 'blue', 'heroicon-o-truck', 'approved'],
            ['To refund', $c('received'), 'purple', 'heroicon-o-clipboard-document-check', 'received'],
            ['Done (month)', ReturnRequest::where('status', 'completed')->where('completed_at', '>=', $m0)->count(), 'green', 'heroicon-o-check-circle', 'completed'],
            ['RTO (month)', ReturnRequest::where('type', 'courier_rto')->where('created_at', '>=', $m0)->count(), 'pink', 'heroicon-o-arrow-uturn-left', 'rto'],
            ['Refunded', Ui::money((float) ReturnRequest::where('status', 'completed')->where('completed_at', '>=', $m0)->sum('refund_amount')), 'red', 'heroicon-o-banknotes', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'rto' => $q->where('type', 'courier_rto'),
            'open' => $q->whereIn('status', ReturnRequest::OPEN),
            default => $q->where('status', $card),
        };
    }

    public function nrFilters(): array
    {
        return [
            'status' => ['All statuses', collect(ReturnRequest::STATUSES)->map(fn ($s) => explode(' — ', $s)[0])->all()],
            'type' => ['All types', ['customer' => 'Customer', 'courier_rto' => 'Courier return']],
            'reason' => ['All reasons', ReturnRequest::REASONS],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        foreach (['status', 'type', 'reason'] as $f) {
            $q->when($this->fv($f), fn ($q, $v) => $q->where($f, $v));
        }

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['return_no'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->where('return_no', 'like', $like)->orWhereHas('order', fn ($o) => $o->where('order_no', 'like', $like)->orWhere('phone', 'like', $like)));
    }
}
