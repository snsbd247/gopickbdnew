<?php

namespace App\Filament\Resources\WalletResource\Pages;

use App\Filament\Resources\WalletResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Customer;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Wallet\WalletService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class ManageWallets extends ManageRecords
{
    use NrListPage;

    protected static string $resource = WalletResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Customer wallets', 'subtitle' => 'Store credit from refunds, cashback and goodwill — customers spend it at checkout (no cash withdrawal)', 'icon' => 'heroicon-o-wallet', 'unit' => 'wallets', 'search' => 'Search customer name or phone...'];
    }

    public function nrButtons(): array
    {
        return [['label' => 'Give credit', 'icon' => 'heroicon-o-plus', 'action' => 'giveCredit', 'solid' => true]];
    }

    /** যে কাস্টমারের এখনো ওয়ালেট নেই তাকেও ক্রেডিট দেয়া */
    public function giveCreditAction(): Action
    {
        return Action::make('giveCredit')->label('Give credit')->form([
            Forms\Components\Select::make('customer_id')->label('Customer')->required()->searchable()
                ->getSearchResultsUsing(fn (string $s) => Customer::where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")->limit(30)->get()
                    ->mapWithKeys(fn ($c) => [$c->id => $c->name.' · '.$c->phone]))
                ->getOptionLabelUsing(fn ($v) => ($c = Customer::find($v)) ? $c->name.' · '.$c->phone : null),
            Forms\Components\TextInput::make('amount')->numeric()->minValue(1)->required()->prefix('৳'),
            Forms\Components\TextInput::make('note')->label('Reason (customer can see it)')->required()->maxLength(200),
        ])->action(function (array $data) {
            try {
                app(WalletService::class)->adjust(Customer::findOrFail($data['customer_id']), (float) $data['amount'], $data['note'], auth()->user());
                Notification::make()->title('Credit added')->success()->send();
            } catch (Throwable $e) {
                Notification::make()->title($e->getMessage())->danger()->send();
            }
        });
    }

    public function nrCards(): array
    {
        $type = (new Customer)->getMorphClass();
        $m0 = now()->startOfMonth();
        $sum = fn (array $types) => (float) WalletTransaction::whereIn('type', $types)->where('created_at', '>=', $m0)
            ->whereHas('wallet', fn ($w) => $w->where('owner_type', $type))->sum('amount');

        return [
            ['Total credit owed', Ui::money((float) Wallet::where('owner_type', $type)->sum('balance')), 'pink', 'heroicon-o-wallet', null],
            ['Customers with credit', Wallet::where('owner_type', $type)->where('balance', '>', 0)->count(), 'blue', 'heroicon-o-user-group', 'positive'],
            ['Refunded (month)', Ui::money($sum(['refund'])), 'purple', 'heroicon-o-arrow-uturn-left', null],
            ['Cashback (month)', Ui::money($sum(['cashback'])), 'green', 'heroicon-o-gift', null],
            ['Spent (month)', Ui::money(-$sum(['order_payment'])), 'amber', 'heroicon-o-shopping-cart', null],
            ['Cashback rate', WalletService::cashbackPercent().'%', 'red', 'heroicon-o-percent-badge', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $card === 'positive' ? $q->where('balance', '>', 0) : $q;
    }

    public function nrSearchColumns(): array
    {
        return ['owner_id'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->whereIn('owner_id', Customer::where('name', 'like', $like)->orWhere('phone', 'like', $like)->select('id'));
    }
}
