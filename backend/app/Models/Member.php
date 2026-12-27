<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

/** মেম্বার = কার্ড নম্বর আছে এমন কাস্টমার (একই customers টেবিল, আলাদা পার্মিশনের জন্য আলাদা মডেল) */
class Member extends Customer
{
    protected $table = 'customers';

    protected static function booted(): void
    {
        static::addGlobalScope('member', fn (Builder $q) => $q->whereNotNull('customers.member_no'));
    }

    public function getMorphClass()
    {
        return (new Customer)->getMorphClass();
    }

    public function getForeignKey()
    {
        return 'customer_id';
    }
}
