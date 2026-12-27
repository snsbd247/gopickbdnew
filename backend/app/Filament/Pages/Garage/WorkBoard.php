<?php

namespace App\Filament\Pages\Garage;

use App\Models\RepairJob;
use App\Services\Garage\Garage;
use App\Support\Permissions;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

/** বে বোর্ড: কোন গাড়ি কোন ধাপে, কোন বে-তে, কে করছে, কোনটা দেরি */
class WorkBoard extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-view-columns';
    protected static ?string $title = 'Work board';
    protected static ?string $slug = 'garage/board';
    protected static string $view = 'filament.garage.board';
    protected static bool $shouldRegisterNavigation = false;

    public const COLUMNS = ['in' => 'New and inspecting', 'approval' => 'Waiting approval', 'parts' => 'Waiting parts', 'repairing' => 'Working', 'ready' => 'Ready', 'gate' => 'Billed, gate pass left'];

    public static function canAccess(): bool
    {
        return Garage::on() && Permissions::canOpen(static::class);
    }

    /** @return array<string, Collection<int, RepairJob>> */
    public function columns(): array
    {
        $jobs = RepairJob::whereHas('card', fn ($q) => $q->whereNull('gate_pass_no'))->where('status', '!=', RepairJob::CANCELLED)
            ->with(['card.vehicle', 'works.mechanic:id,name'])->orderByRaw('promised_on is null, promised_on')->orderBy('id')->limit(300)->get()
            ->groupBy(fn ($j) => match ($j->status) {
                'received', 'diagnosing' => 'in', RepairJob::DELIVERED => 'gate', default => $j->status,
            });

        return collect(self::COLUMNS)->map(fn ($_, $k) => $jobs->get($k, collect()))->all();
    }

    /** বে => গাড়ি (খালি হলে null) */
    public function bays(): array
    {
        $bays = app(Garage::class)->list(Garage::BAYS);
        $in = RepairJob::whereHas('card', fn ($q) => $q->whereNotNull('bay')->whereNull('gate_pass_no'))->whereNot('status', RepairJob::CANCELLED)->with('card.vehicle')->get()->groupBy('card.bay');

        return collect($bays)->mapWithKeys(fn ($b) => [$b => $in->get($b, collect())])->all();
    }
}
