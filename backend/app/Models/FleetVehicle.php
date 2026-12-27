<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ব্যবসার নিজের গাড়ি (মডিউল fleet); গ্যারেজে আসা কাস্টমারের গাড়ি Vehicle */
class FleetVehicle extends Model
{
    public const KINDS = ['van' => 'Van / pickup', 'truck' => 'Truck', 'car' => 'Car', 'motorcycle' => 'Motorcycle', 'cng' => 'CNG / auto', 'other' => 'Other'];

    public const PAPERS = ['fitness_until' => 'Fitness', 'tax_until' => 'Tax token', 'insurance_until' => 'Insurance', 'permit_until' => 'Route permit'];

    /** কাগজ শেষের কত দিন আগে জানানো হয় */
    public const WARN_DAYS = 30;

    protected $fillable = ['name', 'plate', 'kind', 'driver', 'driver_phone', 'start_km', 'fitness_until', 'tax_until', 'insurance_until', 'permit_until', 'papers_warned', 'is_active', 'note', 'created_by'];

    protected $casts = ['start_km' => 'integer', 'fitness_until' => 'date', 'tax_until' => 'date', 'insurance_until' => 'date', 'permit_until' => 'date', 'papers_warned' => 'array', 'is_active' => 'boolean'];

    protected $attributes = ['is_active' => true, 'start_km' => 0, 'kind' => 'van'];

    public function logs(): HasMany
    {
        return $this->hasMany(FleetLog::class)->orderByDesc('logged_on')->orderByDesc('id');
    }

    /** @return array<string, \Illuminate\Support\Carbon> শিগগির শেষ বা শেষ হওয়া কাগজ: নাম => তারিখ */
    public function papersEnding(): array
    {
        return collect(self::PAPERS)->filter(fn ($l, $k) => $this->{$k}?->lte(today()->addDays(self::WARN_DAYS)))->mapWithKeys(fn ($l, $k) => [$l => $this->{$k}])->all();
    }
}
