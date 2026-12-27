<?php

namespace App\Filament\Resources\LoanResource\Pages;

use App\Filament\Resources\LoanResource;
use App\Filament\Support\RunsService;
use App\Models\Account;
use App\Services\Loans\Loans;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Resources\Pages\ViewRecord;

class ViewLoan extends ViewRecord
{
    use RunsService;

    protected static string $resource = LoanResource::class;
    protected static string $view = 'filament.loans.view';

    public function getTitle(): string
    {
        return $this->record->loan_no.' — '.$this->record->lender;
    }

    protected function getHeaderActions(): array
    {
        $can = fn (string $a) => Permissions::can('loans', $a);
        $next = fn () => $this->record->next();
        $pay = fn (string $name, string $label, string $text) => Action::make($name)->label($label)->visible(fn () => $can('edit') && $next())->modalDescription($text)
            ->form([
                Forms\Components\DatePicker::make('paid_on')->label('Paid on')->native(false)->displayFormat('d M Y')->maxDate(today())->default(fn () => today()->toDateString())->required(),
                Forms\Components\Select::make('account_id')->label('Paid from')->options(fn () => Account::cashBankOptions())->required(),
                Forms\Components\TextInput::make('principal')->label('Loan part')->numeric()->minValue(0)->required()->prefix('৳')->readOnly($name === 'payAll'),
                Forms\Components\TextInput::make('interest')->label('Interest')->numeric()->minValue(0)->default(0)->prefix('৳'),
                Forms\Components\TextInput::make('extra')->label('Fine or charge')->numeric()->minValue(0)->default(0)->prefix('৳'),
            ])->action(fn (array $data) => $this->go('loans', 'edit', fn () => app(Loans::class)->pay($this->record, $data, auth()->user()), 'Payment saved', true));

        return [
            $pay('pay', 'Pay instalment', 'If the bank took another amount, write it here. The rest is divided again.')->icon('heroicon-o-banknotes')
                ->fillForm(fn () => ['paid_on' => today()->toDateString(), 'principal' => $next()->principal, 'interest' => $next()->interest, 'extra' => 0, 'account_id' => $this->record->instalments->whereNotNull('account_id')->last()?->account_id ?? $this->record->account_id]),
            $pay('payAll', 'Pay all that is left', 'The loan is closed with this payment.')->icon('heroicon-o-check-badge')->color('gray')
                ->fillForm(fn () => ['paid_on' => today()->toDateString(), 'principal' => $this->record->left(), 'interest' => 0, 'extra' => 0]),
            Action::make('undo')->label('Undo last payment')->icon('heroicon-o-arrow-uturn-left')->color('gray')->visible(fn () => $can('delete') && $this->record->instalments->whereNotNull('paid_on')->isNotEmpty())->requiresConfirmation()
                ->modalDescription('The voucher is reversed and the instalment is unpaid again.')->action(fn () => $this->go('loans', 'delete', fn () => app(Loans::class)->undo($this->record, auth()->user()), 'Payment removed', true)),
            Action::make('remove')->label('Delete')->icon('heroicon-o-trash')->color('danger')->visible(fn () => $can('delete') && $this->record->instalments->whereNotNull('paid_on')->isEmpty())->requiresConfirmation()
                ->action(function () {
                    $this->go('loans', 'delete', fn () => app(Loans::class)->remove($this->record), 'Loan deleted');
                    $this->redirect(LoanResource::getUrl());
                }),
        ];
    }
}
