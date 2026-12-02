<?php

namespace App\Filament\Pages;

use App\Services\Marketplace\CommissionService;
use App\Services\Marketplace\VendorService;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\HtmlString;

/** মার্কেটপ্লেসের সেটিং (ফেজ ১৫): ডিফল্ট কমিশন, হোল্ডের দিন, সর্বনিম্ন তোলা, রেজিস্ট্রেশন খোলা/বন্ধ */
class MarketplaceSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-8-tooth';
    protected static ?string $title = 'Marketplace settings';
    protected static ?string $slug = 'marketplace/settings';
    protected static string $view = 'filament.pages.general-settings';
    protected static bool $shouldRegisterNavigation = false;

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Modules::enabled('multivendor') && (bool) auth()->user()?->isSuperAdmin();
    }

    public function mount(SettingsRepository $s): void
    {
        $this->form->fill([
            'commission_type' => $s->get(CommissionService::DEFAULT_TYPE, 'percent'),
            'commission_value' => $s->get(CommissionService::DEFAULT_VALUE, 0),
            'settle_days' => (int) $s->get(VendorService::SETTLE_DAYS, 7),
            'min_payout' => $s->get(VendorService::MIN_PAYOUT, 0),
            'registration' => (string) $s->get(VendorService::REGISTRATION, '1') !== '0',
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Default commission')
                ->description('Used when the product, its category and the vendor have no rate of their own. Order of use: product → category → vendor → this default.')
                ->columns(2)->schema([
                    Forms\Components\Select::make('commission_type')->label('Type')->options(CommissionService::TYPES)->required(),
                    Forms\Components\TextInput::make('commission_value')->label('Rate')->numeric()->minValue(0)->required()
                        ->helperText('Percent: e.g. 10 = 10% of the item price. Fixed: ৳ per piece sold.'),
                ]),
            Forms\Components\Section::make('Vendor money')->columns(2)->schema([
                Forms\Components\TextInput::make('settle_days')->label('Holding days after delivery')->numeric()->minValue(0)->maxValue(90)->required()
                    ->helperText('Earnings wait this many days (for returns) before moving to the vendor wallet. 0 = at once.'),
                Forms\Components\TextInput::make('min_payout')->label('Minimum withdrawal')->numeric()->minValue(0)->prefix('৳')->required(),
            ]),
            Forms\Components\Section::make('Sign-up')->schema([
                Forms\Components\Toggle::make('registration')->label('Anyone can apply to sell')
                    ->helperText(new HtmlString('Sign-up page: <b>'.e(url('/vendor/register')).'</b> — you approve each new vendor. Off: only you can add vendors.')),
            ]),
        ]);
    }

    public function save(SettingsRepository $s): void
    {
        $d = $this->form->getState();
        $s->set(CommissionService::DEFAULT_TYPE, $d['commission_type']);
        $s->set(CommissionService::DEFAULT_VALUE, (string) (float) $d['commission_value']);
        $s->set(VendorService::SETTLE_DAYS, (string) (int) $d['settle_days']);
        $s->set(VendorService::MIN_PAYOUT, (string) (float) $d['min_payout']);
        $s->set(VendorService::REGISTRATION, $d['registration'] ? '1' : '0');
        Notification::make()->title('Marketplace settings saved')->success()->send();
    }
}
