<?php

namespace App\Services\Wholesale;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Pos\PosService;
use App\Services\Settings\SettingsRepository;
use App\Services\Wallet\WalletService;
use App\Support\Modules;
use App\Support\Phone;
use Filament\Notifications\Notification;
use RuntimeException;

/**
 * Wholesale & dealer (মডিউল `wholesale`, plan.md §১৪.জ-৫, v1.27.0)।
 *
 * - ডিলার = অনুমোদিত কাস্টমার (`customers.dealer_status = approved`)। কাস্টমার অ্যাকাউন্ট থেকে আবেদন করেন, অ্যাডমিন অনুমোদন দেন
 *   (বা অ্যাডমিন সরাসরি যোগ করেন)।
 * - ডিলারের দাম (সবসময় সার্ভারে): ভ্যারিয়েন্টের `wholesale_price` → পণ্যের `wholesale_price` → সেটিংয়ের ডিফল্ট % ছাড়;
 *   কোনোটা না থাকলে খুচরা দাম। লাইনের পরিমাণ `wholesale_min_qty`-এর কম হলে খুচরা দাম। কখনো খুচরার বেশি নয়।
 * - কে ডিলারের দাম পায়: ওয়েবসাইটে শুধু লগইন করা ডিলার (OTP-যাচাই করা ফোন — অন্যের নম্বর লিখে দাম নেয়া যায় না);
 *   POS আর স্টাফের অর্ডারে ফোন নম্বর দিয়ে (স্টাফ বিশ্বাসযোগ্য); ল্যান্ডিং পেজে কখনো নয় (সেখানে অফারের দাম)।
 * - বাকির সীমা (`credit_limit`): POS-এ বাকি বিক্রিতে আগের বাকি + নতুন বাকি সীমা ছাড়ালে আটকায়।
 */
class Wholesale
{
    public const MODULE = 'wholesale';

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    public const STATUSES = [self::PENDING => 'Waiting', self::APPROVED => 'Dealer', self::REJECTED => 'Not approved'];

    public const DISCOUNT = 'wholesale.discount';     // দাম না দেয়া পণ্যে ডিলারের ডিফল্ট % ছাড় (খালি/০ = নেই)

