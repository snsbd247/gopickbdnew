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

    public function mount(ThemeColors $theme): void
    {
        $this->form->fill($theme->all());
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
                ->description('These colours change the whole storefront and every landing page. The admin panel keeps its own colours. Lighter and darker shades (borders, soft backgrounds) are made automatically from these.')
                ->columns(['md' => 2, 'xl' => 4])->schema($fields),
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
                    $this->form->fill($theme->all());
                    Notification::make()->title('Colours reset to default')->success()->send();
                }),
            Action::make('site')->label('View website')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(url('/'), shouldOpenInNewTab: true),
        ];
    }
}
