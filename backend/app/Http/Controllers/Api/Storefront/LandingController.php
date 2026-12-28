<?php

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Models\LandingPage;
use App\Models\LandingPageVisit;
use App\Models\Order;
use App\Services\Landing\LandingService;
use App\Services\Order\CheckoutException;
use App\Services\Order\OrderService;
use App\Services\Order\PriceCalculator;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** ল্যান্ডিং পেজের API — স্টোরের প্রোডাক্ট API থেকে আলাদা */
class LandingController extends Controller
{
    public function __construct(private LandingService $landing) {}

    private function find(Request $request, string $slug): LandingPage
    {
        $page = LandingPage::where('slug', $slug)->with('product')->firstOrFail();

        $isPreview = $request->query('preview') && hash_equals($page->previewToken(), (string) $request->query('preview'));
        abort_unless($page->status === LandingPage::PUBLISHED || $isPreview, 404);
        abort_if($page->product === null || $page->product->trashed(), 404);

        return $page;
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        return response()->json(['data' => $this->landing->payload($this->find($request, $slug))]);
    }

    /** দিনে একটা সেশনে একবার (ক্লায়েন্ট sessionStorage দিয়ে নিশ্চিত করে); রেট লিমিটেড */
    public function visit(Request $request, string $slug): JsonResponse
    {
        $page = $this->find($request, $slug);
        if ($page->status === LandingPage::PUBLISHED) {
            LandingPageVisit::hit($page->id);
        }

        return response()->json(['ok' => true]);
    }

    public function quote(Request $request, string $slug, PriceCalculator $calc): JsonResponse
    {
        $page = $this->find($request, $slug);
        app()->setLocale($page->locale);
        $data = $request->validate($this->orderRules(false));

        try {
            $p = $this->landing->pricing($page, $data['package'] ?? null, $data['qty'] ?? null, $data['variant_id'] ?? null);
        } catch (CheckoutException $e) {
            throw ValidationException::withMessages([$e->field => $e->getMessage()]);
        }

        $q = $calc->quote($p['items'], $data['delivery_zone_id'] ?? null, null, null, false, $p['overrides'], $p['free_delivery'],
            warehouses: \App\Support\Branches::stockWarehouses(\App\Models\Order::SOURCE_LANDING));

        return response()->json([
            'qty' => $p['items'][0]['qty'],
            'subtotal' => $q['subtotal'],
            'delivery_charge' => $q['delivery_charge'],
            'vat' => $q['vat'],
            'vat_inclusive' => $q['vat_inclusive'],
            'total' => $q['total'],
            'free_delivery' => $p['free_delivery'],
            'errors' => (object) $q['errors'],
        ]);
    }

    public function order(Request $request, string $slug, OrderService $orders, \App\Services\Order\OrderPlacement $placement): JsonResponse
    {
        $page = $this->find($request, $slug);
        abort_unless($page->status === LandingPage::PUBLISHED, 404); // প্রিভিউ থেকে আসল অর্ডার নয়
        app()->setLocale($page->locale);
        CheckoutController::trimAdTags($request);
        $data = $request->validate($this->orderRules(true));

        try {
            $p = $this->landing->pricing($page, $data['package'] ?? null, $data['qty'] ?? null, $data['variant_id'] ?? null);
            $order = $orders->place([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'address' => $data['address'],
                'delivery_zone_id' => $data['delivery_zone_id'],
                'note' => trim(($p['package'] ? 'Package: '.$p['package']['label'].'. ' : '').($data['note'] ?? '')) ?: null,
                'payment_method' => in_array($data['payment_method'] ?? 'cod', $placement->onlineMethods(), true) ? $data['payment_method'] : 'cod',
                'items' => $p['items'],
            ], Order::SOURCE_LANDING, [
                'landing_page_id' => $page->id,
                'price_overrides' => $p['overrides'],
                'free_delivery' => $p['free_delivery'],
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'locale' => $page->locale,
                'require_advance' => $page->require_advance,
                'bkash_enabled' => $placement->bkashEnabled(),
                'fbp' => $request->cookie('_fbp'),
                'fbc' => $request->cookie('_fbc'),
            ] + array_intersect_key($data, array_flip(['request_key', 'utm_source', 'utm_medium', 'utm_campaign', 'fbclid', 'ref', 'ref_at'])));
        } catch (CheckoutException $e) {
            throw ValidationException::withMessages([$e->field => $e->getMessage()]);
        }

        return response()->json([
            'order_no' => $order->order_no,
            'token' => $order->publicToken(),
            'total' => (float) $order->total,
        ] + $placement->afterPlaced($order), 201);
    }

    private function orderRules(bool $full): array
    {
        $rules = [
            'package' => ['nullable', 'integer', 'min:0'],
            'qty' => ['nullable', 'integer', 'min:1', 'max:'.LandingService::MAX_QTY],
            'variant_id' => ['nullable', 'integer'],
            'delivery_zone_id' => [$full ? 'required' : 'nullable', 'integer'],
        ];

        if ($full) {
            $rules += [
                'name' => ['required', 'string', 'min:2', 'max:120'],
                'phone' => ['required', 'string', 'max:20'],
                'address' => ['required', 'string', 'min:8', 'max:500'],
                'note' => ['nullable', 'string', 'max:300'],
                'payment_method' => ['nullable', 'in:cod,bkash,sslcommerz,nagad'],
                'website' => ['nullable', 'max:0'],
                'utm_source' => ['nullable', 'string', 'max:100'],
                'utm_medium' => ['nullable', 'string', 'max:100'],
                'utm_campaign' => ['nullable', 'string', 'max:100'],
                'fbclid' => ['nullable', 'string', 'max:255'],
                'ref' => ['nullable', 'string', 'max:20'],
                'ref_at' => ['nullable', 'integer'],
                'request_key' => ['nullable', 'string', 'max:64', 'alpha_num'],
            ];
        }

        return $rules;
    }

    /** নম্বর লিখে চলে গেলে ড্রাফট সেভ (ওয়েবসাইট চেকআউট ও ল্যান্ডিং পেজ দুটোর জন্য) */
    public function incomplete(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:500'],
            'items' => ['nullable', 'array', 'max:30'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.qty' => ['required', 'numeric', 'min:0.001', 'max:999'], // ওজনের পণ্য: 0.5 kg
            'items.*.name' => ['nullable', 'string', 'max:255'],
            'landing_slug' => ['nullable', 'string', 'max:191'],
            'website' => ['nullable', 'max:0'],
        ]);

        $phone = Phone::normalize($data['phone']);
        if (! $phone) {
            return response()->json(['ok' => false], 202); // ভুল নম্বর চুপচাপ বাদ
        }

        // ইতিমধ্যে অর্ডার হয়ে গেলে নতুন ড্রাফট নয়
        if (Order::where('phone', $phone)->where('created_at', '>=', now()->subHour())->exists()) {
            return response()->json(['ok' => true]);
        }

        $page = ! empty($data['landing_slug']) ? LandingPage::where('slug', $data['landing_slug'])->first() : null;

        \App\Models\IncompleteOrder::updateOrCreate(
            [
                'phone' => $phone,
                'landing_page_id' => $page?->id,
                'status' => \App\Models\IncompleteOrder::NEW,
            ],
            [
                'name' => $data['name'] ?? null,
                'address' => $data['address'] ?? null,
                'cart' => $data['items'] ?? null,
                'source' => $page ? 'landing_page' : 'website',
                'ip' => $request->ip(),
            ],
        );

        return response()->json(['ok' => true]);
    }
}
