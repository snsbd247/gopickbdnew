<?php

namespace App\Filament\Resources\AffiliateResource\Pages;

use App\Filament\Resources\AffiliateResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Affiliate;
use App\Models\AffiliatePayout;
use App\Models\AffiliateReferral;
use App\Services\Affiliate\Affiliates;
use Filament\Actions\Action;
use Filament\Forms;
use Illuminate\Database\Eloquent\Builder;

class ListAffiliates extends \Filament\Resources\Pages\ListRecords
{
    use NrListPage;

    protected static string $resource = AffiliateResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Affiliates', 'subtitle' => 'People who share your products with their own link and earn a commission on delivered orders', 'icon' => 'heroicon-o-share', 'unit' => 'affiliates', 'search' => 'Search name, phone or code...'];
    }

    public function nrButtons(): array
    {
        return AffiliateResource::editable() ? [['label' => 'Add affiliate', 'icon' => 'heroicon-o-plus', 'action' => 'addAffiliate', 'solid' => true]] : [];
    }

    public function addAffiliateAction(): Action
    {
        return Action::make('addAffiliate')->label('Add affiliate')
            ->form([
                Forms\Components\TextInput::make('phone')->label('Mobile number')->tel()->required()->maxLength(15),
                Forms\Components\TextInput::make('name')->label('Name')->maxLength(120),
                Forms\Components\TextInput::make('rate')->label('Own commission (%)')->numeric()->minValue(0)->maxValue(50)->placeholder('Default / category'),
                Forms\Components\Select::make('payout_method')->label('Gets paid by')->options(Affiliate::PAYOUT_METHODS),
                Forms\Components\TextInput::make('payout_account')->label('Account / number')->maxLength(150),
            ])
            ->action(fn (array $data) => AffiliateResource::run(fn () => app(Affiliates::class)->add((string) $data['phone'], (string) ($data['name'] ?? ''),
                filled($data['rate'] ?? null) ? (float) $data['rate'] : null, $data['payout_method'] ?? null, $data['payout_account'] ?? null, auth()->user()), 'Affiliate added'));
    }

    public function nrCards(): array
    {
        $month = AffiliateReferral::where('created_at', '>=', now()->startOfMonth())->where('status', '!=', AffiliateReferral::CANCELLED);
        $available = (float) AffiliateReferral::where('status', AffiliateReferral::AVAILABLE)->sum('amount');
        $out = (float) AffiliatePayout::whereIn('status', [AffiliatePayout::PAID, AffiliatePayout::REQUESTED])->sum('amount');

        return [
            ['Active affiliates', Affiliate::where('status', Affiliate::APPROVED)->count(), 'green', 'heroicon-o-share', Affiliate::APPROVED],
            ['Applications waiting', Affiliate::where('status', Affiliate::PENDING)->count(), 'amber', 'heroicon-o-inbox', Affiliate::PENDING],
            ['Orders this month', $month->clone()->count().' · '.Ui::money((float) $month->clone()->sum('amount')), 'blue', 'heroicon-o-shopping-bag', null],
            ['To pay', Ui::money(max(0, $available - $out)), 'red', 'heroicon-o-banknotes', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $q->where('status', $card);
    }

    public function nrFilters(): array
    {
        return ['state' => ['All statuses', Affiliate::STATUSES]];
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->when($this->fv('state'), fn ($q, $v) => $q->where('status', $v));
    }

    public function nrSearchColumns(): array
    {
        return ['code'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->where('affiliates.code', 'like', $like)
            ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like)));
    }
}
