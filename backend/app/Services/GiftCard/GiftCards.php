<?php

namespace App\Services\GiftCard;

use App\Models\Customer;
use App\Models\GiftCard;
use App\Models\User;
use App\Services\Accounting\AutoPoster;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Wallet\WalletService;
use App\Support\Modules;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Gift cards & vouchers (মডিউল `gift_cards`, plan.md §১৪.জ-২, মালিক 2026-12-20)।
 *
 * - বিক্রি (is_paid): টাকা নেওয়ার সময় হিসাব → ক্যাশ/বিকাশ/ব্যাংক ডেবিট, "Gift cards sold" (দেনা) ক্রেডিট।
 * - প্রোমো ভাউচার (ফ্রি): দেওয়ার সময় হিসাব নেই; ব্যবহারে "Cashback & rewards" খরচ।
 * - ব্যবহার = পুরো টাকা কাস্টমারের Wallet-এ (`WalletService::move`, type gift_card) — এরপর Wallet-এর পুরনো নিয়মে খরচ।
 * - শুধু মূল সাইটে (টাকার জিনিস, অফলাইনে দুবার খরচ ঠেকাতে) — শাখার PC-তে বন্ধ।
 */
class GiftCards
{
    public const MODULE = 'gift_cards';

    /** কোডের অক্ষর: ভুল পড়ার মতো 0/O/1/I/L বাদ */
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public const CODE_LENGTH = 12;

    /** টাকা নেওয়ার পদ্ধতি → হিসাবের খাত */
    public const METHODS = ['cash' => 'Cash', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank / card'];

    private const METHOD_ACCOUNT = ['cash' => 'cash', 'bkash' => 'bkash', 'nagad' => 'nagad', 'bank' => 'bank'];

    public function __construct(private WalletService $wallet, private ChartOfAccounts $coa) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && WalletService::on() && ! \App\Sync\Node::isLocal();
    }

