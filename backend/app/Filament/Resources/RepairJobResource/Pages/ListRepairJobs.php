<?php

namespace App\Filament\Resources\RepairJobResource\Pages;

use App\Filament\Resources\RepairJobResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Order;
use App\Models\RepairJob;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListRepairJobs extends ListRecords
{
    use NrListPage;

    protected static string $resource = RepairJobResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Repair jobs', 'subtitle' => 'Items customers gave for repair — status, parts, advance and bill', 'icon' => 'heroicon-o-wrench-screwdriver',
            'unit' => 'jobs', 'search' => 'Search job, name, phone, serial or model...'];
    }

    public function nrButtons(): array
    {
        return RepairJobResource::canCreate() ? [['label' => 'New job', 'icon' => 'heroicon-o-plus', 'url' => RepairJobResource::getUrl('create'), 'solid' => true]] : [];
    }

    public function nrCards(): array
    {
        $month = Order::withoutGlobalScope('branch')->whereNotIn('status', [Order::CANCELLED, Order::RETURNED])->where('delivered_at', '>=', now()->startOfMonth())
            ->whereIn('id', self::noVehicles(RepairJob::whereNotNull('order_id'))->select('order_id'))->sum('total');

        return [
            ['In the shop', $this->nrScope(self::noVehicles(RepairJob::query()), 'open')->count(), 'blue', 'heroicon-o-wrench-screwdriver', 'open'],
            ['Ready', self::noVehicles(RepairJob::where('status', RepairJob::READY))->count(), 'green', 'heroicon-o-check-circle', RepairJob::READY],
            ['Late', $this->nrScope(self::noVehicles(RepairJob::query()), 'late')->count(), 'red', 'heroicon-o-clock', 'late'],
            ['Billed (month)', Ui::money((float) $month), 'pink', 'heroicon-o-banknotes', RepairJob::DELIVERED],
        ];
    }

    /** গ্যারেজ চালু থাকলে গাড়ির কার্ড শুধু "Job cards"-এ */
    private static function noVehicles(Builder $q): Builder
    {
        return \App\Services\Garage\Garage::on() ? $q->whereDoesntHave('card') : $q;
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'open' => $q->whereNotIn('status', RepairJob::CLOSED),
            'late' => $q->whereNotIn('status', [...RepairJob::CLOSED, RepairJob::READY])->where('promised_on', '<', today()),
            default => $q->where('status', $card),
        };
    }

    public function nrFilters(): array
    {
        return ['state' => ['All statuses', array_map(fn ($s) => $s[0], RepairJob::STATES)], 'tech' => ['All technicians', RepairJobResource::staff()]];
    }

    public function nrApply(Builder $q): Builder
    {
        self::noVehicles($q)->with(['technician:id,name', 'order:id,order_no']);
        if ($s = $this->fv('state')) {
            $q->where('status', $s);
        }
        if ($t = $this->fv('tech')) {
            $q->where('technician_id', $t);
        }

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['job_no', 'name', 'phone', 'serial', 'model', 'brand'];
    }
}