    public const MIN_ORDER = 'wholesale.min_order';   // ওয়েবসাইটে ডিলারের সর্বনিম্ন অর্ডার (খুচরার সর্বনিম্নের বদলে)

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE);
    }

    public static function isDealer(?Customer $c): bool
    {
        return $c !== null && $c->dealer_status === self::APPROVED && static::on();
    }

    public static function dealerByPhone(?string $phone): ?Customer
    {
        $p = $phone ? Phone::normalize($phone) : null;
        if (! $p || ! static::on()) {
            return null;
        }
        $c = Customer::where('phone', $p)->first();

        return static::isDealer($c) ? $c : null;
    }

    /** লগইন করা কাস্টমার অ্যাকাউন্ট ডিলার কিনা (OTP-যাচাই করা নিজের ফোনের রেকর্ড) */
    public static function dealerForUser(?User $u): ?Customer
    {
        if (! $u || ! static::on() || $u->type !== User::TYPE_CUSTOMER || ! $u->is_active) {
            return null;
        }
        $c = app(WalletService::class)->customerOf($u);

        return static::isDealer($c) ? $c : null;
    }

    /** অর্ডারের সোর্স অনুযায়ী ডিলারের দাম খাটবে কিনা */
    public static function forOrder(string $source, ?string $phone, ?int $userId): bool
    {
        if (! static::on()) {
            return false;
        }

        return match ($source) {
            Order::SOURCE_LANDING => false,
            Order::SOURCE_WEBSITE, Order::SOURCE_SUBSCRIPTION => $userId && static::dealerForUser(User::find($userId)) !== null,
            default => static::dealerByPhone($phone) !== null, // ফোন/WhatsApp/Facebook/Admin/POS — স্টাফ লিখছে
        };
    }

    public static function discountPercent(): float
    {
        return max(0, min(90, (float) app(SettingsRepository::class)->get(self::DISCOUNT, 0)));
    }

    public static function minOrder(): float
    {
        return max(0, (float) app(SettingsRepository::class)->get(self::MIN_ORDER, 0));
    }

    /** ডিলারের একক দাম; null = খাটে না (দাম নেই বা পরিমাণ কম) */
    public static function unitPrice(Product $p, ?ProductVariant $v, float $qty, ?float $retail = null): ?float
    {
        $retail ??= $v ? $v->effectivePrice() : $p->effectivePrice();
        $min = (float) ($p->wholesale_min_qty ?: 0);
        if ($min > 0 && $qty + 0.0005 < $min) {
            return null;
        }
        $w = $v?->wholesale_price !== null && $v?->wholesale_price !== '' ? (float) $v->wholesale_price
            : ($p->wholesale_price !== null && $p->wholesale_price !== '' ? (float) $p->wholesale_price : null);
        if ($w === null && ($pct = static::discountPercent()) > 0) {
            $w = round($retail * (1 - $pct / 100), 2);
        }
        if ($w === null || $w <= 0 || $w >= $retail) {
            return null;
        }

        return round($w, 2);
    }

    // ---------------------------------------------------------------- আবেদন ও অনুমোদন

    public function apply(Customer $c, string $business, ?string $note): void
    {
        if (! static::on()) {
            throw new RuntimeException('Dealer accounts are not available.');
        }
        if ($c->dealer_status === self::APPROVED) {
            throw new RuntimeException('You are already a dealer.');
        }
        if ($c->dealer_status === self::PENDING) {
            throw new RuntimeException('Your application is being checked.');
        }
        $c->update(['dealer_status' => self::PENDING, 'business_name' => mb_substr(trim($business), 0, 150),
            'dealer_note' => $note ? mb_substr(trim($note), 0, 255) : null, 'dealer_applied_at' => now()]);
        $staff = User::where('type', User::TYPE_ADMIN)->where('is_active', true)->get()
            ->filter(fn (User $u) => \App\Support\Permissions::allows($u, 'dealers', 'edit'));
        if ($staff->isNotEmpty()) {
            rescue(fn () => Notification::make()->title('New dealer application')->body($c->name.' · '.$c->business_name.' · '.$c->phone)
                ->icon('heroicon-o-building-storefront')->iconColor('warning')
                ->actions([\Filament\Notifications\Actions\Action::make('view')->label('Review')
                    ->url(\App\Filament\Resources\DealerResource::getUrl().'?card=pending')->markAsRead()])
                ->sendToDatabase($staff), report: true);
        }
    }

    public function approve(Customer $c, ?float $creditLimit = null): void
    {
        $c->update(['dealer_status' => self::APPROVED, 'dealer_approved_at' => now(), 'credit_limit' => $creditLimit]);
    }

    public function reject(Customer $c, ?string $reason = null): void
    {
        $c->update(['dealer_status' => self::REJECTED, 'dealer_note' => $reason ? mb_substr($reason, 0, 255) : $c->dealer_note]);
    }

    /** স্টাফ সরাসরি ডিলার যোগ করেন (ফোনে) */
    public function add(string $phone, string $name, string $business, ?float $creditLimit): Customer
    {
        $p = Phone::normalize($phone);
        if (! $p || ! preg_match('/^01\d{9}$/', $p)) {
            throw new RuntimeException('Enter a valid mobile number.');
        }
        $c = Customer::firstOrCreate(['phone' => $p], ['name' => trim($name) ?: 'Customer']);
        $c->update(['business_name' => mb_substr(trim($business), 0, 150) ?: $c->business_name, 'dealer_applied_at' => $c->dealer_applied_at ?? now()]);
        $this->approve($c, $creditLimit);

        return $c;
    }

    /** POS-এ বাকি বিক্রির আগে: সীমা ছাড়ালে কারণ, নইলে null */
    public static function creditProblem(Customer $c, float $newDue): ?string
    {
        if (! static::isDealer($c) || $c->credit_limit === null || $newDue <= 0) {
            return null;
        }
        $limit = (float) $c->credit_limit;
        $now = PosService::customerDue($c);
        if ($now + $newDue > $limit + 0.001) {
            return 'Credit limit ৳'.number_format($limit, 0).' — this dealer already owes ৳'.number_format($now, 0).'. Take at least ৳'.number_format($now + $newDue - $limit, 0).' more now.';
        }

        return null;
    }
}
