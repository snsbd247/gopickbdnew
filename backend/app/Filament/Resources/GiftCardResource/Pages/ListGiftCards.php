<?php

namespace App\Filament\Resources\GiftCardResource\Pages;

use App\Filament\Resources\GiftCardResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Customer;
use App\Models\GiftCard;
use App\Services\GiftCard\GiftCards;
use App\Support\Permissions;
use App\Support\Phone;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

class ListGiftCards extends ListRecords
{
    use NrListPage;

    protected static string $resource = GiftCardResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Gift cards & vouchers', 'subtitle' => 'Sell gift cards or give free vouchers — the code adds money to the customer\'s wallet', 'icon' => 'heroicon-o-gift', 'unit' => 'cards', 'search' => 'Search code, name or phone...'];
    }

    public function nrButtons(): array
    {
        if (! Permissions::can('gift_cards', 'create')) {
            return [];
        }

        return [
            ['label' => 'Use a card for a customer', 'icon' => 'heroicon-o-wallet', 'action' => 'redeemCard'],
            ['label' => 'Make gift cards', 'icon' => 'heroicon-o-plus', 'action' => 'makeCards', 'solid' => true],
        ];
    }

    public function makeCardsAction(): Action
    {
        return Action::make('makeCards')->label('Make gift cards')->modalWidth('2xl')
            ->form([
                Forms\Components\Grid::make(2)->schema([
                    Forms\Components\TextInput::make('amount')->label('Amount per card')->numeric()->minValue(1)->maxValue(1000000)->prefix('৳')->required(),
                    Forms\Components\TextInput::make('count')->label('How many cards')->numeric()->minValue(1)->maxValue(200)->default(1)->required(),
                    Forms\Components\ToggleButtons::make('is_paid')->label('Type')->inline()->default('1')->live()->required()
                        ->options(['1' => 'Sold (money received)', '0' => 'Free voucher (promotion)']),
                    Forms\Components\Select::make('payment_method')->label('Money received by')->options(GiftCards::METHODS)->default('cash')
                        ->visible(fn (Forms\Get $get) => $get('is_paid') === '1')->required(fn (Forms\Get $get) => $get('is_paid') === '1'),
                    Forms\Components\TextInput::make('payment_ref')->label('TrxID / reference')->maxLength(100)
                        ->visible(fn (Forms\Get $get) => $get('is_paid') === '1'),
                    Forms\Components\DatePicker::make('expires_at')->label('Expires on (optional)')->native(false)->minDate(today())->displayFormat('d M Y'),
                    Forms\Components\TextInput::make('recipient_name')->label('For (name, optional)')->maxLength(120),
                    Forms\Components\TextInput::make('recipient_phone')->label('Their phone (optional)')->tel()->maxLength(15),
                    Forms\Components\TextInput::make('note')->maxLength(255)->columnSpanFull(),
                ]),
            ])
            ->action(function (array $data) {
                try {
                    $cards = app(GiftCards::class)->issue(['is_paid' => ($data['is_paid'] ?? '1') === '1'] + $data, auth()->user());
                    Notification::make()->title($cards->count().' '.($cards->count() === 1 ? 'card' : 'cards').' made')->success()
                        ->actions([\Filament\Notifications\Actions\Action::make('print')->label('Print')->button()
                            ->url(route('admin.gift-cards.print', ['ids' => $cards->pluck('id')->implode(',')]), shouldOpenInNewTab: true)])
                        ->persistent()->send();
                } catch (RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    /** কাউন্টারে/ফোনে: কার্ডের টাকা কাস্টমারের Wallet-এ (তারপর POS-এ Wallet দিয়ে দাম) */
    public function redeemCardAction(): Action
    {
        return Action::make('redeemCard')->label('Use a card for a customer')
            ->modalDescription('The card amount goes to this customer\'s wallet. They can then pay with Wallet at the POS or on the website.')
            ->form([
                Forms\Components\TextInput::make('code')->label('Gift card code')->required()->maxLength(30)->placeholder('XXXX-XXXX-XXXX'),
                Forms\Components\TextInput::make('phone')->label('Customer phone')->tel()->required()->maxLength(15),
                Forms\Components\TextInput::make('name')->label('Customer name (if new)')->maxLength(120),
            ])
            ->action(function (array $data) {
                $phone = Phone::normalize((string) $data['phone']);
                if (! $phone || ! preg_match('/^01\d{9}$/', $phone)) {
                    Notification::make()->title('Enter a valid mobile number')->danger()->send();

                    return;
                }
                try {
                    $c = Customer::firstOrCreate(['phone' => $phone], ['name' => trim((string) ($data['name'] ?? '')) ?: 'Customer']);
                    $got = app(GiftCards::class)->redeem((string) $data['code'], $c, auth()->user());
                    Notification::make()->title(Ui::money($got).' added to '.$c->name.'\'s wallet')->success()->send();
                } catch (RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public function nrCards(): array
    {
        $t = GiftCards::totals();

        return [
            ['Not used yet', $t['unused_count'], 'pink', 'heroicon-o-gift', 'active'],
            ['Sold, not used (owed)', Ui::money($t['unused_sold']), 'amber', 'heroicon-o-banknotes', 'active'],
            ['Sold this month', Ui::money($t['sold_month']), 'green', 'heroicon-o-arrow-trending-up', null],
            ['Used this month', Ui::money($t['used_month']), 'blue', 'heroicon-o-wallet', 'redeemed'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'active' => $q->where('status', GiftCard::ACTIVE)->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>=', today())),
            'expired' => $q->where('status', GiftCard::ACTIVE)->where('expires_at', '<', today()),
            default => $q->where('status', $card),
        };
    }

    public function nrFilters(): array
    {
        return [
            'state' => ['All statuses', ['active' => 'Active', 'expired' => 'Expired', 'redeemed' => 'Used', 'disabled' => 'Disabled']],
            'type' => ['All types', ['sold' => 'Sold', 'free' => 'Free voucher']],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->with(['customer:id,name,phone', 'creator:id,name']);
        if ($s = $this->fv('state')) {
            $this->nrScope($q, $s);
        }
        $q->when($this->fv('type'), fn ($q, $v) => $q->where('is_paid', $v === 'sold'));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['code', 'recipient_name', 'recipient_phone'];
    }

    /** কোড ড্যাশসহ লিখলেও খুঁজে পায় */
    public function nrSearchQuery(Builder $q, string $like): void
    {
        $code = '%'.GiftCards::normalize(trim($like, '%')).'%';
        $q->where(fn ($w) => $w->where('code', 'like', $code)->orWhere('recipient_name', 'like', $like)->orWhere('recipient_phone', 'like', $like));
    }
}
