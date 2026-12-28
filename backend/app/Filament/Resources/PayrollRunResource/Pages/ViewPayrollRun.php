<?php

namespace App\Filament\Resources\PayrollRunResource\Pages;

use App\Filament\Resources\PayrollRunResource;
use App\Filament\Support\Ui;
use App\Models\Account;
use App\Models\Payslip;
use App\Services\Hrm\PayrollService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Throwable;

/** এক মাসের বেতন: payslip-এর ঘর (ওভারটাইম, বোনাস, কাটা) বদলালেই আবার হিসাব; অনুমোদন; পেমেন্ট */
class ViewPayrollRun extends Page
{
    use InteractsWithRecord;

    protected static string $resource = PayrollRunResource::class;
    protected static string $view = 'filament.pages.payroll-view';

    /** @var array<int, array<string, mixed>> */
    public array $edit = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->fillEdit();
    }

    private function fillEdit(): void
    {
        $this->edit = $this->record->payslips()->get()->mapWithKeys(fn (Payslip $p) => [$p->id => [
            'overtime_hours' => (float) $p->overtime_hours ?: '', 'bonus' => (float) $p->bonus ?: '', 'other_deduction' => (float) $p->other_deduction ?: '',
            'commission' => (float) $p->commission ?: '', 'late_deduction' => (float) $p->late_deduction ?: '',
            'absent_days' => (float) $p->absent_days, 'advance_deduction' => (float) $p->advance_deduction,
        ]])->all();
    }

    public function getTitle(): string
    {
        return 'Payroll — '.$this->record->label();
    }

    /** ঘর বদলানো: Payroll-এর "Edit" টিক লাগে, শুধু দেখা নয় */
    public function canChange(): bool
    {
        return \App\Support\Permissions::allows(auth()->user(), 'payroll', 'edit');
    }

    public function updatedEdit($value, $key): void
    {
        abort_unless($this->canChange(), 403);
        [$id] = explode('.', $key);
        try {
            app(PayrollService::class)->update(Payslip::where('payroll_run_id', $this->record->id)->findOrFail((int) $id), $this->edit[$id]);
            $this->record->refresh();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    private function run(callable $fn, string $ok): void
    {
        try {
            $fn(app(PayrollService::class));
            $this->record->refresh();
            Notification::make()->title($ok)->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    /** একজনকে বেতন (পুরো বা আংশিক) — সারির "Pay" বাটন */
    public function payOneAction(): Action
    {
        $slip = fn (array $arguments) => Payslip::with('employee')->where('payroll_run_id', $this->record->id)->find((int) ($arguments['payslip'] ?? 0));

        return Action::make('payOne')->label('Pay')->color('success')->icon('heroicon-o-banknotes')
            ->modalHeading(fn (array $arguments) => 'Pay '.($slip($arguments)?->employee?->name ?? 'salary'))
            ->modalDescription(fn (array $arguments) => ($p = $slip($arguments)) ? 'Net '.Ui::money($p->net).' · paid '.Ui::money($p->paid_amount).' · due '.Ui::money($p->due()) : null)
            ->fillForm(fn (array $arguments) => ['amount' => $slip($arguments)?->due(), 'method' => $slip($arguments)?->employee?->salary_method ?: 'cash', 'paid_on' => now()->toDateString()])
            ->form([
                Forms\Components\Grid::make(2)->schema([
                    Forms\Components\TextInput::make('amount')->label('Amount')->numeric()->minValue(1)->required()->prefix('৳'),
                    Forms\Components\DatePicker::make('paid_on')->label('Paid on')->required()->native(false)->maxDate(now()),
                    Forms\Components\Select::make('method')->label('Paid by')->options(\App\Models\SalaryPayment::METHODS)->required(),
                    Forms\Components\Select::make('account_id')->label('Paid from')->options(fn () => Account::cashBankOptions())
                        ->visible(fn () => \App\Support\Modules::enabled('accounting')),
                ]),
                Forms\Components\TextInput::make('reference')->label('bKash TrxID / cheque no.')->maxLength(100),
                Forms\Components\TextInput::make('note')->maxLength(255),
            ])
            ->action(function (array $data, array $arguments) use ($slip) {
                $p = $slip($arguments);
                abort_unless($p, 404);
                $this->run(fn ($s) => $s->payOne($p, (float) $data['amount'], $data, auth()->user()), 'Payment saved');
            });
    }

    protected function getHeaderActions(): array
    {
        $r = $this->record;

        return [
            Action::make('back')->label('All payrolls')->color('gray')->url(PayrollRunResource::getUrl()),
            \Filament\Actions\ActionGroup::make([
                Action::make('sheet')->label('Salary sheet (A4)')->icon('heroicon-o-table-cells')
                    ->url(route('admin.salary-sheet', ['run' => $r->id]), shouldOpenInNewTab: true),
                Action::make('sheetXlsx')->label('Salary sheet (Excel)')->icon('heroicon-o-arrow-down-tray')
                    ->url(route('admin.salary-sheet', ['run' => $r->id, 'format' => 'xlsx'])),
                Action::make('print')->label('All payslips')->icon('heroicon-o-printer')
                    ->url(route('admin.print', ['type' => 'payroll', 'id' => $r->id]), shouldOpenInNewTab: true),
            ])->label('Print / Excel')->icon('heroicon-o-printer')->color('gray')->button(),
            Action::make('bonus')->label('Festival bonus')->icon('heroicon-o-gift')->color('gray')->visible(fn () => $r->status === 'draft')
                ->modalDescription('Adds the bonus to every payslip of this month. It replaces any bonus already typed in.')
                ->form([
                    Forms\Components\TextInput::make('note')->label('Bonus name')->placeholder('Eid-ul-Fitr bonus')->maxLength(60),
                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\TextInput::make('percent')->label('Percent')->numeric()->minValue(1)->maxValue(500)->required()->suffix('%')->default(50),
                        Forms\Components\Select::make('base')->label('Of')->options(['basic' => 'Basic salary', 'gross' => 'Basic + allowances'])->default('basic')->required(),
                    ]),
                    Forms\Components\TextInput::make('min_months')->label('Only staff who joined at least … months ago')->numeric()->integer()->minValue(0)->maxValue(120)->default(0)
                        ->helperText('0 = everyone gets it.'),
                ])
                ->action(fn (array $data) => $this->run(fn ($s) => $s->festivalBonus($this->record, (float) $data['percent'], $data['base'], (int) ($data['min_months'] ?? 0), $data['note'] ?? null), 'Bonus added')),
            Action::make('rebuild')->label('Rebuild')->icon('heroicon-o-arrow-path')->color('gray')->visible(fn () => $r->status === 'draft')
                ->requiresConfirmation()->modalDescription('Rebuilds from the latest attendance, leave and salaries. What you typed (overtime, bonus, commission, cuts) is cleared.')
                ->action(function () {
                    try {
                        $new = app(PayrollService::class)->regenerate($this->record, auth()->user());
                        $this->redirect(PayrollRunResource::getUrl('view', ['record' => $new]));
                    } catch (Throwable $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('approve')->label('Approve')->icon('heroicon-o-check')->color('success')->visible(fn () => $r->status === 'draft')
                ->requiresConfirmation()->modalDescription('Locks the payslips, takes advance installments and books the salary cost.')
                ->action(fn () => $this->run(fn ($s) => $s->approve($this->record), 'Payroll approved')),
            Action::make('pay')->label('Pay everyone')->icon('heroicon-o-banknotes')->color('success')->visible(fn () => $r->status === 'approved')
                ->modalDescription('Pays what is still due to every staff member. To pay one person or part of a salary, use Pay on their row.')
                ->form([
                    Forms\Components\DatePicker::make('paid_on')->label('Paid on')->default(now())->required()->native(false)->maxDate(now()),
                    Forms\Components\Select::make('account_id')->label('Paid from')->options(fn () => Account::cashBankOptions())
                        ->visible(fn () => \App\Support\Modules::enabled('accounting')),
                ])
                ->action(fn (array $data) => $this->run(fn ($s) => $s->pay($this->record, ! empty($data['account_id']) ? (int) $data['account_id'] : null,
                    ['paid_on' => $data['paid_on'] ?? null], auth()->user()), 'Salaries paid')),
        ];
    }
}
