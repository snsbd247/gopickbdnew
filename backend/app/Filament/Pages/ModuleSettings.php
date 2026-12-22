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
            if (in_array($key, Modules::MODE_KEYS, true)) {
                // সুইচ বদলালে "ব্যবসার ধরন" মিলিয়ে নেয়
                $toggle->live()->afterStateUpdated(fn (Get $get, Set $set) => $set('business_mode', Modules::currentMode($this->modeStates($get))));
            }
            if (isset(Modules::NEEDS[$key])) {
                [$needs, $why] = Modules::NEEDS[$key];
                $blocked = fn (Get $get) => ! collect($needs)->contains(fn ($n) => (bool) $get($n));
                $toggle->disabled($blocked)
                    ->helperText(fn (Get $get) => $blocked($get) ? $why.' (switched off)' : $desc);
            }
            $built[] = $toggle;
        }

        $modes = collect(Modules::MODES)->map(fn ($m) => $m[0])->all() + ['custom' => 'Custom (pick below)'];

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Business type')
                ->description('One click sets the sales channels: Online store, POS, Multi-vendor and Landing pages. Other modules (accounting, stock, HR...) do not change. Switching off the online store shows a shop-info page on the website instead of the shop — no data is deleted.')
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
            Forms\Components\Section::make('Modules for this shop')
                ->description('Only developers can see this page. A switched-off module disappears from the admin menu, its pages and its website pages. Data is kept — switching it on again brings everything back.')
                ->columns(2)->schema($built),
            Forms\Components\Section::make('Coming modules')->columns(2)->collapsible()->schema($coming),
        ]);
    }

    private function modeStates(Get $get): array
    {
        return collect(Modules::MODE_KEYS)->mapWithKeys(fn ($k) => [$k => (bool) $get($k)])->all();
    }

    public function save(): void
    {
        $state = $this->data ?? [];
        unset($state['business_mode']);
        // নির্ভরশীল সুইচ ধূসর থাকলে form state-এ আসে না — যার উপর নির্ভর করে সেটা বন্ধ, তাই এটাও বন্ধ
        foreach (Modules::NEEDS as $key => [$needs]) {
            if (! collect($needs)->contains(fn ($n) => (bool) ($state[$n] ?? false))) {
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