    /** কাস্টমারের লেখা কোড → সংরক্ষিত রূপ (বড় হাতের, ফাঁকা/ড্যাশ ছাড়া) */
    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $code) ?? '');
    }

    private function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < self::CODE_LENGTH; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (GiftCard::where('code', $code)->exists());

        return $code;
    }

    /**
     * কার্ড তৈরি। $data: amount, count (১–২০০), is_paid, payment_method, payment_ref, recipient_name, recipient_phone, expires_at, note।
     *
     * @return Collection<int, GiftCard>
     */
    public function issue(array $data, ?User $by): Collection
    {
        $amount = round((float) ($data['amount'] ?? 0), 2);
        $count = (int) ($data['count'] ?? 1);
        $paid = (bool) ($data['is_paid'] ?? true);
        $method = $data['payment_method'] ?? null;
        if ($amount < 1 || $amount > 1000000) {
            throw new RuntimeException('Amount must be between ৳1 and ৳10,00,000.');
        }
        if ($count < 1 || $count > 200) {
            throw new RuntimeException('Make 1 to 200 cards at a time.');
        }
        if ($paid && ! isset(self::METHODS[$method])) {
            throw new RuntimeException('Choose how the money was received.');
        }

        return DB::transaction(function () use ($data, $amount, $count, $paid, $method, $by) {
            $cards = collect();
            for ($i = 0; $i < $count; $i++) {
                $cards->push(GiftCard::create([
                    'code' => $this->newCode(), 'amount' => $amount, 'is_paid' => $paid,
                    'payment_method' => $paid ? $method : null,
                    'payment_ref' => $paid && ! empty($data['payment_ref']) ? mb_substr((string) $data['payment_ref'], 0, 100) : null,
                    'recipient_name' => ! empty($data['recipient_name']) ? mb_substr((string) $data['recipient_name'], 0, 120) : null,
                    'recipient_phone' => ! empty($data['recipient_phone']) ? (\App\Support\Phone::normalize((string) $data['recipient_phone']) ?: null) : null,
                    'note' => ! empty($data['note']) ? mb_substr((string) $data['note'], 0, 255) : null,
                    'expires_at' => $data['expires_at'] ?? null,
                    'status' => GiftCard::ACTIVE, 'created_by' => $by?->id,
                ]));
            }
            // বিক্রির টাকা: পুরোটা এক এন্ট্রিতে (ক্যাশ/বিকাশ/ব্যাংক ↔ Gift cards sold)
            if ($paid && AutoPoster::on()) {
                $total = round($amount * $count, 2);
                try {
                    app(Ledger::class)->post(now(), [
                        ['account' => $this->coa->get(self::METHOD_ACCOUNT[$method]), 'debit' => $total],
                        ['account' => $this->coa->get('gift_card_liability'), 'credit' => $total],
                    ], ['type' => 'auto', 'source' => $cards->first(), 'event' => 'gift_card.sold',
                        'narration' => 'Gift card'.($count > 1 ? 's ×'.$count : ' '.$cards->first()->pretty()).' sold']);
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            return $cards;
        });
    }

    /** কোড দিয়ে কার্ড (ভুল/অচল হলে কারণসহ RuntimeException) */
    public function find(string $code): GiftCard
    {
        $card = ($n = static::normalize($code)) !== '' ? GiftCard::where('code', $n)->first() : null;
        if (! $card) {
            throw new RuntimeException('This gift card code is not valid.');
        }

        return $card;
    }

    /** কার্ড ব্যবহার: পুরো টাকা কাস্টমারের Wallet-এ। ফেরত: কত জমা হলো */
    public function redeem(string $code, Customer $c, ?User $by = null): float
    {
        if (! static::on()) {
            throw new RuntimeException('Gift cards are not available.');
        }

        return DB::transaction(function () use ($code, $c, $by) {
            try {
                $card = GiftCard::whereKey($this->find($code)->id)->lockForUpdate()->first();
            } catch (RuntimeException $e) {
                Log::channel('security')->info('Gift card: wrong code', ['customer' => $c->id, 'ip' => request()?->ip()]);
                throw $e;
            }
            match (true) {
                $card->status === GiftCard::REDEEMED => throw new RuntimeException('This gift card has already been used.'),
                $card->status === GiftCard::DISABLED => throw new RuntimeException('This gift card is not active.'),
                $card->isExpired() => throw new RuntimeException('This gift card has expired.'),
                default => null,
            };
            $this->wallet->move($c, (float) $card->amount, 'gift_card', $card, 'Gift card '.$card->pretty(),
                $card->is_paid ? 'gift_card_liability' : 'cashback', $by);
            $card->update(['status' => GiftCard::REDEEMED, 'redeemed_at' => now(), 'redeemed_customer_id' => $c->id, 'redeemed_by' => $by?->id]);

            return (float) $card->amount;
        });
    }

    public function disable(GiftCard $card): void
    {
        if ($card->status !== GiftCard::ACTIVE) {
            throw new RuntimeException('Only an unused card can be disabled.');
        }
        $card->update(['status' => GiftCard::DISABLED]);
    }

    public function enable(GiftCard $card): void
    {
        if ($card->status !== GiftCard::DISABLED) {
            throw new RuntimeException('This card is not disabled.');
        }
        $card->update(['status' => GiftCard::ACTIVE]);
    }

    /** কার্ডের সংখ্যা: বিক্রি হয়ে এখনো ব্যবহার হয়নি (দেনা), এ মাসে ব্যবহার, প্রোমো চালু */
    public static function totals(): array
    {
        $open = GiftCard::where('status', GiftCard::ACTIVE)->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', today()));

        return [
            'unused_sold' => round((float) (clone $open)->where('is_paid', true)->sum('amount'), 2),
            'unused_count' => (clone $open)->count(),
            'used_month' => round((float) GiftCard::where('status', GiftCard::REDEEMED)->where('redeemed_at', '>=', now()->startOfMonth())->sum('amount'), 2),
            'sold_month' => round((float) GiftCard::where('is_paid', true)->where('created_at', '>=', now()->startOfMonth())->sum('amount'), 2),
        ];
    }
}
