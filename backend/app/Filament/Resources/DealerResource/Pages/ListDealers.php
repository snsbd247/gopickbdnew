<?php

namespace App\Filament\Resources\DealerResource\Pages;

use App\Filament\Resources\DealerResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Customer;
use App\Models\Order;
use App\Services\Wholesale\Wholesale;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms;
use Illuminate\Database\Eloquent\Builder;

class ListDealers extends \Filament\Resources\Pages\ListRecords
{
    use NrListPage;

    protected static string $resource = DealerResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Dealers', 'subtitle' => 'Wholesale customers get dealer prices on the website (when logged in), at the POS and on orders you create', 'icon' => 'heroicon-o-building-storefront', 'unit' => 'dealers', 'search' => 'Search business, name or phone...'];
    }

    public function nrButtons(): array
    {
        return Permissions::can('dealers', 'edit') ? [['label' => 'Add dealer', 'icon' => 'heroicon-o-plus', 'action' => 'addDealer', 'solid' => true]] : [];
    }

    public function addDealerAction(): Action
    {
        return Action::make('addDealer')->label('Add dealer')
            ->form([
                Forms\Components\TextInput::make('phone')->label('Mobile number')->tel()->required()->maxLength(15),
                Forms\Components\TextInput::make('name')->label('Contact name')->maxLength(120),
                Forms\Components\TextInput::make('business_name')->label('Business name')->required()->maxLength(150),
                Forms\Components\TextInput::make('credit_limit')->label('Credit limit (shop due)')->numeric()->minValue(0)->prefix('৳')->placeholder('No limit'),
            ])
            ->action(fn (array $data) => DealerResource::run(fn () => app(Wholesale::class)->add((string) $data['phone'], (string) ($data['name'] ?? ''), (string) $data['business_name'],
                filled($data['credit_limit'] ?? null) ? (float) $data['credit_limit'] : null), 'Dealer added'));
    }

    public function nrCards(): array
    {
        $dealerIds = Customer::where('dealer_status', Wholesale::APPROVED)->pluck('id');
        $sales = (float) Order::where('is_wholesale', true)->where('created_at', '>=', now()->startOfMonth())
            ->whereNotIn('status', [Order::CANCELLED, Order::RETURNED])->sum('total');
        $due = $dealerIds->isEmpty() ? 0.0 : (float) Customer::whereIn('id', $dealerIds)->get()->sum(fn ($c) => \App\Services\Pos\PosService::customerDue($c));

        return [
            ['Dealers', $dealerIds->count(), 'green', 'heroicon-o-building-storefront', 'approved'],
            ['Applications waiting', Customer::where('dealer_status', Wholesale::PENDING)->count(), 'amber', 'heroicon-o-inbox', 'pending'],
            ['Dealer sales this month', Ui::money($sales), 'blue', 'heroicon-o-arrow-trending-up', null],
            ['Dealers owe (shop due)', Ui::money($due), 'red', 'heroicon-o-banknotes', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $q->where('dealer_status', $card);
    }

    public function nrFilters(): array
    {
        return ['state' => ['All statuses', Wholesale::STATUSES]];
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->when($this->fv('state'), fn ($q, $v) => $q->where('dealer_status', $v));
    }

    public function nrSearchColumns(): array
    {
        return ['business_name', 'name', 'phone'];
    }
}
