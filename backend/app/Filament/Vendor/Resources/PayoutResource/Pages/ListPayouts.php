<?php

namespace App\Filament\Vendor\Resources\PayoutResource\Pages;

use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Filament\Vendor\CurrentVendor;
use App\Filament\Vendor\Resources\PayoutResource;
use App\Models\VendorPayout;
use App\Services\Marketplace\VendorService;
use App\Services\Wallet\WalletService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class ListPayouts extends ListRecords
{
    use NrListPage;

    protected static string $resource = PayoutResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Wallet & withdraw', 'subtitle' => 'Your settled earnings. Ask to withdraw — the shop sends it to your bKash/Nagad/bank.', 'icon' => 'heroicon-o-wallet', 'unit' => 'withdrawals', 'search' => 'Search no. or TrxID...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Wallet history', 'icon' => 'heroicon-o-queue-list', 'action' => 'history'],
            ['label' => 'Withdraw', 'icon' => 'heroicon-o-arrow-up-tray', 'action' => 'withdraw', 'solid' => true],
        ];
    }

    public function withdrawAction(): Action
    {
        $svc = app(VendorService::class);
        $v = CurrentVendor::get();

        return Action::make('withdraw')->label('Withdraw')
            ->modalDescription(fn () => 'Available: '.Ui::money($v ? $svc->available($v) : 0).' · Minimum: '.Ui::money($svc->minPayout())
                .' · To: '.($v?->payout_method ? ($v->payout_method.' '.$v->payout_account) : 'add it in Shop profile'))
            ->form([
                Forms\Components\TextInput::make('amount')->numeric()->required()->minValue(1)->prefix('৳')
                    ->default(fn () => $v ? max(0, $svc->available($v)) : 0),
                Forms\Components\TextInput::make('note')->maxLength(200),
            ])
            ->action(function (array $data) use ($svc, $v) {
                try {
                    $p = $svc->requestPayout($v, (float) $data['amount'], $data['note'] ?? null);
                    Notification::make()->title('Request '.$p->payout_no.' sent — the shop will pay it')->success()->send();
                } catch (Throwable $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public function historyAction(): Action
    {
        return Action::make('history')->label('Wallet history')->modalSubmitAction(false)->modalCancelActionLabel('Close')
            ->modalContent(function () {
                $w = app(WalletService::class)->walletFor(CurrentVendor::get());

                return view('filament.partials.wallet-history', ['w' => $w, 'tx' => $w->transactions()->latest('id')->limit(100)->get(),
                    'statement' => route('marketplace.statement', ['vendor' => CurrentVendor::id()])]);
            });
    }

    public function nrCards(): array
    {
        $v = CurrentVendor::get();
        $svc = app(VendorService::class);
        $mine = fn () => VendorPayout::where('vendor_id', CurrentVendor::id());

        return [
            ['Wallet balance', Ui::money($v ? $svc->available($v) : 0), 'green', 'heroicon-o-wallet', null],
            ['Waiting (holding)', Ui::money($v ? $svc->pendingEarnings($v) : 0), 'amber', 'heroicon-o-clock', null],
            ['Requested', Ui::money((float) $mine()->where('status', 'requested')->sum('amount')), 'blue', 'heroicon-o-paper-airplane', 'requested'],
            ['Paid to you', Ui::money((float) $mine()->where('status', 'paid')->sum('amount')), 'purple', 'heroicon-o-banknotes', 'paid'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return array_key_exists($card, VendorPayout::STATUSES) ? $q->where('status', $card) : $q;
    }

    public function nrSearchColumns(): array
    {
        return ['payout_no', 'reference'];
    }
}
