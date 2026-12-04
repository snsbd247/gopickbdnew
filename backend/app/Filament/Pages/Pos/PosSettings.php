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
            'auto_print' => (string) $s->get(PosService::AUTO_PRINT, '1') !== '0',
            'print_type' => (string) $s->get(PosService::PRINT_TYPE, 'receipt') === 'a4' ? 'a4' : 'receipt',
            'copies' => (string) $s->get(PosService::COPIES, '1') === '2' ? '2' : '1',
            'show_logo' => (string) $s->get(PosService::SHOW_LOGO, '1') !== '0',
            'sound' => (string) $s->get(PosService::SOUND, '1') !== '0',
            'footer' => (string) $s->get(PosService::FOOTER, 'Thank you for shopping with us!'),
            'max_discount' => (float) $s->get(PosService::MAX_DISCOUNT, 10),
            'allow_due' => (string) $s->get(PosService::ALLOW_DUE, '1') !== '0',
            'scale_on' => (string) $s->get(PosService::SCALE_ON, '0') === '1',
            'scale_prefix' => (string) $s->get(PosService::SCALE_PREFIX, '2'),
            'scale_code_len' => (string) $s->get(PosService::SCALE_CODE_LEN, '5'),
            'scale_value' => (string) $s->get(PosService::SCALE_VALUE, 'weight'),
            'round_down' => (string) $s->get(\App\Services\Order\PriceCalculator::ROUND_DOWN, '0') === '1',
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Receipt')->columns(2)->schema([
                Forms\Components\Select::make('paper')->label('Printer paper')->options(['80' => '80 mm (standard, super shops)', '58' => '58 mm (small)'])->required(),
                Forms\Components\Select::make('copies')->label('Copies per sale')->options(['1' => '1', '2' => '2 (customer + shop)'])->required(),
                Forms\Components\Select::make('print_type')->label('After a sale, print')
                    ->options(['receipt' => 'POS receipt (thermal printer)', 'a4' => 'A4 invoice (normal printer)'])->required()
                    ->helperText('Both can always be printed from the POS screen and from Orders.'),
                Forms\Components\Toggle::make('auto_print')->label('Print automatically after each sale')
                    ->helperText('For printing without the print dialog, open POS from the "kiosk printing" Chrome shortcut (see setup guide).'),
                Forms\Components\Toggle::make('show_logo')->label('Logo on the receipt'),
                Forms\Components\Textarea::make('footer')->label('Message at the bottom')->rows(2)->maxLength(300)->columnSpanFull(),
            ])->description('Shop name, logo, address and phone come from Settings → General.'),
            Forms\Components\Section::make('Selling rules')->columns(2)->schema([
                Forms\Components\TextInput::make('max_discount')->label('Most discount a cashier can give')->numeric()->minValue(0)->maxValue(100)->suffix('%')->required()
                    ->helperText('Managers have no limit.'),
                Forms\Components\Toggle::make('allow_due')->label('Allow due (credit) sales')
                    ->helperText('The unpaid part goes to the Customer ledger. Customer phone is required.'),
                Forms\Components\Toggle::make('sound')->label('Beep when a barcode is scanned'),
                Forms\Components\Toggle::make('round_down')->label('Drop paisa from the bill total (৳93.75 → ৳93)')
                    ->helperText('For all sales — shop and website. The dropped paisa is counted as discount.'),
            ]),
            // ওজন-লেবেল পাল্লা (plan.md §১৪.ঙ-ক) — "Sell by weight" মডিউল চালু থাকলে
            Forms\Components\Section::make('Weighing scale labels')->columns(2)->visible(fn () => \App\Support\Qty::looseOn())
                ->description('Scales that print a barcode sticker (EAN-13 starting with a fixed number). Scanning the sticker adds the item with its weight. Give each loose product its "Scale code" (PLU) on the product page.')
                ->schema([
                    Forms\Components\Toggle::make('scale_on')->label('Read weight-label barcodes')->columnSpanFull(),
                    Forms\Components\TextInput::make('scale_prefix')->label('Barcode starts with')->regex('/^\d{1,2}$/')->required()->helperText('Usually 2 (or 20–29). See the scale label settings.'),
                    Forms\Components\Select::make('scale_code_len')->label('Digits for the product code')->options(['4' => '4', '5' => '5', '6' => '6'])->required(),
                    Forms\Components\Select::make('scale_value')->label('The number after the code is')
                        ->options(['weight' => 'Weight (grams / ml)', 'price' => 'Price (paisa)'])->required(),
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
        $s->set(PosService::AUTO_PRINT, $d['auto_print'] ? '1' : '0');
        $s->set(PosService::PRINT_TYPE, ($d['print_type'] ?? 'receipt') === 'a4' ? 'a4' : 'receipt');
        $s->set(PosService::COPIES, ($d['copies'] ?? '1') === '2' ? '2' : '1');
        $s->set(PosService::SHOW_LOGO, $d['show_logo'] ? '1' : '0');
        $s->set(PosService::SOUND, $d['sound'] ? '1' : '0');
        $s->set(\App\Services\Order\PriceCalculator::ROUND_DOWN, ! empty($d['round_down']) ? '1' : '0');
        if (\App\Support\Qty::looseOn()) {
            $s->set(PosService::SCALE_ON, ! empty($d['scale_on']) ? '1' : '0');
            $s->set(PosService::SCALE_PREFIX, preg_replace('/\D/', '', (string) ($d['scale_prefix'] ?? '2')) ?: '2');
            $s->set(PosService::SCALE_CODE_LEN, in_array($d['scale_code_len'] ?? '5', ['4', '5', '6'], true) ? $d['scale_code_len'] : '5');
            $s->set(PosService::SCALE_VALUE, ($d['scale_value'] ?? 'weight') === 'price' ? 'price' : 'weight');
        }
        Notification::make()->title('POS settings saved')->success()->send();
    }

    /** সেটিংস-ধরনের: Shareholder (শুধু দেখা) দেখবে না — plan.md §১৪.ঙ-খ */
    protected static function managersOnly(): bool
    {
        return true;
    }
}
