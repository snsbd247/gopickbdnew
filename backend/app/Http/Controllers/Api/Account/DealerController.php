<?php

namespace App\Http\Controllers\Api\Account;

use App\Http\Controllers\Controller;
use App\Services\Wallet\WalletService;
use App\Services\Wholesale\Wholesale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** কাস্টমারের ডিলার অ্যাকাউন্ট (মডিউল wholesale, v1.27.0): অবস্থা দেখা আর আবেদন */
class DealerController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        if (! Wholesale::on()) {
            return response()->json(['data' => ['enabled' => false]]);
        }
        $c = app(WalletService::class)->customerOf($request->user());

        return response()->json(['data' => [
            'enabled' => true,
            'can_apply' => $c !== null, // OTP-যাচাই করা ফোন লাগে
            'status' => $c?->dealer_status,
            'business_name' => $c?->business_name,
            'min_order' => Wholesale::minOrder() ?: null,
        ]]);
    }

    public function apply(Request $request, Wholesale $w): JsonResponse
    {
        abort_unless(Wholesale::on(), 403);
        $data = $request->validate(['business_name' => ['required', 'string', 'min:2', 'max:150'], 'note' => ['nullable', 'string', 'max:255']]);
        $c = app(WalletService::class)->customerOf($request->user());
        if (! $c) {
            throw ValidationException::withMessages(['business_name' => 'Verify your mobile number and place one order first.']);
        }
        try {
            $w->apply($c, $data['business_name'], $data['note'] ?? null);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['business_name' => $e->getMessage()]);
        }

        return $this->show($request);
    }
}
