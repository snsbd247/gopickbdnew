<?php

namespace App\Services\Courier;

use App\Models\Order;
use App\Models\Shipment;

/** প্রতিটা কুরিয়ারের ড্রাইভার (Pathao, Steadfast; পরে RedX/Paperfly যোগ করা যাবে) */
interface CourierDriver
{
    public function configured(): bool;

    /**
     * @param  array  $opts  pathao: city_id, zone_id, area_id, weight; সব: note
     * @return array{consignment_id:string, tracking_code:?string, tracking_url:?string, status:?string, delivery_fee:?float}
     */
    public function create(Order $order, array $opts): array;

    /** কুরিয়ারের বর্তমান (raw) স্ট্যাটাস */
    public function status(Shipment $shipment): ?string;

    /** কুরিয়ারের স্ট্যাটাস → অর্ডারের স্ট্যাটাস (না মিললে null) */
    public function mapStatus(string $raw): ?string;
}
