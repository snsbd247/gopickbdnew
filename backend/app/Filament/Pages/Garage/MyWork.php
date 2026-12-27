<?php

namespace App\Filament\Pages\Garage;

use App\Models\GarageWork;
use App\Services\Garage\Garage;
use App\Support\Permissions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use RuntimeException;

/** মিস্ত্রির নিজের পাতা: শুধু নিজের কাজ, শুরু আর শেষ; কোনো দাম নেই */
class MyWork extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-wrench';
    protected static ?string $title = 'My work';
    protected static ?string $slug = 'garage/my-work';
    protected static string $view = 'filament.garage.my-work';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Garage::on() && Permissions::canOpen(static::class);
    }

    /** @return Collection<int, Collection<int, GarageWork>> job id => কাজগুলো */
    public function jobs(): Collection
    {
        return Garage::worksOf((int) auth()->id())->with(['job.card.vehicle', 'job.garageParts'])->orderBy('id')->get()
            ->sortBy(fn ($w) => $w->job->promised_on?->timestamp ?? PHP_INT_MAX)->groupBy('repair_job_id');
    }

    public function doneToday(): int
    {
        return GarageWork::where('mechanic_id', auth()->id())->where('done_at', '>=', today())->count();
    }

    public function set(int $id, string $to): void
    {
        abort_unless(static::canAccess() && in_array($to, ['doing', 'done'], true), 403);
        $work = Garage::worksOf((int) auth()->id())->findOrFail($id); // শুধু নিজের কাজ
        try {
            app(Garage::class)->setWork($work, $to, auth()->user());
            Notification::make()->title($to === 'done' ? 'Finished' : 'Started')->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }
}
