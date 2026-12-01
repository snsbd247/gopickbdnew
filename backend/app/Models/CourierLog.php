<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Response;

/** কুরিয়ার API-র সব রিকোয়েস্ট/রেসপন্স (ডিবাগিং) — পাসওয়ার্ড/key কখনো লগ হয় না */
class CourierLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['shipment_id', 'order_id', 'courier', 'action', 'request', 'response', 'http_status'];

    protected $casts = ['request' => 'array', 'response' => 'array'];

    public static function record(string $courier, string $action, array $request, ?Response $res, ?int $orderId = null, ?int $shipmentId = null): void
    {
        unset($request['client_secret'], $request['password'], $request['api_key'], $request['secret_key']);

        static::create([
            'courier' => $courier,
            'action' => $action,
            'order_id' => $orderId,
            'shipment_id' => $shipmentId,
            'request' => $request,
            'response' => $action === 'token' ? ['ok' => (bool) $res?->json('access_token')] : ($res?->json() ?? ['raw' => mb_substr((string) $res?->body(), 0, 1000)]),
            'http_status' => $res?->status(),
        ]);
    }
}
