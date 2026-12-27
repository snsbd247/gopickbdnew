<?php

namespace App\Filament\Pages;

use App\Support\Modules;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Settings → Modules (ফেজ ৯): কোন মডিউল চালু থাকবে। শুধু Developer দেখে (v1.38.0; আগে Platform owner) —
 * ক্লায়েন্টের Super Admin-ও না (মডিউল আলাদা দামে বিক্রি করা যায়)।
 */
class ModuleSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-puzzle-piece';
    protected static ?string $title = 'Modules';
    protected static ?string $slug = 'modules';
    protected static string $view = 'filament.pages.general-settings';
    protected static bool $shouldRegisterNavigation = false; // Settings হাব থেকে

    public ?array $data = [];

    /**
     * পেজে দেখানোর ভাগ (শুধু সাজানো, মডিউলের কাজে প্রভাব নেই; মালিক 2026-12-23: "Design thik nai")।
     * এখানে না থাকা নতুন মডিউল "Other"-এ যায়।
     */
    public const GROUPS = [
        'Sales channels' => ['heroicon-o-shopping-bag', ['storefront', 'landing_pages', 'pos', 'store_sales', 'multivendor', 'field_sales', 'customer_app', 'quotations', 'offers', 'sms_campaigns', 'affiliate']],
        'Orders & delivery' => ['heroicon-o-truck', ['auto_call', 'riders', 'more_couriers', 'more_gateways', 'returns']],
        'Stock & purchasing' => ['heroicon-o-archive-box', ['inventory', 'locations', 'purchases', 'purchase_orders', 'serials', 'loose', 'production', 'branches', 'offline_sync']],
        'Money & accounts' => ['heroicon-o-banknotes', ['accounting', 'budgets', 'loans', 'fixed_assets', 'bank_recon', 'expenses', 'due_book', 'emi', 'vat_mushak', 'wallet', 'gift_cards', 'owner_report']],
        'Customers & team' => ['heroicon-o-user-group', ['crm', 'social_inbox', 'ai_assistant', 'membership', 'wholesale', 'preorder', 'helpdesk', 'feedback', 'appointments', 'contracts', 'rentals', 'repairs', 'garage', 'pharmacy', 'fleet', 'hrm', 'recruitment', 'biometric', 'visitors']],
    ];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isDeveloper(); // v1.38.0: শুধু Developer
    }

    public function mount(): void
    {
        $states = Modules::states();
        $this->form->fill($states + ['business_mode' => Modules::currentMode($states)]);
    }

    public function form(Form $form): Form
    {
        $built = [];
        $coming = [];
        foreach (Modules::ALL as $key => [$label, $desc, , $phase]) {
            $toggle = Forms\Components\Toggle::make($key)->label($label)->helperText($desc);
            if ($phase !== null) {
                $coming[] = $toggle->disabled()->helperText($desc.($phase === 'soon' ? ' — coming soon.' : ' — coming in phase '.$phase.'.'));

                continue;
            }
            if (in_array($key, Modules::MODE_KEYS, true) || collect(Modules::MODES)->contains(fn ($m) => in_array($key, $m[2] ?? [], true))) {
                // সুইচ বদলালে "ব্যবসার ধরন" মিলিয়ে নেয়
                $toggle->live()->afterStateUpdated(fn (Get $get, Set $set) => $set('business_mode', Modules::currentMode($this->modeStates($get))));
            }
            if (isset(Modules::NEEDS[$key])) {
                $why = Modules::NEEDS[$key][1];
                $blocked = fn (Get $get) => Modules::blocked($key, fn ($n) => (bool) $get($n));
                $toggle->disabled($blocked)
                    ->helperText(fn (Get $get) => $blocked($get) ? $why.' (switched off)' : $desc);
            }
            $built[$key] = $toggle;
        }

        // প্রতিটা সুইচ একটা কার্ডে, কাজ ধরে ভাগ করে (৩০টার এক লম্বা তালিকা নয়)
        $card = fn ($t) => Forms\Components\Group::make([$t])->extraAttributes(['class' => 'nr-mod-card']);
        $sections = [];
        $placed = [];
        foreach (self::GROUPS as $title => [$icon, $keys]) {
            $items = array_values(array_filter(array_map(fn ($k) => $built[$k] ?? null, $keys)));
            $placed = array_merge($placed, $keys);
            if ($items) {
                $sections[] = $this->moduleSection($title, $icon, array_map($card, $items));
            }
        }
        if ($rest = array_values(array_diff_key($built, array_flip($placed)))) {
            $sections[] = $this->moduleSection('Other', 'heroicon-o-squares-2x2', array_map($card, $rest));
        }

        $modes = collect(Modules::MODES)->map(fn ($m) => $m[0])->all() + ['custom' => 'Custom (pick below)'];

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Business type')
                ->description('One click sets the sales channels: Online store, POS, Multi-vendor and Landing pages. Other modules (accounting, stock, HR...) do not change. Switching off the online store closes the website: visitors go straight to the admin login — no data is deleted.')
                ->schema([
                    Forms\Components\Radio::make('business_mode')->hiddenLabel()->options($modes)->columns(3)->live()
                        ->afterStateUpdated(function (?string $state, Set $set) {
                            if ($state && isset(Modules::MODES[$state])) {
                                foreach (Modules::modeStates($state) as $k => $v) {
                                    $set($k, $v);
                                }
                            }
                        }),
                ]),
            Forms\Components\Placeholder::make('modules_note')->hiddenLabel()
                ->content('Only developers can see this page. A switched-off module disappears from the admin menu, its pages and its website pages. Data is kept — switching it on again brings everything back.')
                ->extraAttributes(['class' => 'nr-mod-note']),
            ...$sections,
            $this->moduleSection('Coming modules', 'heroicon-o-clock', array_map($card, $coming))->collapsible()->collapsed(),
        ])->extraAttributes(['class' => 'nr-modules']);
    }

    private function moduleSection(string $title, string $icon, array $cards): Forms\Components\Section
    {
        return Forms\Components\Section::make($title)->icon($icon)
            ->columns(['default' => 1, 'md' => 2, 'xl' => 3])->schema($cards)
            ->extraAttributes(['class' => 'nr-mod-section']);
    }

    private function modeStates(Get $get): array
    {
        return collect(Modules::ALL)->map(fn ($m, $k) => (bool) $get($k))->all();
    }

    public function save(): void
    {
        $state = $this->data ?? [];
        unset($state['business_mode']);
        // নির্ভরশীল সুইচ ধূসর থাকলে form state-এ আসে না — যার উপর নির্ভর করে সেটা বন্ধ, তাই এটাও বন্ধ
        foreach (Modules::NEEDS as $key => $_) {
            if (Modules::blocked($key, fn ($n) => (bool) ($state[$n] ?? false))) {
                $state[$key] = false;
            }
        }
        if ($error = Modules::validate($state)) {
            Notification::make()->title($error)->danger()->send();

            return;
        }
        Modules::save($state);
        $this->form->fill(Modules::states() + ['business_mode' => Modules::currentMode()]);
        Notification::make()->title('Modules saved')->success()->send();
    }
}
