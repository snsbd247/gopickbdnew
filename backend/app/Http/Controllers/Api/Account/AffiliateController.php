<?php

namespace App\Http\Controllers\Api\Account;

use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\AffiliatePayout;
use App\Models\AffiliateReferral;
use App\Services\Affiliate\Affiliates;
use App\Services\Wallet\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** কাস্টমারের affiliate প্যানেল (মডিউল affiliate, v1.44.0): অবস্থা, আবেদন, টাকার অ্যাকাউন্ট, টাকা তোলা */
class AffiliateController extends Controller
{
    public function click(Request $request, Affiliates $aff): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        return response()->json(['ok' => Affiliates::on() && $aff->click($request->string('code'))]);
    }

    private function mine(Request $request): ?Affiliate
    {
        $c = app(WalletService::class)->customerOf($request->user());

        return $c ? Affiliate::where('customer_id', $c->id)->first() : null;
    }

    public function show(Request $request, Affiliates $aff): JsonResponse
    {
        if (! Affiliates::on()) {
            return response()->json(['data' => ['enabled' => false]]);
        }
        $c = app(WalletService::class)->customerOf($request->user());
        $a = $c ? Affiliate::where('customer_id', $c->id)->first() : null;
        $base = ['enabled' => true, 'can_apply' => $c !== null, 'status' => $a?->status, 'min_payout' => Affiliates::minPayout(),
            'cookie_days' => Affiliates::cookieDays(), 'hold_days' => Affiliates::holdDays(), 'methods' => Affiliate::PAYOUT_METHODS];
        if (! $a || $a->status !== Affiliate::APPROVED) {
            return response()->json(['data' => $base]);
        }

        return response()->json(['data' => $base + [
            'code' => $a->code,
            'rate' => $a->rate !== null ? (float) $a->rate : Affiliates::defaultRate(),
            'payout_method' => $a->payout_method,
            'payout_account' => $a->payout_account,
            'stats' => $aff->stats($a),
            'referrals' => $a->referrals()->with('order:id,order_no,created_at')->latest('id')->limit(30)->get()->map(fn (AffiliateReferral $r) => [
                'order_no' => $r->order?->order_no, 'date' => $r->created_at?->toDateString(), 'amount' => (float) $r->amount,
                'status' => $r->status, 'status_label' => AffiliateReferral::STATUSES[$r->status] ?? $r->status,
            ]),
            'payouts' => $a->payouts()->latest('id')->limit(20)->get()->map(fn (AffiliatePayout $p) => [
                'date' => ($p->paid_at ?? $p->created_at)?->toDateString(), 'amount' => (float) $p->amount, 'method' => AffiliatePayout::METHODS[$p->method] ?? $p->method,
                'status' => $p->status, 'status_label' => AffiliatePayout::STATUSES[$p->status] ?? $p->status, 'reference' => $p->reference, 'note' => $p->note,
            ]),
        ]]);
    }

    private function accountRules(): array
    {
        return ['payout_method' => ['required', 'in:'.implode(',', array_keys(Affiliate::PAYOUT_METHODS))], 'payout_account' => ['required', 'string', 'min:5', 'max:150']];
    }

    public function apply(Request $request, Affiliates $aff): JsonResponse
    {
        abort_unless(Affiliates::on(), 403);
        $data = $request->validate($this->accountRules() + ['note' => ['nullable', 'string', 'max:255']]);
        $c = app(WalletService::class)->customerOf($request->user());
        if (! $c) {
            throw ValidationException::withMessages(['payout_account' => 'Verify your mobile number and place one order first.']);
        }
        try {
            $aff->apply($c, $data['payout_method'], $data['payout_account'], $data['note'] ?? null);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['payout_account' => $e->getMessage()]);
        }

        return $this->show($request, $aff);
    }

    public function account(Request $request, Affiliates $aff): JsonResponse
    {
        abort_unless(Affiliates::on(), 403);
        $data = $request->validate($this->accountRules());
        $a = $this->mine($request);
        abort_unless($a && $a->status === Affiliate::APPROVED, 403);
        $a->update(['payout_method' => $data['payout_method'], 'payout_account' => mb_substr(trim($data['payout_account']), 0, 150)]);

        return $this->show($request, $aff);
    }

    public function payout(Request $request, Affiliates $aff): JsonResponse
    {
        abort_unless(Affiliates::on(), 403);
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1', 'max:10000000']]);
        $a = $this->mine($request);
        abort_unless($a !== null, 403);
        try {
            $aff->requestPayout($a, (float) $data['amount']);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        return $this->show($request, $aff);
    }
}
