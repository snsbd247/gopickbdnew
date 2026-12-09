<?php

namespace App\Filament\Pages;

use App\Services\Theme\ThemeColors;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** Settings → Theme colors: পুরো ওয়েবসাইটের রং (মালিকের নির্দেশ, 2026-12-02)। অ্যাডমিন প্যানেলের রং বদলায় না। */
class ThemeSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-swatch';
    protected static ?string $title = 'Theme colors';
    protected static ?string $slug = 'theme-colors';
    protected static string $view = 'filament.pages.theme-settings';
    protected static bool $shouldRegisterNavigation = false; // Settings হাব থেকে

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return \App\Support\Permissions::canOpen(static::class);
    }

    public bool $adminWasMono = false;

    public function mount(ThemeColors $theme): void
    {
        $this->adminWasMono = ThemeColors::adminMono();
        $this->form->fill($theme->all() + [
            'admin_style' => ThemeColors::adminMono() ? 'mono' : 'brand',
            'layout' => ThemeColors::fullWidth() ? 'full' : 'boxed',
            'mobile_cols' => (string) ThemeColors::mobileCols(),
        ]);
    }

    public function form(Form $form): Form
    {
        $fields = [];
        foreach (ThemeColors::FIELDS as $f => [, $default, $label, $help]) {
            $fields[] = Forms\Components\ColorPicker::make($f)->label($label)->helperText($help.' · default '.$default)
                ->required()->regex('/^#[0-9a-fA-F]{6}$/')->live(debounce: 300);
        }

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Website colours')
                ->description('These colours change the whole storefront and every landing page (and the admin panel when its style below is Brand colours). Lighter and darker shades (borders, soft backgrounds) are made automatically from these.')
                ->columns(['md' => 2, 'xl' => 4])->schema($fields),
            Forms\Components\Section::make('Website layout')
                ->description('Width of the storefront pages. Landing pages and the admin panel do not change.')
                ->schema([
                    Forms\Components\Radio::make('layout')->label('Page width')->default('boxed')->required()->options([
                        'boxed' => 'Boxed — content in the middle, up to 1200px wide',
                        'full' => 'Full width — content uses the whole screen; more products per row on large screens',
                    ]),
                    Forms\Components\Radio::make('mobile_cols')->label('Products per row on mobile')->default('2')->required()->options([
                        '2' => '2 — bigger cards',
                        '3' => '3 — compact cards, more products on screen',
                    ]),
                ]),
            // অ্যাডমিন প্যানেলের ধরন (মালিকের অনুরোধ 2026-12-04)
            Forms\Components\Section::make('Admin panel')
                ->description('Only the admin panel. The website, landing pages and prints keep the colours above.')
                ->schema([
                    Forms\Components\Radio::make('admin_style')->label('Style')->default('brand')->required()->options([
                        'brand' => 'Brand colours — sidebar and buttons in the main colour above',
                        'mono' => 'Monochrome — calm grey and black; colour only where it means something (status, alerts, charts)',
                    ]),
                ]),
        ]);
    }

    /** প্রিভিউ আর সতর্কবার্তার জন্য বর্তমান (সেভ না করা) রং */
    public function current(): array
    {
        $out = [];
        foreach (ThemeColors::defaults() as $f => $def) {
            $out[$f] = ThemeColors::valid($this->data[$f] ?? null) ? $this->data[$f] : $def;
        }

        return $out;
    }

    public function save(ThemeColors $theme): void
    {
        $state = $this->form->getState();
        $theme->save($state);
        app(\App\Services\Settings\SettingsRepository::class)->set(ThemeColors::LAYOUT, ($state['layout'] ?? 'boxed') === 'full' ? 'full' : null);
        app(\App\Services\Settings\SettingsRepository::class)->set(ThemeColors::MOBILE_COLS, ($state['mobile_cols'] ?? '2') === '3' ? '3' : null);
        app(\App\Services\Settings\SettingsRepository::class)->set(ThemeColors::ADMIN_STYLE, ($state['admin_style'] ?? 'brand') === 'mono' ? 'mono' : null);
        // অ্যাডমিনের রং পেজ লোডের সময় বসে — ধরন বদলালে পেজ আবার খোলা
        $wasMono = (bool) $this->adminWasMono;
        if ($wasMono !== (($state['admin_style'] ?? 'brand') === 'mono')) {
            Notification::make()->title('Admin panel style saved')->success()->send();
            $this->redirect(static::getUrl());

            return;
        }
        $n = Notification::make()->title('Theme colours saved')->body('Open the website and refresh to see them.')->success();
        if ($w = ThemeColors::warnings($state)) {
            $n->warning()->body(implode(' ', $w));
        }
        $n->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reset')->label('Reset to default')->icon('heroicon-o-arrow-path')->color('gray')
                ->requiresConfirmation()->modalDescription('All website colours go back to the original maroon theme.')
                ->action(function (ThemeColors $theme) {
                    $theme->reset();
                    $this->form->fill($theme->all() + ['admin_style' => ThemeColors::adminMono() ? 'mono' : 'brand']);
                    Notification::make()->title('Colours reset to default')->success()->send();
                }),
            Action::make('site')->label('View website')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(url('/'), shouldOpenInNewTab: true),
        ];
    }
}
