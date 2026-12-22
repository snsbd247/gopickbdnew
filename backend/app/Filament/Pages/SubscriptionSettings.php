<?php

namespace App\Filament\Pages;

use App\Services\Settings\SettingsRepository;
use App\Support\Subscription;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\HtmlString;

/**
 * Settings → Subscription (v1.38.0): শুধু Developer। প্ল্যান (Lifetime/Monthly/Yearly), মেয়াদ, গ্রেস,
 * মেয়াদ শেষের পেজে দেখানোর পেমেন্ট তথ্য, আর +১/+৩/+১২/−১ মাসের দ্রুত বাটন। প্রতিটা বদল ইতিহাসে থাকে।
 */
class SubscriptionSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-credit-card';
    protected static ?string $title = 'Subscription';
    protected static ?string $slug = 'subscription';
    protected static string $view = 'filament.pages.general-settings';
    protected static bool $shouldRegisterNavigation = false; // Settings হাব থেকে

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isDeveloper();
    }

    public function mount(): void
    {
        $this->fillForm();
    }

    private function fillForm(): void
    {
        $p = Subscription::payment();
        $this->form->fill([
            'plan' => Subscription::plan(),
            'expires' => Subscription::expiresOn()?->toDateString(),
            'grace' => Subscription::graceDays(),
            'amount' => $p['amount'], 'pay_to' => $p['pay_to'], 'phone' => $p['phone'], 'note' => $p['note'],
        ]);
    }

    protected function getHeaderActions(): array
    {
        $shift = fn (int $m, string $label, string $color = 'gray') => Action::make('m'.($m < 0 ? 'minus' : '').abs($m))
            ->label($label)->color($color)->button()
            ->requiresConfirmation()->modalHeading($label)
            ->modalDescription(fn () => 'New expiry date: '.$this->preview($m)->format('d M Y'))
            ->action(function () use ($m) {
                $new = Subscription::shift($m, auth()->user());
                $this->fillForm();
                Notification::make()->title('Subscription now ends on '.$new->format('d M Y'))->success()->send();
            });

        return [
            $shift(1, '+1 month', 'primary'),
            $shift(3, '+3 months'),
            $shift(12, '+1 year'),
            $shift(-1, '−1 month', 'danger'),
        ];
    }

    /** বাটনে চাপলে নতুন তারিখ কী হবে (Subscription::shift-এর মতো) */
    private function preview(int $m): CarbonImmutable
    {
        $base = Subscription::expiresOn() ?? now()->toImmutable()->startOfDay();
        if ($m > 0 && $base->lessThan(now()->startOfDay())) {
            $base = now()->toImmutable()->startOfDay();
        }

        return $m >= 0 ? $base->addMonthsNoOverflow($m) : $base->subMonthsNoOverflow(-$m);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Status')
                ->description('Only you (developer) can see this page. When the subscription and the grace days are over, only developer accounts can use the admin panel, POS and seller panel — everyone else sees a "Subscription expired" page with the payment details below. The website keeps working. Nothing is deleted.')
                ->schema([Forms\Components\Placeholder::make('status')->hiddenLabel()->content(fn () => $this->statusHtml())]),
            Forms\Components\Section::make('Plan')->columns(3)->schema([
                Forms\Components\Select::make('plan')->options(Subscription::PLANS)->required()->native(false)->live(),
                Forms\Components\DatePicker::make('expires')->label('Expiry date')->native(false)->displayFormat('d M Y')
                    ->helperText('Works until the end of this day.')
                    ->required(fn (Get $get) => $get('plan') !== 'lifetime')->hidden(fn (Get $get) => $get('plan') === 'lifetime'),
                Forms\Components\TextInput::make('grace')->label('Grace days')->numeric()->minValue(0)->maxValue(60)->required()
                    ->helperText('Days after expiry before staff are stopped.')->hidden(fn (Get $get) => $get('plan') === 'lifetime'),
            ]),
            Forms\Components\Section::make('Payment details (shown on the expired page)')->columns(2)->schema([
                Forms\Components\TextInput::make('amount')->label('Amount')->placeholder('৳ 1,500 / month')->maxLength(100),
                Forms\Components\TextInput::make('phone')->label('Contact phone')->tel()->maxLength(30),
                Forms\Components\Textarea::make('pay_to')->label('Pay to')->rows(2)->maxLength(300)
                    ->placeholder("bKash (Personal): 01XXXXXXXXX\nNagad: 01XXXXXXXXX"),
                Forms\Components\Textarea::make('note')->label('Note')->rows(2)->maxLength(500)
                    ->placeholder('Send the money, then call us with the transaction ID.'),
            ]),
            Forms\Components\Section::make('History')->collapsible()->schema([
                Forms\Components\Placeholder::make('history')->hiddenLabel()->content(fn () => $this->historyHtml()),
            ]),
        ]);
    }

    private function statusHtml(): HtmlString
    {
        if (! Subscription::limited()) {
            return new HtmlString('<b>Lifetime</b> — no expiry. Choose Monthly or Yearly to start counting.');
        }
        $e = Subscription::expiresOn();
        if (! $e) {
            return new HtmlString('No expiry date set — the software keeps working.');
        }
        $left = Subscription::daysLeft();
        $state = match (true) {
            Subscription::locked() => '<span style="color:#dc2626;font-weight:600">Expired — staff are stopped</span>',
            Subscription::expired() => '<span style="color:#d97706;font-weight:600">Expired — in grace period until '.e(Subscription::lockAt()->subDay()->format('d M Y')).'</span>',
            $left <= Subscription::WARN_DAYS => '<span style="color:#d97706;font-weight:600">Active — '.$left.' day(s) left</span>',
            default => '<span style="color:#16a34a;font-weight:600">Active — '.$left.' days left</span>',
        };

        return new HtmlString(e(Subscription::PLANS[Subscription::plan()]).' · ends <b>'.e($e->format('d M Y')).'</b> · '.$state);
    }

    private function historyHtml(): HtmlString
    {
        $rows = collect(Subscription::history())->map(fn ($r) => '<tr><td style="padding:4px 12px 4px 0">'.e($r['at'] ?? '').'</td><td style="padding:4px 12px 4px 0">'.e($r['by'] ?? '—').'</td><td style="padding:4px 12px 4px 0">'.e($r['what'] ?? '').'</td><td style="padding:4px 0">'.e(($r['from'] ?? '—').' → '.($r['to'] ?? '—')).'</td></tr>')->implode('');

        return new HtmlString($rows === '' ? 'No changes yet.' : '<table style="font-size:.875rem;width:100%"><thead><tr style="text-align:left;color:#6b7280"><th>When</th><th>By</th><th>Change</th><th>Expiry</th></tr></thead><tbody>'.$rows.'</tbody></table>');
    }

    public function save(): void
    {
        $d = $this->form->getState();
        $s = app(SettingsRepository::class);
        $oldPlan = Subscription::plan();
        $oldExp = Subscription::expiresOn()?->toDateString();
        $exp = $d['plan'] === 'lifetime' ? null : ($d['expires'] ?? null);

        $s->setMany([
            Subscription::K_PLAN => $d['plan'],
            Subscription::K_EXPIRES => $exp ? CarbonImmutable::parse($exp)->toDateString() : null,
            Subscription::K_GRACE => (string) (int) ($d['grace'] ?? Subscription::DEFAULT_GRACE),
            Subscription::K_AMOUNT => $d['amount'] ?? null, Subscription::K_PAY_TO => $d['pay_to'] ?? null,
            Subscription::K_PHONE => $d['phone'] ?? null, Subscription::K_NOTE => $d['note'] ?? null,
        ]);
        $newExp = Subscription::expiresOn()?->toDateString();
        if ($oldPlan !== $d['plan'] || $oldExp !== $newExp) {
            Subscription::log($oldPlan !== $d['plan'] ? 'plan: '.$d['plan'] : 'date set', $oldExp, $newExp, auth()->user());
        }
        $this->fillForm();
        Notification::make()->title('Subscription saved')->success()->send();
    }
}
