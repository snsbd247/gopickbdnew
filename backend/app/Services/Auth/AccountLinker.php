<?php

namespace App\Services\Auth;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;

/**
 * যাচাই করা ফোন নম্বর দিয়ে অ্যাকাউন্ট খুললে/লগইন করলে আগের গেস্ট অর্ডারগুলো অ্যাকাউন্টে যুক্ত হয়।
 * নিরাপত্তা: শুধু phone_verified_at থাকলে (OTP দিয়ে প্রমাণিত) যুক্ত হয়।
 */
class AccountLinker
{
    public function link(User $user): void
    {
        if (! $user->phone || ! $user->phone_verified_at) {
            return;
        }

        $customer = Customer::where('phone', $user->phone)->first();
        if ($customer && ($customer->user_id === null || $customer->user_id === $user->id)) {
            $customer->update(['user_id' => $user->id, 'email' => $customer->email ?? $user->email]);
        }

        Order::where('phone', $user->phone)->whereNull('user_id')->update(['user_id' => $user->id]);
    }
}
