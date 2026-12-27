<?php

namespace App\Filament\Support;

use App\Models\Customer;
use App\Support\Phone;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Forms\Set;

/** ফর্মে কাস্টমার: মোবাইল লিখলে চেনা কাস্টমারের নাম-ঠিকানা নিজে বসে */
class CustomerPick
{
    /** @return array<int, TextInput> */
    public static function fields(bool $address = false): array
    {
        return array_values(array_filter([
            TextInput::make('phone')->label('Mobile number')->tel()->required()->maxLength(20)->placeholder('01XXXXXXXXX')->live(onBlur: true)
                ->rule(fn () => fn (string $a, $v, \Closure $fail) => Phone::normalize((string) $v) ?: $fail('Enter a valid mobile number.'))
                ->afterStateUpdated(function (?string $state, Get $get, Set $set) use ($address) {
                    $c = ($p = Phone::normalize((string) $state)) ? Customer::where('phone', $p)->first() : null;
                    foreach ($c ? ['name', ...($address ? ['address'] : [])] : [] as $k) {
                        blank($get($k)) ? $set($k, $c->{$k}) : null;
                    }
                }),
            TextInput::make('name')->label('Customer name')->required()->maxLength(120),
            $address ? TextInput::make('address')->maxLength(500) : null,
        ]));
    }

    /** ফর্মের phone + name → কাস্টমার (নতুন হলে তৈরি) */
    public static function save(array $d): Customer
    {
        $phone = Phone::normalize((string) ($d['phone'] ?? '')) ?: throw new \RuntimeException('Enter a valid mobile number.');

        return Customer::firstOrCreate(['phone' => $phone], ['name' => trim((string) ($d['name'] ?? '')) ?: $phone, 'address' => $d['address'] ?? null]);
    }
}
