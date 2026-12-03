<?php

namespace App\Filament\Pages\Ledgers;

use App\Filament\Resources\CustomerResource;
use App\Models\Customer;
use App\Services\Ledger\PartyLedger;

/** কাস্টমার লেজার: অর্ডার, পেমেন্ট, ডেলিভারিতে আদায়, বাতিল/রিফান্ড — কে কত বাকি */
class CustomerLedger extends PartyLedgerPage
{
    protected static ?string $navigationIcon = 'heroicon-o-book-open';
    protected static ?string $navigationLabel = 'Customer ledger';
    protected static ?string $title = 'Customer ledger';
    protected static ?string $slug = 'customers-ledger';

    public static function canAccess(): bool
    {
        return CustomerResource::canAccess();
    }

    public function partyLabel(): string
    {
        return 'Customer';
    }

    public function partyOptions(): array
    {
        $term = trim($this->find);
        $list = Customer::query()
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('phone', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%')))
            ->latest('id')->limit(50)->get(['id', 'name', 'phone'])
            ->mapWithKeys(fn (Customer $c) => [$c->id => trim($c->name.' — '.$c->phone)])->all();
        if ($this->party && ! isset($list[$this->party]) && ($c = Customer::find($this->party))) {
            $list = [$c->id => trim($c->name.' — '.$c->phone)] + $list;
        }

        return $list;
    }

    public function updatedFind(): void
    {
        $first = array_key_first($this->partyOptions());
        if ($first && trim($this->find) !== '') {
            $this->party = $first;
        }
    }

    public function partyName(): ?string
    {
        $c = $this->party ? Customer::find($this->party) : null;

        return $c ? trim($c->name.' — '.$c->phone) : null;
    }

    public function ledger(): array
    {
        $c = $this->party ? Customer::find($this->party) : null;

        return $c ? app(PartyLedger::class)->customer($c, $this->from, $this->to) : [];
    }

    public function balanceHint(float $v): string
    {
        return $v > 0 ? 'Customer owes you' : ($v < 0 ? 'You owe the customer (refund due)' : 'Settled');
    }
}
