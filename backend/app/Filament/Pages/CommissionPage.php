<?php

namespace App\Filament\Pages;

use App\Models\CommissionRule;
use App\Models\Employee;
use App\Services\Hrm\Commissions;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/** বিক্রির কমিশন (v1.47.0, plan.md §১৪.ট-১১): নিয়ম + মাসের হিসাব (payroll-এ নিজে থেকে বসে) */
class CommissionPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';
    protected static ?string $title = 'Sales commission';
    protected static ?string $slug = 'hr/commission';
    protected static string $view = 'filament.pages.commission';
    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public string $month = '';

    public static function canAccess(): bool
    {
        return Commissions::on() && Permissions::canOpen(static::class);
    }

    public function mount(): void
    {
        $this->updatedMonth();
    }

    public function updatedMonth(): void
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month)) {
            $this->month = now()->format('Y-m');
        }
    }

    public function shiftMonth(int $by): void
    {
        $this->month = Carbon::parse($this->month.'-01')->addMonths($by)->format('Y-m');
    }

    public function editable(): bool
    {
        return Permissions::can('commission', 'edit');
    }

    public function ruleList(): Collection
    {
        return CommissionRule::orderByDesc('is_active')->orderBy('id')->get();
    }

    public function rows(): Collection
    {
        return collect(app(Commissions::class)->month($this->month))->sortByDesc('net')->values();
    }

    /** নিয়মটা কার জন্য */
    public function who(CommissionRule $r): string
    {
        if (! $r->employee_ids) {
            return 'All staff with a login';
        }

        return Employee::whereIn('id', $r->employee_ids)->orderBy('name')->pluck('name')->implode(', ') ?: '—';
    }

    private static function schema(): array
    {
        return [
            Forms\Components\TextInput::make('name')->label('Name')->required()->maxLength(100)->placeholder('Shop sales commission')
                ->helperText('Shown on the payslip.'),
            Forms\Components\Radio::make('type')->label('How is it counted?')->options(CommissionRule::TYPES)->default('percent')->required()->live(),
            Forms\Components\TextInput::make('percent')->label('Percent of the person\'s sales')->numeric()->minValue(0.01)->maxValue(100)->suffix('%')->required()
                ->visible(fn (Forms\Get $get) => $get('type') === 'percent'),
            Forms\Components\Repeater::make('steps')->label('Steps')->addActionLabel('Add step')->minItems(1)->maxItems(10)->defaultItems(1)->columns(2)->reorderable(false)
                ->helperText('Only the highest step reached is paid, not all of them together.')
                ->visible(fn (Forms\Get $get) => $get('type') === 'target')
                ->schema([
                    Forms\Components\TextInput::make('from')->label('Sales of at least')->numeric()->minValue(1)->required()->prefix('৳')->distinct(),
                    Forms\Components\TextInput::make('amount')->label('Bonus')->numeric()->minValue(1)->required()->prefix('৳'),
                ]),
            Forms\Components\CheckboxList::make('sources')->label('Which sales count')->options(CommissionRule::SOURCES)->default(array_keys(CommissionRule::SOURCES))->required()->columns(3),
            Forms\Components\Select::make('employee_ids')->label('Who gets it')->multiple()->searchable()->placeholder('All staff with a login')
                ->options(fn () => Employee::whereNotNull('user_id')->where('status', 'active')->orderBy('name')->pluck('name', 'id')),
            Forms\Components\Toggle::make('is_active')->label('In use')->default(true),
        ];
    }

    private function store(array $data, ?CommissionRule $r = null): void
    {
        abort_unless($this->editable(), 403);
        $all = count($data['sources'] ?? []) === count(CommissionRule::SOURCES);
        ($r ?? new CommissionRule)->fill([
            'name' => $data['name'], 'type' => $data['type'], 'percent' => $data['type'] === 'percent' ? $data['percent'] : 0,
            'steps' => $data['type'] === 'target' ? collect($data['steps'] ?? [])->map(fn ($s) => ['from' => (float) $s['from'], 'amount' => (float) $s['amount']])->sortBy('from')->values()->all() : null,
            'sources' => $all ? null : array_values($data['sources']),
            'employee_ids' => ! empty($data['employee_ids']) ? array_map('intval', $data['employee_ids']) : null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ])->save();
        Notification::make()->title('Rule saved')->success()->send();
    }

    public function editRuleAction(): Action
    {
        return Action::make('editRule')->label('Edit')->link()->modalHeading('Edit rule')->visible(fn () => $this->editable())
            ->fillForm(function (array $arguments) {
                $r = CommissionRule::findOrFail((int) $arguments['id']);

                return ['sources' => $r->sourceKeys()] + $r->only(['name', 'type', 'percent', 'steps', 'employee_ids', 'is_active']);
            })
            ->form(self::schema())
            ->action(fn (array $data, array $arguments) => $this->store($data, CommissionRule::findOrFail((int) $arguments['id'])));
    }

    public function deleteRuleAction(): Action
    {
        return Action::make('deleteRule')->label('Delete')->link()->color('danger')->requiresConfirmation()->visible(fn () => $this->editable())
            ->modalDescription('Payslips already made keep their commission.')
            ->action(function (array $arguments) {
                abort_unless($this->editable(), 403);
                CommissionRule::findOrFail((int) $arguments['id'])->delete();
                Notification::make()->title('Rule deleted')->success()->send();
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')->label('Add rule')->icon('heroicon-o-plus')->visible(fn () => $this->editable())
                ->modalHeading('Add commission rule')->form(self::schema())->action(fn (array $data) => $this->store($data)),
        ];
    }
}
