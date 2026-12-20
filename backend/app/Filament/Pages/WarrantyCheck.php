<?php

namespace App\Filament\Pages;

use App\Models\OrderItem;
use App\Models\ProductSerial;
use App\Services\Serial\Serials;
use App\Services\Serial\Warranty;
use App\Services\Settings\SettingsRepository;
use App\Support\Permissions;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/** ওয়ারেন্টি চেক (মডিউল serials): সিরিয়াল / ফোন / ইনভয়েস নম্বর দিয়ে খুঁজে → ক্লেইম */
class WarrantyCheck extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-shield-check';
    protected static ?string $title = 'Warranty check';
    protected static ?string $slug = 'warranty-check';
    protected static string $view = 'filament.pages.warranty-check';
    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public string $q = '';

    public string $term = '';

    public static function canAccess(): bool
    {
        return Serials::on() && Permissions::canOpen(static::class);
    }

    public function mount(): void
    {
        $this->term = $this->q;
    }

    public function search(): void
    {
        $this->q = trim($this->term);
    }

    public function results(): Collection
    {
        return app(Serials::class)->lookup($this->q);
    }

    public function claimAction(): Actions\Action
    {
        return Actions\Action::make('claim')->modalHeading('New warranty claim')->modalSubmitActionLabel('Save claim')
            ->visible(fn () => Permissions::can('warranty', 'create'))
            ->fillForm(function (array $arguments) {
                [$serial, $item] = $this->target($arguments);
                $o = $serial?->order ?? $item?->order;

                return ['name' => $o?->name, 'phone' => $o?->phone];
            })
            ->form([
                Forms\Components\Grid::make(2)->schema([
                    Forms\Components\TextInput::make('name')->label('Customer name')->required()->maxLength(150),
                    Forms\Components\TextInput::make('phone')->label('Phone')->tel()->required()->maxLength(20),
                ]),
                Forms\Components\Textarea::make('problem')->label('Problem')->required()->rows(3)->maxLength(2000),
                Forms\Components\FileUpload::make('photos')->label('Photos (optional)')->image()->multiple()->maxFiles(4)->maxSize(4096)
                    ->disk('public')->directory('warranty')->visibility('public'),
                Forms\Components\TextInput::make('note')->label('Staff note (accessories received, etc.)')->maxLength(255),
            ])
            ->action(function (array $data, array $arguments) {
                [$serial, $item] = $this->target($arguments);
                try {
                    $c = app(Warranty::class)->open($serial, $item, $data, auth()->user());
                } catch (\RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }
                Notification::make()->title('Claim '.$c->claim_no.' saved')->body($c->in_warranty ? 'In warranty.' : 'Out of warranty — you can add a repair charge.')->success()
                    ->actions([\Filament\Notifications\Actions\Action::make('open')->label('Open claims')->url(\App\Filament\Resources\WarrantyClaimResource::getUrl())])->send();
            });
    }

    /** @return array{0: ?ProductSerial, 1: ?OrderItem} */
    private function target(array $a): array
    {
        $serial = isset($a['serial']) ? Serials::q()->find((int) $a['serial']) : null;
        $item = isset($a['item']) ? OrderItem::find((int) $a['item']) : null;

        return [$serial, $item];
    }

    protected function getHeaderActions(): array
    {
        $s = app(SettingsRepository::class);

        return [
            Actions\Action::make('claims')->label('Warranty claims')->icon('heroicon-o-wrench-screwdriver')->color('gray')
                ->url(fn () => \App\Filament\Resources\WarrantyClaimResource::getUrl()),
            Actions\Action::make('settings')->label('Settings')->icon('heroicon-o-cog-6-tooth')->color('gray')
                ->visible(fn () => Permissions::can('serials', 'edit') && Permissions::can('warranty', 'edit'))
                ->fillForm(fn () => [
                    'prefix' => $s->get(Serials::PREFIX, 'SN'),
                    'sms_on' => (string) $s->get(Warranty::SMS_ON, '1') === '1',
                    'sms_received' => $s->get(Warranty::SMS_RECEIVED) ?: Warranty::DEFAULT_RECEIVED,
                    'sms_ready' => $s->get(Warranty::SMS_READY) ?: Warranty::DEFAULT_READY,
                    'public' => (string) $s->get(Warranty::PUBLIC_CHECK, '1') === '1',
                ])
                ->form([
                    Forms\Components\TextInput::make('prefix')->label('Start of our own serial numbers')->maxLength(8)->regex('/^[A-Za-z0-9]+$/')
                        ->helperText('For pieces without a serial on the box: SN-00001, SN-00002 ...'),
                    Forms\Components\Toggle::make('public')->label('Warranty check page on the website (/warranty)')
                        ->helperText('Customers type the serial number and see the warranty date. Their name and phone are not shown.'),
                    Forms\Components\Toggle::make('sms_on')->label('SMS to the customer when a claim is received and when it is ready'),
                    Forms\Components\Textarea::make('sms_received')->label('SMS: claim received')->rows(2)->maxLength(300),
                    Forms\Components\Textarea::make('sms_ready')->label('SMS: ready to collect')->rows(2)->maxLength(300)
                        ->helperText('You can use {claim} {product} {name} {shop}'),
                ])
                ->action(function (array $data) use ($s) {
                    $s->setMany([
                        Serials::PREFIX => strtoupper((string) $data['prefix']) ?: 'SN',
                        Warranty::PUBLIC_CHECK => ! empty($data['public']) ? '1' : '0',
                        Warranty::SMS_ON => ! empty($data['sms_on']) ? '1' : '0',
                        Warranty::SMS_RECEIVED => (string) $data['sms_received'],
                        Warranty::SMS_READY => (string) $data['sms_ready'],
                    ]);
                    Notification::make()->title('Saved')->success()->send();
                }),
        ];
    }
}
