<?php

namespace App\Filament\Resources\MemberTierResource\Pages;

use App\Filament\Resources\MemberTierResource;
use App\Filament\Support\NrListPage;
use App\Models\Customer;
use App\Models\MemberTier;
use App\Services\Membership\Membership;
use App\Services\Settings\SettingsRepository;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageMemberTiers extends ManageRecords
{
    use NrListPage;

    protected static string $resource = MemberTierResource::class;

    public function nrMeta(): array
    {
        $d = app(Membership::class)->periodDays();

        return ['title' => 'Member tiers', 'subtitle' => 'Tier by buying '.($d ? 'in the last '.$d.' days' : 'of all time').'. The discount is for shop sales, not with a coupon or offer price.', 'icon' => 'heroicon-o-star', 'unit' => 'tiers', 'search' => 'Search tier...'];
    }

    public function nrCards(): array
    {
        return [
            ['Members', Customer::whereNotNull('member_no')->count(), 'pink', 'heroicon-o-users', null],
            ['No tier yet', Customer::whereNotNull('member_no')->whereNull('member_tier_id')->count(), 'amber', 'heroicon-o-user', null],
            ['Best discount', (MemberTier::orderByDesc('discount_percent')->first()?->percent() ?? '—'), 'green', 'heroicon-o-receipt-percent', null],
        ];
    }

    public function nrButtons(): array
    {
        return array_values(array_filter([
            Permissions::can('member_tiers', 'edit') ? ['label' => 'Period', 'icon' => 'heroicon-o-calendar', 'action' => 'period'] : null,
            Permissions::can('member_tiers', 'create') ? ['label' => 'Add tier', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true] : null,
        ]));
    }

    public function createAction(): CreateAction
    {
        return CreateAction::make()->modalHeading('Add tier')->after(fn () => self::again());
    }

    public function periodAction(): Action
    {
        return Action::make('period')->modalHeading('Which buying counts?')->fillForm(fn () => ['days' => (string) app(Membership::class)->periodDays()])
            ->form([Forms\Components\Select::make('days')->label('Buying of')->options(['90' => 'Last 3 months', '180' => 'Last 6 months', '365' => 'Last 1 year', '730' => 'Last 2 years', '0' => 'All time'])->required()->selectablePlaceholder(false)
                ->helperText('Returned goods and service bills are not counted. Tiers are worked out every night and after each sale.')])
            ->action(function (array $data) {
                abort_unless(Permissions::can('member_tiers', 'edit'), 403);
                app(SettingsRepository::class)->set(Membership::PERIOD, (string) max(0, (int) $data['days']));
                self::again();
                Notification::make()->title('Saved')->success()->send();
            });
    }

    /** ধাপ বা মেয়াদ বদলালে সবার ধাপ আবার */
    public static function again(): void
    {
        app(Membership::class)->refreshAll();
    }

    public function nrSearchColumns(): array
    {
        return ['name'];
    }
}
