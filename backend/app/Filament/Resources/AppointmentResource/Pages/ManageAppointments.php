<?php

namespace App\Filament\Resources\AppointmentResource\Pages;

use App\Filament\Resources\AppointmentResource;
use App\Filament\Support\NrListPage;
use App\Models\Appointment;
use App\Models\User;
use App\Services\Appointments\Appointments;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

class ManageAppointments extends ManageRecords
{
    use NrListPage;

    protected static string $resource = AppointmentResource::class;

    public function mount(): void
    {
        parent::mount();
        $this->card ??= 'today'; // খুললেই আজকের তালিকা
    }

    public function nrMeta(): array
    {
        return ['title' => 'Appointments', 'subtitle' => 'Who comes when, and with whom', 'icon' => 'heroicon-o-calendar-days', 'unit' => 'appointments', 'search' => 'Search name, phone or plate...'];
    }

    public function nrButtons(): array
    {
        return array_values(array_filter([
            app(Appointments::class)->onlineOn() ? ['label' => 'Booking page', 'icon' => 'heroicon-o-globe-alt', 'url' => url('/book')] : null,
            AppointmentResource::canCreate() ? ['label' => 'New appointment', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true] : null,
        ]));
    }

    public function createAction(): CreateAction
    {
        return CreateAction::make()->createAnother(false)->using(function (array $data, CreateAction $action) {
            try {
                return AppointmentResource::store(null, $data);
            } catch (RuntimeException $e) {
                Notification::make()->title($e->getMessage())->danger()->send();
                $action->halt();
            }
        });
    }

    public function nrCards(): array
    {
        $n = fn (string $k) => $this->nrScope(Appointment::query(), $k)->count();

        return [
            ['Today', $n('today'), 'blue', 'heroicon-o-calendar', 'today'],
            ['Tomorrow', $n('tomorrow'), 'pink', 'heroicon-o-calendar-days', 'tomorrow'],
            ['To confirm', $n('booked'), 'amber', 'heroicon-o-hand-raised', 'booked'],
            ['Coming', $n('coming'), 'green', 'heroicon-o-arrow-right-circle', 'coming'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'today' => $q->whereDate('starts_at', today()),
            'tomorrow' => $q->whereDate('starts_at', today()->addDay()),
            'booked' => $q->where('status', 'booked')->where('starts_at', '>=', today()),
            'coming' => $q->whereIn('status', Appointment::OPEN)->where('starts_at', '>=', now()),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return ['state' => ['All statuses', array_map(fn ($s) => $s[0], Appointment::STATES)],
            'staff' => ['All staff', User::whereIn('id', Appointment::whereNotNull('staff_id')->distinct()->select('staff_id'))->orderBy('name')->pluck('name', 'id')->all()]];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->with('staff:id,name');
        if ($s = $this->fv('state')) {
            $q->where('status', $s);
        }
        if ($s = $this->fv('staff')) {
            $q->where('staff_id', (int) $s);
        }

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['name', 'phone', 'plate', 'service_name'];
    }
}
