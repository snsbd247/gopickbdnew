<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** একটা প্রোডাক্টের ওষুধের তথ্য (মডিউল pharmacy); স্টক আর দাম সবসময় পিসে */
class Medicine extends Model
{
    public const FORMS = ['Tablet', 'Capsule', 'Syrup', 'Suspension', 'Drops', 'Injection', 'Cream', 'Ointment', 'Gel', 'Inhaler', 'Suppository', 'Powder', 'Saline', 'Other'];

    protected $fillable = ['product_id', 'generic', 'strength', 'form', 'company', 'supplier_id', 'strip_size', 'box_strips', 'rx'];

    protected $casts = ['rx' => 'boolean', 'strip_size' => 'integer', 'box_strips' => 'integer'];

    protected static function booted(): void
    {
        static::saving(function (Medicine $m) {
            foreach (['generic', 'strength', 'form', 'company'] as $k) {
                $m->{$k} = trim((string) $m->{$k}) !== '' ? preg_replace('/\s+/u', ' ', trim((string) $m->{$k})) : ($k === 'generic' ? '' : null);
            }
            $m->strip_size = max(1, (int) $m->strip_size);
            $m->box_strips = max(1, (int) $m->box_strips);
        });
        // ওষুধে ব্যাচ আর মেয়াদ সবসময় লাগে
        static::saved(fn (Medicine $m) => Product::withTrashed()->whereKey($m->product_id)->where('track_batches', false)->update(['track_batches' => true]));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function boxSize(): int
    {
        return $this->strip_size * $this->box_strips;
    }

    /** "Paracetamol 500 mg · Tablet" */
    public function line(): string
    {
        return collect([trim($this->generic.' '.$this->strength), $this->form])->filter()->implode(' · ');
    }

    /** @return array<string, int> কোন এককে কয় পিস (একটাই পিস হলে শুধু পিস) */
    public function units(): array
    {
        return array_filter(['piece' => 1, 'strip' => $this->strip_size > 1 ? $this->strip_size : null, 'box' => $this->boxSize() > $this->strip_size ? $this->boxSize() : null]);
    }

    /** ২৫ পিস → "2 strips + 5 pcs" */
    public function pack(float $pieces): string
    {
        if ($this->strip_size <= 1 || $pieces < $this->strip_size) {
            return \App\Support\Qty::fmt($pieces).' '.($pieces == 1.0 ? 'pc' : 'pcs');
        }
        $s = intdiv((int) $pieces, $this->strip_size);
        $left = $pieces - $s * $this->strip_size;

        return $s.($s === 1 ? ' strip' : ' strips').($left > 0 ? ' + '.\App\Support\Qty::fmt($left).($left == 1.0 ? ' pc' : ' pcs') : '');
    }
}
