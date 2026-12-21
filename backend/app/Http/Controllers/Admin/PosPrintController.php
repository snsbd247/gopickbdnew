<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PosSession;
use App\Models\User;
use App\Services\Pos\PosService;
use App\Services\Settings\SettingsRepository;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/** POS-এর রসিদ (থার্মাল ৮০/৫৮mm) আর শিফটের Z-রিপোর্ট */
class PosPrintController extends Controller
{
    private function guard(Request $r): User
    {
        $u = $r->user();
        abort_unless($u && $u->canAccessPanel(Filament::getPanel('admin')) && PosService::on()
            && (\App\Support\Permissions::allows($u, 'pos') || \App\Support\Permissions::allows($u, 'pos_shifts') || \App\Support\Permissions::allows($u, 'orders')), 403);

        return $u;
    }

    /** দোকানের তথ্য; Multi-branch-এ শাখার রসিদের ঠিকানা/ফোন (Head office ছাড়া) */
    public static function shopInfo(SettingsRepository $s, ?int $branchId = null): array
    {
        $b = $branchId && \App\Support\Branches::enabled() ? \App\Models\Branch::find($branchId) : null;
        $b = $b && ! $b->is_head_office ? $b : null;

        return [
            'name' => \App\Support\Brand::name(),
            'logo' => (string) $s->get(PosService::SHOW_LOGO, '1') !== '0' ? \App\Support\Brand::logo() : null,
            'address' => $b ? ($b->invoice_note ?: $b->address ?: $s->get('general.address_en')) : $s->get('general.address_en'),
            'phone' => $b?->phone ?: $s->get('general.phone'),
            'paper' => (string) $s->get(PosService::PAPER, '80') === '58' ? 58 : 80,
            'footer' => (string) $s->get(PosService::FOOTER, 'Thank you for shopping with us!'),
        ];
    }

    private function shop(SettingsRepository $s, ?int $branchId = null): array
    {
        return self::shopInfo($s, $branchId);
    }

    public function receipt(Request $r, SettingsRepository $s, Order $order)
    {
        $u = $this->guard($r);
        abort_unless($order->source === Order::SOURCE_POS, 404);
        // ক্যাশিয়ার শুধু নিজের বিক্রির রসিদ
        abort_unless(\App\Support\Permissions::allows($u, 'orders') || \App\Support\Permissions::allows($u, 'pos_shifts') || $order->created_by === $u->id, 403);
        $order->load(['items', 'orderPayments', 'posSession.terminal', 'creator']);

        return response()->view('print.pos-receipt', [
            'o' => $order, 'shop' => $this->shop($s, $order->branch_id), 'walkIn' => $order->phone === PosService::WALK_IN_PHONE,
            // ?auto=1 — POS স্ক্রিনের লুকানো ফ্রেম থেকে: সেটিং অনুযায়ী কপি, প্রিন্ট শেষে কিছু দেখায় না
            'auto' => $r->boolean('auto'),
            'copies' => $r->boolean('auto') && (string) $s->get(PosService::COPIES, '1') === '2' ? 2 : 1,
            'barcode' => \App\Support\Barcode128::svg($order->order_no, 40, 2),
        ]);
    }

    /** একই POS বিক্রি A4 ইনভয়েসে (সাধারণ প্রিন্টার) — রসিদের মতোই অনুমতি (মালিকের অনুরোধ 2026-12-04) */
    public function invoice(Request $r, SettingsRepository $s, Order $order)
    {
        $u = $this->guard($r);
        abort_unless($order->source === Order::SOURCE_POS, 404);
        abort_unless(\App\Support\Permissions::allows($u, 'orders') || \App\Support\Permissions::allows($u, 'pos_shifts') || $order->created_by === $u->id, 403);
        $order->load(['items', 'deliveryZone', 'orderPayments', 'posSession.terminal', 'creator']);

        return response()->view('invoices.print', [
            'orders' => collect([$order]),
            'slip' => false,
            'site' => [
                'name' => \App\Support\Brand::name(),
                'logo' => \App\Support\Brand::logo(),
                'phone' => $this->shop($s, $order->branch_id)['phone'],
                'email' => $s->get('general.email'),
                'address' => $this->shop($s, $order->branch_id)['address'],
                'tagline' => $s->get('general.tagline_bn'),
            ],
        ]);
    }

    public function shift(Request $r, SettingsRepository $s, PosSession $session)
    {
        $u = $this->guard($r);
        abort_unless(\App\Support\Permissions::allows($u, 'pos_shifts') || $session->user_id === $u->id, 403);
        $session->load(['terminal.warehouse', 'user', 'cashMovements']);

        return response()->view('print.pos-shift', ['s' => $session, 'x' => app(PosService::class)->summary($session), 'shop' => $this->shop($s, $session->branch_id)]);
    }
}
