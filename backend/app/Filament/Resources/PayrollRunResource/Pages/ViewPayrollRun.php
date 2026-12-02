<?php

namespace App\Filament\Resources\PayrollRunResource\Pages;

use App\Filament\Resources\PayrollRunResource;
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
            'absent_days' => (float) $p->absent_days, 'advance_deduction' => (float) $p->advance_deduction,
        ]])->all();
    }

    public function getTitle(): string
    {
        return 'Payroll — '.$this->record->label();
    }

    public function updatedEdit($value, $key): void
    {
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

    protected function getHeaderActions(): array
    {
        $r = $this->record;

        return [
            Action::make('back')->label('All payrolls')->color('gray')->url(PayrollRunResource::getUrl()),
            Action::make('print')->label('Print payslips')->icon('heroicon-o-printer')->color('gray')
                ->url(route('admin.print', ['type' => 'payroll', 'id' => $r->id]), shouldOpenInNewTab: true),
            Action::make('rebuild')->label('Rebuild')->icon('heroicon-o-arrow-path')->color('gray')->visible($r->status === 'draft')
                ->requiresConfirmation()->modalDescription('Rebuilds from the latest attendance, leave and salaries. Your overtime/bonus entries are cleared.')
                ->action(function () {
                    try {
                        $new = app(PayrollService::class)->regenerate($this->record, auth()->user());
                        $this->redirect(PayrollRunResource::getUrl('view', ['record' => $new]));
                    } catch (Throwable $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('approve')->label('Approve')->icon('heroicon-o-check')->color('success')->visible($r->status === 'draft')
                ->requiresConfirmation()->modalDescription('Locks the payslips, takes advance installments and books the salary cost.')
                ->action(fn () => $this->run(fn ($s) => $s->approve($this->record), 'Payroll approved')),
            Action::make('pay')->label('Mark as paid')->icon('heroicon-o-banknotes')->color('success')->visible($r->status === 'approved')
                ->form([Forms\Components\Select::make('account_id')->label('Paid from')->options(fn () => Account::cashBankOptions())
                    ->visible(fn () => \App\Support\Modules::enabled('accounting'))])
                ->action(fn (array $data) => $this->run(fn ($s) => $s->pay($this->record, ! empty($data['account_id']) ? (int) $data['account_id'] : null), 'Payroll marked as paid')),
        ];
    }
}
