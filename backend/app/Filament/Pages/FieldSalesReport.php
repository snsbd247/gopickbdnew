<?php

namespace App\Filament\Pages;

use App\Models\DeliveryZone;
use App\Models\SrVisit;
use App\Models\User;
use App\Services\FieldSales\FieldSales;
use App\Services\Settings\SettingsRepository;
use App\Support\Permissions;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/** Field sales (মডিউল field_sales): প্রতি SR-এর মাসের টার্গেট, বিক্রি, ভিজিট, স্ট্রাইক রেট; সাম্প্রতিক ভিজিট; সেটিং */
class FieldSalesReport extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-presentation-chart-line';
    protected static ?string $title = 'Field sales';
    protected static ?string $slug = 'field-sales';
    protected static string $view = 'filament.pages.field-sales';
    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public string $month = '';

    public static function canAccess(): bool
    {
        return FieldSales::on() && Permissions::canOpen(static::class);
    }

    public function mount(): void
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $this->month)) {
            $this->month = now()->format('Y-m');
        }
    }

    public function rows(): Collection
    {
        $fs = app(FieldSales::class);

        return FieldSales::srs()->map(fn (User $u) => ['sr' => $u] + $fs->progress($u->id, $this->month));
    }

    public function visits(): Collection
    {
        [$from, $to] = FieldSales::month($this->month);

        return SrVisit::with(['sr:id,name', 'customer:id,name,business_name,phone', 'order:id,order_no,total', 'route:id,name'])
            ->whereBetween('visited_at', [$from, $to])->latest('visited_at')->limit(50)->get();
    }

    protected function getHeaderActions(): array
    {
        $s = app(SettingsRepository::class);
        $edit = fn () => Permissions::can('field_sales', 'edit');

        return [
            Actions\Action::make('target')->label('Set target')->icon('heroicon-o-flag')->visible($edit)
                ->form([
                    Forms\Components\Select::make('sr_id')->label('SR')->options(fn () => FieldSales::srs()->pluck('name', 'id'))->required(),
                    Forms\Components\TextInput::make('month')->label('Month')->type('month')->default(fn () => $this->month)->required()->regex('/^\d{4}-\d{2}$/'),
                    Forms\Components\TextInput::make('amount')->label('Sales target (৳)')->numeric()->minValue(0)->required(),
                ])
                ->action(function (array $data) {
                    $u = FieldSales::srs()->firstWhere('id', (int) $data['sr_id']);
                    abort_unless($u, 404);
                    app(FieldSales::class)->setTarget($u, $data['month'], (float) $data['amount']);
                    Notification::make()->title('Target saved')->success()->send();
                }),
            Actions\Action::make('settings')->label('Settings')->icon('heroicon-o-cog-6-tooth')->color('gray')->visible($edit)
                ->fillForm(fn () => ['zone' => $s->get(FieldSales::ZONE), 'free' => $s->get(FieldSales::FREE_DELIVERY) === '1'])
                ->form([
                    Forms\Components\Select::make('zone')->label('Delivery area for SR orders')
                        ->options(fn () => DeliveryZone::where('is_active', true)->get()->mapWithKeys(fn ($z) => [$z->id => $z->getTranslation('name', 'en').' — ৳'.number_format((float) $z->charge)]))
                        ->helperText('The delivery charge of this area is added to SR orders. Empty = the first active area.'),
                    Forms\Components\Toggle::make('free')->label('No delivery charge on SR orders'),
                ])
                ->action(function (array $data) use ($s) {
                    $s->set(FieldSales::ZONE, $data['zone'] ? (string) (int) $data['zone'] : null);
                    $s->set(FieldSales::FREE_DELIVERY, ! empty($data['free']) ? '1' : null);
                    Notification::make()->title('Saved')->success()->send();
                }),
        ];
    }
}
