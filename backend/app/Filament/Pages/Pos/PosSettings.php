<?php

namespace App\Filament\Pages\Pos;

use App\Filament\Support\PosAccess;
use App\Services\Pos\PosService;
use App\Services\Settings\SettingsRepository;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** POS সেটিং: রসিদের কাগজ, ফুটার, ক্যাশিয়ারের ছাড়ের সীমা, বাকিতে বিক্রি */
class PosSettings extends Page implements HasForms
{
    use InteractsWithForms, PosAccess;

    protected static ?string $navigationIcon = 'heroicon-o-cog-8-tooth';
    protected static ?string $title = 'POS settings';
    protected static ?string $slug = 'pos/settings';
    protected static string $view = 'filament.pages.general-settings';
    protected static bool $shouldRegisterNavigation = false;

    public ?array $data = [];

    public function mount(SettingsRepository $s): void
    {
        $this->form->fill([
            'paper' => (string) $s->get(PosService::PAPER, '80'),
            'footer' => (string) $s->get(PosService::FOOTER, 'Thank you for shopping with us!'),
            'max_discount' => (float) $s->get(PosService::MAX_DISCOUNT, 10),
            'allow_due' => (string) $s->get(PosService::ALLOW_DUE, '1') !== '0',
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Receipt')->columns(2)->schema([
                Forms\Components\Select::make('paper')->label('Printer paper')->options(['80' => '80 mm (standard)', '58' => '58 mm (small)'])->required(),
                Forms\Components\Textarea::make('footer')->label('Message at the bottom')->rows(2)->maxLength(300),
            ])->description('Shop name, logo, address and phone come from Settings → General.'),
            Forms\Components\Section::make('Selling rules')->columns(2)->schema([
                Forms\Components\TextInput::make('max_discount')->label('Most discount a cashier can give')->numeric()->minValue(0)->maxValue(100)->suffix('%')->required()
                    ->helperText('Managers have no limit.'),
                Forms\Components\Toggle::make('allow_due')->label('Allow due (credit) sales')
                    ->helperText('The unpaid part goes to the Customer ledger. Customer phone is required.'),
            ]),
        ]);
    }

    public function save(SettingsRepository $s): void
    {
        $d = $this->form->getState();
        $s->set(PosService::PAPER, $d['paper'] === '58' ? '58' : '80');
        $s->set(PosService::FOOTER, (string) ($d['footer'] ?? ''));
        $s->set(PosService::MAX_DISCOUNT, (string) (float) $d['max_discount']);
        $s->set(PosService::ALLOW_DUE, $d['allow_due'] ? '1' : '0');
        Notification::make()->title('POS settings saved')->success()->send();
    }
}
