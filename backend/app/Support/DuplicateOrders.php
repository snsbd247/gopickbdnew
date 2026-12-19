<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * সম্ভাব্য ডুপ্লিকেট অর্ডার (মালিক 2026-12-19): একই ফোন নম্বর থেকে ৩ দিনের মধ্যে আরেকটা অর্ডার
 * (বাতিল/ফেরত নয়)। চিহ্ন শুধু খোলা অর্ডারে (Pending / On hold), কারণ সেগুলোই স্টাফ এখনো কনফার্ম করেনি।
 * কিছু নিজে থেকে বাতিল হয় না — শুধু "Duplicate?" দেখায়, সিদ্ধান্ত স্টাফের।
 */
class DuplicateOrders
{
    public const WINDOW_HOURS = 72;

    public const OPEN = [Order::PENDING, Order::ON_HOLD];

    /** বাইরের `orders` সারির সাথে মেলে এমন অন্য অর্ডার (correlated subquery) */
    protected static function others(): QueryBuilder
    {
        $h = (int) self::WINDOW_HOURS;

        return DB::table('orders as d')
            ->whereColumn('d.phone', 'orders.phone')
            ->whereColumn('d.id', '!=', 'orders.id')
            ->whereNull('d.deleted_at')
            ->whereNotIn('d.status', [Order::CANCELLED, Order::RETURNED])
            ->whereRaw("d.created_at between orders.created_at - interval {$h} hour and orders.created_at + interval {$h} hour")
            ->whereIn('orders.status', self::OPEN)
            ->where('orders.source', '!=', Order::SOURCE_POS)
            ->where('orders.phone', '!=', '');
    }

    /** তালিকার কোয়েরিতে `dup_nos` কলাম (কমা দিয়ে অন্য অর্ডারের নম্বর) — এক কোয়েরিতেই, সারি প্রতি আলাদা কোয়েরি নয় */
    public static function withNumbers(Builder $query): Builder
    {
        return $query->addSelect(['dup_nos' => static::others()->selectRaw("group_concat(d.order_no order by d.id separator ',')")]);
    }

    /** ফিল্টার: শুধু সম্ভাব্য ডুপ্লিকেট */
    public static function only(Builder $query): Builder
    {
        return $query->whereExists(static::others()->selectRaw('1'));
    }

    /** একটা অর্ডারের সাথে মেলা অন্য অর্ডারগুলো (অর্ডারের পাতার সতর্কবার্তা) */
    public static function for(Order $order): Collection
    {
        if (! in_array($order->status, self::OPEN, true) || $order->source === Order::SOURCE_POS || (string) $order->phone === '') {
            return collect();
        }

        return Order::query()
            ->where('phone', $order->phone)
            ->whereKeyNot($order->getKey())
            ->whereNotIn('status', [Order::CANCELLED, Order::RETURNED])
            ->whereBetween('created_at', [$order->created_at->copy()->subHours(self::WINDOW_HOURS), $order->created_at->copy()->addHours(self::WINDOW_HOURS)])
            ->orderBy('id')
            ->get(['id', 'order_no', 'status', 'total', 'created_at']);
    }

    /** তালিকার ছোট চিহ্ন; ঘরটা সারির লিংকের ভেতরে, তাই লিংক নয় — শুধু title-এ নম্বরগুলো */
    public static function badge(?string $numbers): string
    {
        if (! $numbers) {
            return '';
        }
        $list = implode(', ', array_map(fn ($n) => '#'.$n, explode(',', $numbers)));

        return '<span class="nr-dup" title="'.e('Same phone also ordered: '.$list).'">Duplicate?</span>';
    }
}
