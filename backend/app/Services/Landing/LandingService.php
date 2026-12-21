<?php

namespace App\Services\Landing;

use App\Models\DeliveryZone;
use App\Models\LandingPage;
use App\Models\ProductVariant;
use App\Services\Order\CheckoutException;
use Illuminate\Support\Facades\Storage;

/**
 * ল্যান্ডিং পেজের পাবলিক ডাটা আর অফার-দামের হিসাব।
 * দাম সবসময় এখানে (সার্ভারে) ঠিক হয় — ক্লায়েন্ট শুধু প্যাকেজ নম্বর/পরিমাণ/ভ্যারিয়েন্ট পাঠায়।
 */
class LandingService
{
    public const MAX_QTY = 10;

    public function payload(LandingPage $page): array
    {
        app()->setLocale($page->locale);
        $product = $page->product()->with(['images', 'variants'])->first();
        $url = fn (?string $path) => $path ? Storage::disk('public')->url($path) : null;

        $sections = collect(LandingPage::heroImages($page->sections) ?? [])
            ->filter(fn ($s) => in_array($s['type'] ?? null, LandingPage::SECTION_TYPES, true))
            ->map(function ($s) use ($url) {
                $d = $s['data'] ?? [];
                foreach (['image'] as $k) {
                    if (! empty($d[$k])) {
                        $d[$k] = $url($d[$k]);
                    }
                }
                foreach (['images', 'videos'] as $k) {
                    if (! empty($d[$k]) && is_array($d[$k])) {
                        $d[$k] = array_values(array_map($url, $d[$k]));
                    }
                }
                if (isset($d['html']) && is_string($d['html'])) {
                    $d['html'] = \App\Support\SafeHtml::clean($d['html']);
                }
                if (($s['type'] ?? '') === 'video' || ! empty($d['video_url'])) {
                    $d['embed_url'] = $this->embedUrl($d['video_url'] ?? $d['url'] ?? null);
                }

                return ['type' => $s['type'], 'data' => $d];
            })->values();

        // অর্ডার ফর্ম সেকশন না থাকলে শেষে একটা যোগ (অর্ডার নেয়া যাবেই)
        if (! $sections->contains(fn ($s) => $s['type'] === 'order_form')) {
            $sections->push(['type' => 'order_form', 'data' => []]);
        }

        $unitPrice = $page->offer_price !== null && (float) $page->offer_price > 0
            ? (float) $page->offer_price
            : $product->effectivePrice();

        return [
            'id' => $page->id,
            'slug' => $page->slug,
            'locale' => $page->locale,
            'title' => $page->seo_title ?: $page->title,
            'theme' => array_merge(['primary' => \App\Services\Theme\ThemeColors::brand(), 'accent' => app(\App\Services\Theme\ThemeColors::class)->all()['hero']], array_filter($page->theme ?? [])),
            'countdown_ends_at' => $page->countdown_ends_at?->toIso8601String(),
            'pixel_id' => $page->pixel_id,
            'free_delivery' => $page->free_delivery,
            'require_advance' => $page->require_advance || $product->require_advance,
            'bkash_enabled' => app(\App\Services\Payment\BkashClient::class)->enabled(),
            // মডিউল more_gateways: চালু থাকা SSLCommerz / Nagad
            'gateways' => array_values(array_intersect(app(\App\Services\Payment\OnlinePayments::class)->methods(), \App\Services\Payment\OnlinePayments::GATEWAYS)),
            'sections' => $sections,
            'packages' => $page->cleanPackages(),
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'image' => $url($product->images->first()?->path),
                'images' => $product->images->map(fn ($i) => $url($i->path))->values(),
                'regular_price' => (float) $product->price,
                'unit_price' => $unitPrice,
                'in_stock' => $product->totalStock() > 0,
                'has_variants' => $product->has_variants,
                'variants' => $product->has_variants ? $product->variants->map(fn (ProductVariant $v) => [
                    'id' => $v->id,
                    'label' => collect($v->options)->filter()->implode(' / '),
                    'in_stock' => $v->stock > 0,
                ])->values() : [],
            ],
            'zones' => DeliveryZone::active()->get()->map(fn (DeliveryZone $z) => [
                'id' => $z->id, 'name' => $z->name, 'charge' => (float) $z->charge,
                'free_above' => $z->free_above !== null ? (float) $z->free_above : null,
            ]),
        ];
    }

    /**
     * অর্ডারের আইটেম + সার্ভার-সাইড দাম।
     *
     * @return array{items: array, overrides: array, free_delivery: bool, package: ?array}
     */
    public function pricing(LandingPage $page, ?int $packageIndex, ?int $qty, ?int $variantId): array
    {
        $product = $page->product;
        $packages = $page->cleanPackages();
        $key = $product->id.'-'.($variantId ?? 0);

        if ($packages) {
            if ($packageIndex === null || ! isset($packages[$packageIndex])) {
                throw new CheckoutException('package', __('landing.choose_package'));
            }
            $pkg = $packages[$packageIndex];
            $qty = $pkg['qty'];
            $override = ['unit_price' => round($pkg['price'] / $qty, 2), 'line_total' => $pkg['price']];
            $free = $page->free_delivery || $pkg['free_delivery'];
        } else {
            $pkg = null;
            $qty = max(1, min(self::MAX_QTY, (int) ($qty ?: 1)));
            $override = $page->offer_price !== null && (float) $page->offer_price > 0
                ? ['unit_price' => (float) $page->offer_price]
                : null;
            $free = $page->free_delivery;
        }

        return [
            'items' => [['product_id' => $product->id, 'variant_id' => $variantId, 'qty' => $qty]],
            'overrides' => $override ? [$key => $override] : [],
            'free_delivery' => $free,
            'package' => $pkg,
        ];
    }

    /** শুধু YouTube আর Facebook ভিডিও এমবেড করা যাবে */
    public function embedUrl(?string $url): ?string
    {
        if (! $url) {
            return null;
        }
        if (preg_match('~(?:youtube\.com/(?:watch\?v=|shorts/|embed/)|youtu\.be/)([A-Za-z0-9_-]{6,20})~', $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1];
        }
        if (preg_match('~^https://(www\.|web\.|m\.)?facebook\.com/~', $url) || preg_match('~^https://fb\.watch/~', $url)) {
            return 'https://www.facebook.com/plugins/video.php?href='.rawurlencode($url).'&show_text=false';
        }

        return null;
    }
}
