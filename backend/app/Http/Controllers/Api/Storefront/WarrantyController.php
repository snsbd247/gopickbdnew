<?php

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Models\ProductSerial;
use App\Models\WarrantyClaim;
use App\Services\Serial\Serials;
use App\Services\Serial\Warranty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ওয়েবসাইটে ওয়ারেন্টি চেক (মডিউল serials, সেটিং warranty.public_check): শুধু সিরিয়াল নম্বর দিয়ে।
 * কাস্টমারের নাম/ফোন/ঠিকানা কখনো ফেরত দেয় না — শুধু পণ্য, তারিখ আর ক্লেইমের অবস্থা।
 */
class WarrantyController extends Controller
{
    public static function enabled(): bool
    {
        return Serials::on() && (string) app(\App\Services\Settings\SettingsRepository::class)->get(Warranty::PUBLIC_CHECK, '1') === '1';
    }

    public function check(Request $request): JsonResponse
    {
        abort_unless(self::enabled(), 404);
        $data = $request->validate(['code' => ['required', 'string', 'min:3', 'max:100']]);
        $s = Serials::q()->with('product')->where('serial', trim($data['code']))
            ->whereIn('status', [ProductSerial::SOLD, ProductSerial::CLAIM, ProductSerial::AT_SUPPLIER])->first();
        if (! $s) {
            return response()->json(['message' => __('This serial number was not found.'), 'errors' => ['code' => [__('This serial number was not found.')]]], 422);
        }
        $state = match (true) {
            ! $s->warranty_months => 'none',
            ! $s->warranty_until => 'not_started',
            $s->warranty_until->copy()->endOfDay()->isPast() => 'expired',
            default => 'active',
        };
        $claim = $s->claims()->whereIn('status', WarrantyClaim::OPEN)->latest('id')->first();

        return response()->json(['data' => [
            'serial' => $s->serial,
            'product' => $s->product?->name,
            'sold_on' => $s->sold_at?->toDateString(),
            'warranty_months' => $s->warranty_months,
            'warranty_until' => $s->warranty_until?->toDateString(),
            'days_left' => $state === 'active' ? (int) now()->startOfDay()->diffInDays($s->warranty_until) : null,
            'state' => $state,
            'claim' => $claim ? ['no' => $claim->claim_no, 'status' => $claim->status] : null,
        ]]);
    }
}
