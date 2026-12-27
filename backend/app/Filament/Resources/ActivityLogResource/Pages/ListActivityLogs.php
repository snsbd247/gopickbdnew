<?php

namespace App\Filament\Resources\ActivityLogResource\Pages;

use App\Filament\Resources\ActivityLogResource;
use App\Filament\Support\NrListPage;
use App\Models\ActivityLog;
use App\Services\Security\ActivityLogger;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListActivityLogs extends ListRecords
{
    use NrListPage;

    protected static string $resource = ActivityLogResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Activity log', 'subtitle' => 'Who changed or deleted what, with the old and new value. Kept for '.ActivityLogger::KEEP_DAYS.' days.', 'icon' => 'heroicon-o-clock', 'unit' => 'entries', 'search' => 'Search by item, order number or staff name...'];
    }

    public function nrButtons(): array
    {
        return [];
    }

    public function nrCards(): array
    {
        $today = fn () => ActivityLog::where('created_at', '>=', now()->startOfDay());

        return [
            ['Changes today', $today()->whereNotIn('action', ['login'])->count(), 'pink', 'heroicon-o-pencil-square', 'today'],
            ['Deleted, 7 days', ActivityLog::where('action', 'deleted')->where('created_at', '>=', now()->subDays(7))->count(), 'red', 'heroicon-o-trash', 'deleted'],
            ['Prices, 7 days', $this->nrScope(ActivityLog::query(), 'price')->count(), 'amber', 'heroicon-o-banknotes', 'price'],
            ['Stock, 7 days', ActivityLog::where('area', 'Stock')->where('created_at', '>=', now()->subDays(7))->count(), 'blue', 'heroicon-o-archive-box', 'stock'],
            ['Staff, settings', ActivityLog::whereIn('area', ['Staff', 'Settings'])->where('action', '!=', 'login')->where('created_at', '>=', now()->subDays(7))->count(), 'purple', 'heroicon-o-shield-check', 'staff'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        $week = now()->subDays(7);

        return match ($card) {
            'today' => $q->where('created_at', '>=', now()->startOfDay())->where('action', '!=', 'login'),
            'deleted' => $q->where('action', 'deleted')->where('created_at', '>=', $week),
            'price' => $q->where('area', 'Products')->where('action', 'updated')->where('created_at', '>=', $week)
                ->where(fn ($w) => collect(['price', 'sale_price', 'cost_price', 'wholesale_price'])->each(fn ($c) => $w->orWhereNotNull('changes->'.$c))),
            'stock' => $q->where('area', 'Stock')->where('created_at', '>=', $week),
            'staff' => $q->whereIn('area', ['Staff', 'Settings'])->where('action', '!=', 'login')->where('created_at', '>=', $week),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return [
            'user' => ['All staff', ActivityLog::whereNotNull('user_id')->selectRaw('user_id, max(user_name) n')->groupBy('user_id')->orderBy('n')->pluck('n', 'user_id')->all()],
            'area' => ['All areas', ActivityLog::distinct()->orderBy('area')->pluck('area', 'area')->all()],
            'action' => ['All actions', ActivityLog::ACTIONS],
            'days' => ['Any time', ['1' => 'Last 24 hours', '7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days']],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->when($this->fv('user'), fn ($q, $v) => $q->where('user_id', $v))->when($this->fv('area'), fn ($q, $v) => $q->where('area', $v))
            ->when($this->fv('action'), fn ($q, $v) => $q->where('action', $v))->when((int) $this->fv('days'), fn ($q, $v) => $q->where('created_at', '>=', now()->subDays($v)));
    }

    public function nrSearchColumns(): array
    {
        return ['subject', 'user_name'];
    }
}
