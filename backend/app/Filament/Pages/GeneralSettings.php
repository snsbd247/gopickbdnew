<?php

namespace App\Filament\Pages;

use App\Services\Settings\SettingsRepository;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** সাইটের সাধারণ তথ্য: যোগাযোগ, ঠিকানা, সোশ্যাল লিংক */
class GeneralSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';
    protected static ?string $navigationGroup = 'Settings';
    protected static ?string $navigationLabel = 'General';
    protected static ?string $title = 'General settings';
    protected static ?int $navigationSort = 1;
    protected static string $view = 'filament.pages.general-settings';

    /** ফর্মের key → settings key */
    private const FIELDS = [
        'site_name', 'tagline_en', 'tagline_bn', 'phone', 'whatsapp_number', 'email',
        'address_en', 'address_bn', 'facebook_url', 'messenger_url', 'instagram_url',
        'youtube_url', 'tiktok_url', 'default_locale',
    ];

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->canManageCatalog();
    }

    public function mount(SettingsRepository $settings): void
    {
        $this->form->fill(collect(self::FIELDS)->mapWithKeys(fn ($f) => [$f => $settings->get('general.'.$f)])->all());
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Business')->columns(2)->schema([
                Forms\Components\TextInput::make('site_name')->required(),
                Forms\Components\Select::make('default_locale')->label('Default language')
                    ->options(['en' => 'English', 'bn' => 'বাংলা'])->required(),
                Forms\Components\TextInput::make('tagline_en')->label('Tagline (English)'),
                Forms\Components\TextInput::make('tagline_bn')->label('Tagline (বাংলা)'),
                Forms\Components\Textarea::make('address_en')->label('Address (English)')->rows(2),
                Forms\Components\Textarea::make('address_bn')->label('Address (বাংলা)')->rows(2),
            ]),
            Forms\Components\Section::make('Contact')->columns(3)->schema([
                Forms\Components\TextInput::make('phone')->tel()->required()->helperText('কল করার নম্বর'),
                Forms\Components\TextInput::make('whatsapp_number')->tel()
                    ->helperText('দেশের কোডসহ, যেমন 8801315556633'),
                Forms\Components\TextInput::make('email')->email(),
            ]),
            Forms\Components\Section::make('Social links')->columns(2)->schema([
                Forms\Components\TextInput::make('facebook_url')->url(),
                Forms\Components\TextInput::make('messenger_url')->url()->placeholder('https://m.me/yourpage'),
                Forms\Components\TextInput::make('instagram_url')->url(),
                Forms\Components\TextInput::make('youtube_url')->url(),
                Forms\Components\TextInput::make('tiktok_url')->url(),
            ]),
        ]);
    }

    public function save(SettingsRepository $settings): void
    {
        $state = $this->form->getState();

        foreach (self::FIELDS as $field) {
            $settings->set('general.'.$field, $state[$field] ?? null);
        }

        Notification::make()->title('Settings saved')->success()->send();
    }
}
