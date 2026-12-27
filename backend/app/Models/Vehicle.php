<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** কাস্টমারের গাড়ি (মডিউল garage) — মালিক বদলালেও ইতিহাস গাড়ির সাথে থাকে */
class Vehicle extends Model
{
    public const KINDS = ['car' => 'Car', 'suv' => 'SUV / Jeep', 'microbus' => 'Microbus', 'motorcycle' => 'Motorcycle', 'cng' => 'CNG / Auto', 'pickup' => 'Pickup', 'truck' => 'Truck', 'bus' => 'Bus', 'other' => 'Other'];

    /** কাগজের ঘর => নাম */
    public const PAPERS = ['fitness' => 'Fitness', 'tax' => 'Tax token', 'insurance' => 'Insurance'];

    protected $fillable = ['plate', 'customer_id', 'contract_id', 'kind', 'brand', 'model', 'year', 'color', 'engine_no', 'chassis_no', 'last_km', 'last_km_on', 'km_per_day', 'next_service_on', 'next_service_km',
        'service_due_on', 'fitness_until', 'tax_until', 'insurance_until', 'no_reminders', 'note'];

    protected $casts = ['year' => 'integer', 'last_km' => 'integer', 'last_km_on' => 'date', 'km_per_day' => 'float', 'next_service_on' => 'date', 'next_service_km' => 'integer', 'service_due_on' => 'date',
        'fitness_until' => 'date', 'tax_until' => 'date', 'insurance_until' => 'date', 'no_reminders' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (self $v) {
            $v->plate = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $v->plate)));
            $v->plate_key = self::key($v->plate);
        });
    }

    /** মেলানোর key: শুধু অক্ষর আর সংখ্যা; বাংলা সংখ্যা ইংরেজিতে */
    public static function key(?string $plate): string
    {
        $s = strtr((string) $plate, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9)));

        return mb_substr((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', mb_strtoupper($s)), 0, 40);
    }

    public static function byPlate(?string $plate): ?self
    {
        return ($k = self::key($plate)) !== '' ? static::where('plate_key', $k)->first() : null;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** কোম্পানির চুক্তি (মডিউল contracts) */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function cards(): HasMany
    {
        return $this->hasMany(GarageCard::class);
    }

    /** "Toyota Axio 2015" (না থাকলে ধরন) */
    public function title(): string
    {
        return collect([$this->brand, $this->model, $this->year])->filter()->implode(' ') ?: (self::KINDS[$this->kind] ?? 'Vehicle');
    }
}
