<?php

namespace App\Filament\Resources\GarageJobResource\Pages;

use App\Filament\Resources\GarageJobResource;
use App\Models\Appointment;
use App\Models\GarageJob;
use App\Services\Appointments\Appointments;
use App\Services\Garage\Garage;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use RuntimeException;

class CreateGarageJob extends CreateRecord
{
    protected static string $resource = GarageJobResource::class;
    protected static ?string $title = 'New job card';
    protected static bool $canCreateAnother = false;

    #[Locked]
    public ?int $appointment = null;

    /** গাড়ির পেজ বা অ্যাপয়েন্টমেন্ট থেকে: ?plate=&phone=&problem=&appointment= */
    protected function afterFill(): void
    {
        $this->appointment = request()->integer('appointment') ?: null;
        $d = array_filter(array_map(fn ($v) => is_string($v) ? mb_substr(trim($v), 0, 500) : null, request()->only(['plate', 'phone', 'name', 'problem'])));
        if ($v = \App\Models\Vehicle::with('customer')->where('plate_key', \App\Models\Vehicle::key($d['plate'] ?? '-'))->first()) {
            $d += array_filter($v->only(['kind', 'brand', 'model', 'year', 'color', 'engine_no', 'chassis_no']) + ['phone' => $v->customer?->phone, 'name' => $v->customer?->name, 'address' => $v->customer?->address]);
        }
        if ($d) {
            $this->form->fill($d + $this->form->getRawState());
        }
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            $job = GarageJob::findOrFail(app(Garage::class)->open($data, auth()->user())->id);
            if ($this->appointment && Appointments::on()) { // বুকিং থেকে: গাড়ি এসে গেছে
                Appointment::whereKey($this->appointment)->whereNull('repair_job_id')->whereIn('status', ['booked', 'confirmed', 'arrived'])->update(['repair_job_id' => $job->id, 'status' => 'arrived']);
            }

            return $job;
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            throw new Halt;
        }
    }

    protected function getRedirectUrl(): string
    {
        return GarageJobResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return $this->getRecord()->job_no.' opened. Next: check the vehicle in.';
    }
}
