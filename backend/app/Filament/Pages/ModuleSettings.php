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
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;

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
    protected static string $view = 'filament.pages.modules';
    protected static bool $shouldRegisterNavigation = false; // Settings হাব থেকে

    public ?array $data = [];

    /**
     * পেজে দেখানোর ভাগ (শুধু সাজানো, মডিউলের কাজে প্রভাব নেই; মালিক 2026-12-23: "Design thik nai",
     * 2026-12-27: "মডিউল গুলো সুন্দর করে গুছাও")। যেটা আগে লাগে সেটা আগে (যেমন Accounting, তারপর Budget)।
     * এখানে না থাকা নতুন মডিউল "Other"-এ যায়। title => [icon, এক লাইনের বিবরণ, [মডিউল]]
     */
    public const GROUPS = [
        'Where you sell' => ['heroicon-o-shopping-bag', 'Website, shop counter, vendors and field staff', ['storefront', 'landing_pages', 'pos', 'store_sales', 'multivendor', 'field_sales', 'customer_app']],
        'How you sell' => ['heroicon-o-receipt-percent', 'Price quotes, dealers, weight, due and instalments', ['quotations', 'wholesale', 'preorder', 'loose', 'due_book', 'emi']],
        'Orders, delivery & payment' => ['heroicon-o-truck', 'After a customer orders', ['auto_call', 'riders', 'more_couriers', 'more_gateways', 'returns']],
        'Customers' => ['heroicon-o-user-group', 'Talk to customers and bring them back', ['crm', 'social_inbox', 'helpdesk', 'feedback', 'membership', 'wallet', 'gift_cards']],
        'Marketing' => ['heroicon-o-megaphone', 'Offers, SMS and people who sell for you', ['offers', 'sms_campaigns', 'affiliate', 'visitors']],
        'Stock & purchasing' => ['heroicon-o-archive-box', 'What you have, where it is, what to buy', ['inventory', 'locations', 'serials', 'production', 'purchases', 'purchase_orders']],
        'Service, booking & rent' => ['heroicon-o-calendar-days', 'For shops that sell time or service', ['appointments', 'contracts', 'rentals', 'repairs']],
        'Special businesses' => ['heroicon-o-building-storefront', 'Switch on only for that kind of business', ['garage', 'pharmacy']],
        'Money & accounts' => ['heroicon-o-banknotes', 'Expenses, books, loans and VAT', ['expenses', 'accounting', 'budgets', 'loans', 'fixed_assets', 'bank_recon', 'vat_mushak', 'fleet']],
        'Staff' => ['heroicon-o-identification', 'Attendance, salary and new people', ['hrm', 'biometric', 'recruitment']],
        'Branches' => ['heroicon-o-building-office-2', 'More than one shop', ['branches', 'offline_sync']],
        'Reports & AI' => ['heroicon-o-sparkles', 'Daily summary and help from AI', ['owner_report', 'ai_assistant']],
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
        // যেগুলো বদলালে অন্য কিছু বদলায় (ব্যবসার ধরন, বা যাদের উপর অন্য মডিউল নির্ভর করে) সেগুলো সাথে সাথে পেজে জানায়
        $live = array_merge(Modules::MODE_KEYS, ...array_map(fn ($m) => $m[2] ?? [], array_values(Modules::MODES)), ...array_map(fn ($n) => $n[0], array_values(Modules::NEEDS)));
        foreach (Modules::ALL as $key => [$label, $desc, , $phase]) {
            $toggle = Forms\Components\Toggle::make($key)->label($label);
            if ($phase !== null) {
                $coming[$key] = $toggle->disabled()->helperText($desc.($phase === 'soon' ? ' (coming soon)' : ' (coming in phase '.$phase.')'));

                continue;
            }
            if (in_array($key, $live, true)) {
                // সুইচ বদলালে "ব্যবসার ধরন" মিলিয়ে নেয়
                $toggle->live()->afterStateUpdated(fn (Get $get, Set $set) => $set('business_mode', Modules::currentMode($this->modeStates($get))));
            }
            $blocked = fn (Get $get) => Modules::blocked($key, fn ($n) => (bool) $get($n));
            $toggle->disabled($blocked)->helperText(fn (Get $get) => $this->describe($key, $desc, $blocked($get)));
            $built[$key] = $toggle;
        }

        // প্রতিটা সুইচ একটা কার্ডে, কাজ ধরে ভাগ করে (৬০টার এক লম্বা তালিকা নয়)
        $sections = [];
        $rest = $built;
        foreach (self::GROUPS as $title => [$icon, $about, $keys]) {
            $sections[] = $this->moduleSection($title, $icon, $about, array_intersect_key($built, array_flip($keys)), $keys);
            $rest = array_diff_key($rest, array_flip($keys));
        }
        if ($rest) {
            $sections[] = $this->moduleSection('Other', 'heroicon-o-squares-2x2', '', $rest, array_keys($rest));
        }
        if ($coming) {
            $sections[] = $this->moduleSection('Coming modules', 'heroicon-o-clock', 'Not ready yet', $coming, array_keys($coming));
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
            Forms\Components\View::make('filament.pages.modules-tools'),
            ...$sections,
        ])->extraAttributes(['class' => 'nr-modules']);
    }

    /** @param  array<string, Forms\Components\Toggle>  $toggles */
    private function moduleSection(string $title, string $icon, string $about, array $toggles, array $order): Forms\Components\Section
    {
        $cards = [];
        foreach ($order as $key) {
            if (isset($toggles[$key])) {
                $cards[] = Forms\Components\Group::make([$toggles[$key]])
                    ->extraAttributes(['class' => 'nr-mod-card', 'x-show' => 'hit('.Js::from($key).')']);
            }
        }

        return Forms\Components\Section::make($title)->icon($icon)
            ->description(new HtmlString(e($about).' <span class="nr-mod-count" x-text="'.e('count('.Js::from(array_keys($toggles)).')').'"></span>'))
            ->columns(['default' => 1, 'md' => 2, 'xl' => 3])->schema($cards)
            ->extraAttributes(['class' => 'nr-mod-section', 'x-show' => 'some('.Js::from(array_keys($toggles)).')']);
    }

    /** কার্ডের লেখা: প্রথমে দুই লাইন, "More"-এ পুরোটা; তার নিচে কোন মডিউল আগে লাগে */
    private function describe(string $key, string $desc, bool $blocked): HtmlString
    {
        $needs = Modules::NEEDS[$key] ?? null;
        $names = $needs ? implode(($needs[2] ?? false) ? ' and ' : ' or ', array_map(fn ($n) => Modules::ALL[$n][0], $needs[0])) : '';

        return new HtmlString('<span class="nr-mod-desc" x-data="{ o: false }"><span x-bind:class="o && \'is-open\'">'.e($desc).'</span>'
            .(mb_strlen($desc) > 90 ? '<button type="button" x-on:click="o = ! o" x-text="o ? \'Less\' : \'More\'">More</button>' : '').'</span>'
            .($names ? '<span class="nr-mod-needs'.($blocked ? ' is-missing' : '').'">'.($blocked ? 'Switch on first: ' : 'Needs: ').e($names).'</span>' : ''));
    }

    /** ব্রাউজারে খোঁজার জন্য: key => ছোট হাতের নাম + বিবরণ + গ্রুপ */
    public function searchWords(): array
    {
        $group = [];
        foreach (self::GROUPS as $title => [, , $keys]) {
            $group += array_fill_keys($keys, $title);
        }

        return collect(Modules::ALL)->map(fn ($m, $k) => mb_strtolower($m[0].' '.$m[1].' '.($group[$k] ?? '')))->all();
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
        // একবারে সব ধরে না (Expenses → Own vehicles; Inventory → Multi-branch → Offline sync), তাই আর না বদলানো পর্যন্ত
        $before = Modules::states();
        do {
            $changed = false;
            foreach (Modules::NEEDS as $key => $_) {
                if (($state[$key] ?? false) && Modules::blocked($key, fn ($n) => (bool) ($state[$n] ?? false))) {
                    $state[$key] = false;
                    $changed = true;
                }
            }
        } while ($changed);
        if ($error = Modules::validate($state)) {
            Notification::make()->title($error)->danger()->send();

            return;
        }
        Modules::save($state);
        $this->form->fill(Modules::states() + ['business_mode' => Modules::currentMode()]);
        // যেগুলো নিজে বন্ধ করা হয়নি কিন্তু যার উপর চলত সেটা বন্ধ হওয়ায় বন্ধ হলো — চুপচাপ নয়, জানিয়ে
        $also = array_filter(array_keys(Modules::NEEDS), fn ($k) => ($before[$k] ?? false) && ! Modules::enabled($k)
            && Modules::blocked($k, fn ($n) => Modules::enabled($n)));
        Notification::make()->title('Modules saved')->success()
            ->body($also ? 'Also off now, because what they need is off: '.implode(', ', array_map(fn ($k) => Modules::ALL[$k][0], $also)).'.' : null)->send();
    }
}
