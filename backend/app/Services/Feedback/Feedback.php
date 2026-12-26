<?php

namespace App\Services\Feedback;

use App\Filament\Resources\FeedbackResource;
use App\Jobs\SendFeedbackSms;
use App\Models\Order;
use App\Models\OrderFeedback;
use App\Models\Review;
use App\Models\User;
use App\Services\Helpdesk\Helpdesk;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Modules;
use App\Support\Permissions;
use App\Support\SalesChannels;
use App\Sync\Node;
use Carbon\CarbonImmutable;
use Filament\Notifications\Actions\Action as NotifAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * ডেলিভারির পর রিভিউ ও ফিডব্যাক (plan.md §১৪.ট-৫): Delivered-এর X ঘণ্টা পরে একটা SMS (/r/{token}) → ১–৫ তারা, মন্তব্য, পণ্যের রিভিউ (pending)।
 * খারাপ রেটিং (১–২) → স্টাফের বেল, Helpdesk চালু থাকলে টিকিট। SMS-এর খরচ সীমিত: প্রতি অর্ডারে একবার, একই নম্বরে ৭ দিনে একবার, দিনে সর্বোচ্চ (সেটিং)।
 */
class Feedback
{
    public const MODULE = 'feedback';
    public const HOURS = 'feedback.hours';
    public const DAILY_MAX = 'feedback.daily_max';
    public const SHOP = 'feedback.shop_sales';

    /** এর চেয়ে পুরনো ডেলিভারিতে আর যায় না — মডিউল চালু করলে পুরনো কাস্টমারদের কাছে একসাথে SMS যাবে না */
    public const WINDOW_DAYS = 3;

    public const SAME_PHONE_DAYS = 7;

    public const BAD = 2;

    public function __construct(private SettingsRepository $settings) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && ! Node::isLocal();
    }

    public function hours(): int
    {
        $v = $this->settings->get(self::HOURS);

        return is_numeric($v) ? max(1, min(240, (int) $v)) : 24;
    }

    public function dailyMax(): int
    {
        $v = $this->settings->get(self::DAILY_MAX);

        return is_numeric($v) ? max(0, min(5000, (int) $v)) : 50;
    }

    public function dueQuery(): Builder
    {
        $to = now()->subHours($this->hours());

        return Order::query()->withoutGlobalScope('branch')->where('status', Order::DELIVERED)
            ->whereBetween('delivered_at', [$to->copy()->subDays(self::WINDOW_DAYS), $to])
            ->where('phone', 'regexp', '^01[3-9][0-9]{8}$')
            ->when($this->settings->get(self::SHOP) !== '1', fn ($q) => $q->whereNotIn('source', Order::COUNTER_SOURCES))
            ->whereNotIn('id', OrderFeedback::select('order_id'))
            ->whereNotIn('phone', OrderFeedback::select('phone')->where('sent_at', '>=', now()->subDays(self::SAME_PHONE_DAYS)))
            ->orderBy('delivered_at');
    }

    /** সময় হওয়া অর্ডারে SMS (শুধু সকাল ১০টা–রাত ৮টা) */
    public function run(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        if (! static::on() || $now->hour < 10 || $now->hour >= 20) {
            return 0;
        }
        $left = $this->dailyMax() - OrderFeedback::whereDate('sent_at', $now->toDateString())->count();
        if ($left <= 0) {
            return 0;
        }
        $n = 0;
        $phones = [];
        foreach ($this->dueQuery()->limit($left * 2)->get() as $o) {
            if ($n >= $left) {
                break;
            }
            if (isset($phones[$o->phone]) || $o->isDemo()) {
                continue; // একই লোকের দুই অর্ডার — একটাতেই
            }
            $phones[$o->phone] = true;
            $f = OrderFeedback::create(['order_id' => $o->id, 'customer_id' => $o->customer_id, 'phone' => $o->phone, 'token' => Str::random(12), 'sent_at' => now()]);
            SendFeedbackSms::dispatch($f->id, $this->smsText($f, $o));
            $n++;
        }

        return $n;
    }

    public function smsText(OrderFeedback $f, Order $o): string
    {
        return Brand::name().': thank you for your order '.$o->order_no.'. How did we do? Please rate us: '.url('/r/'.$f->token);
    }

    /**
     * @param  array<int, array{rating?: int|string|null, comment?: ?string}>  $products  product_id => রিভিউ
     */
    public function answer(OrderFeedback $f, int $rating, ?string $comment, array $products = []): void
    {
        DB::transaction(function () use ($f, $rating, $comment, $products) {
            $f = OrderFeedback::lockForUpdate()->findOrFail($f->id);
            if ($f->answered_at) {
                throw new RuntimeException('You have already answered. Thank you!');
            }
            $comment = trim((string) $comment);
            $f->update(['rating' => max(1, min(5, $rating)), 'comment' => $comment !== '' ? mb_substr($comment, 0, 2000) : null, 'answered_at' => now()]);
            // পণ্যের রিভিউ: শুধু এই অর্ডারের পণ্যে; অ্যাডমিন অনুমোদন না করা পর্যন্ত ওয়েবসাইটে যায় না
            if (SalesChannels::online()) {
                $ids = $f->order->items()->whereNotNull('product_id')->pluck('product_id')->unique();
                foreach ($products as $pid => $r) {
                    $stars = (int) ($r['rating'] ?? 0);
                    if ($stars >= 1 && $stars <= 5 && $ids->contains((int) $pid)) {
                        Review::create(['product_id' => (int) $pid, 'customer_id' => $f->customer_id, 'name' => $f->order->name, 'rating' => $stars,
                            'comment' => mb_substr(trim((string) ($r['comment'] ?? '')), 0, 1000), 'status' => Review::STATUS_PENDING]);
                    }
                }
            }
        });
        $f->refresh();
        if ($f->rating <= self::BAD) {
            $this->bad($f);
        }
    }

    private function bad(OrderFeedback $f): void
    {
        if (Helpdesk::on()) {
            $t = rescue(fn () => app(Helpdesk::class)->open(['name' => $f->order->name, 'phone' => $f->phone, 'subject' => 'Bad rating ('.$f->rating.'/5) for '.$f->order->order_no,
                'category' => 'order', 'body' => $f->comment ?: 'No comment.', 'order_no' => $f->order->order_no, 'priority' => 'high'], 'website'), null, report: true);
            if ($t) {
                $f->update(['ticket_id' => $t->id]);
            }
        }
        $users = User::where('type', User::TYPE_ADMIN)->where('is_active', true)->get()->filter(fn (User $u) => Permissions::allows($u, 'feedback', 'view'));
        if ($users->isNotEmpty()) {
            rescue(fn () => Notification::make()->title('Bad rating: '.$f->rating.'/5 — '.$f->order->order_no)->body(mb_substr((string) $f->comment, 0, 150) ?: $f->order->name.' · '.$f->phone)
                ->icon('heroicon-o-face-frown')->iconColor('danger')
                ->actions([NotifAction::make('view')->label('Open')->url(FeedbackResource::getUrl())->markAsRead()])->sendToDatabase($users), report: true);
        }
    }
}
