<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractBill extends Model
{
    protected $fillable = ['contract_id', 'bill_no', 'period_from', 'period_to', 'amount', 'order_ids'];

    protected $casts = ['period_from' => 'date', 'period_to' => 'date', 'amount' => 'float', 'order_ids' => 'array'];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** @return Collection<int, Order> */
    public function orders(): Collection
    {
        return Order::withoutGlobalScope('branch')->whereKey($this->order_ids ?? [])->orderBy('id')->get();
    }

    public function due(): float
    {
        return round($this->orders()->sum(fn (Order $o) => $o->status === Order::DELIVERED ? max(0, $o->posDue()) : 0), 2);
    }

    public function period(): string
    {
        return $this->period_from->format('j M Y').' – '.$this->period_to->format('j M Y');
    }
}
