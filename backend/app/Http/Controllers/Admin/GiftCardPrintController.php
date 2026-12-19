<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GiftCard;
use App\Services\GiftCard\GiftCards;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** গিফট কার্ড ছাপা: A4-এ ৮টা কার্ড (দোকানের লোগো/নাম, টাকা, কোড, মেয়াদ, কীভাবে ব্যবহার) */
class GiftCardPrintController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $user->canAccessPanel(Filament::getPanel('admin'))) {
            return redirect()->guest(Filament::getPanel('admin')->getLoginUrl());
        }
        abort_unless(GiftCards::on() && \App\Support\Permissions::allows($user, 'gift_cards', 'view'), 403);

        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) $request->query('ids')))), 0, 200);
        $cards = GiftCard::whereIn('id', $ids)->orderBy('id')->get();
        abort_if($cards->isEmpty(), 404);

        return response()->view('print.gift-cards', [
            'cards' => $cards,
            'site' => ['name' => \App\Support\Brand::name(), 'logo' => \App\Support\Brand::logo(), 'url' => preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/'))],
        ]);
    }
}
