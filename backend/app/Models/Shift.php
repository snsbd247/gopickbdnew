<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** শিফট (v1.47.0): শুরু, শেষ, ছাড়। শেষ সময় শুরুর আগে বা সমান হলে পরদিন শেষ (রাতের শিফট)। */
class Shift extends Model
{
    protected $fillable = ['name', 'start_time', 'end_time', 'late_grace', 'early_grace', 'is_active'];

    protected $casts = ['late_grace' => 'integer', 'early_grace' => 'integer', 'is_active' => 'boolean'];

    protected $attributes = ['late_grace' => 15, 'early_grace' => 0, 'is_active' => true];

    /** রোস্টারে "Off" দিন (টেবিলে নেই, শুধু হিসাবের সুবিধার জন্য) */
    public bool $off = false;

    public static function offDay(): self
    {
        $s = new self(['name' => 'Off']);
        $s->off = true;

        return $s;
    }

    public function start(): string
    {
        return substr((string) $this->start_time, 0, 5);
    }

    public function end(): string
    {
        return substr((string) $this->end_time, 0, 5);
    }

    public function overnight(): bool
    {
        return ! $this->off && $this->end() <= $this->start();
    }

    public function startsAt(string $date): Carbon
    {
        return Carbon::parse($date.' '.$this->start());
    }

    public function endsAt(string $date): Carbon
    {
        return Carbon::parse($date.' '.$this->end())->addDays($this->overnight() ? 1 : 0);
    }

    /** "Morning · 08:00–16:00" */
    public function label(): string
    {
        return $this->off ? 'Off' : $this->name.' · '.$this->hours();
    }

    public function hours(): string
    {
        return $this->off ? '' : $this->start().'–'.$this->end().($this->overnight() ? ' (next day)' : '');
    }
}
