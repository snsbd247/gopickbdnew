<?php

namespace App\Filament\Resources\ContractResource\Pages;

use App\Filament\Resources\ContractResource;
use App\Models\ContractBill;
use App\Services\Contracts\Contracts;
use App\Services\Payments\CustomerPayments;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Exceptions\Halt;
use RuntimeException;

class ViewContract extends ViewRecord
{
    protected static string $resource = ContractResource::class;
    protected static string $view = 'filament.contracts.view';

    public function getTitle(): string
    {
        return $this->record->contract_no.' — '.$this->record->customer->name;
    }

    protected function getHeaderActions(): array
    {
        $can = fn () => Permissions::can('contracts', 'edit');
        $set = fn (string $name, string $label, string $to, string $color, array $from) => Action::make($name)->label($label)->color($color)->requiresConfirmation()
            ->visible(fn () => $can() && in_array($this->record->status, $from, true))->action(fn () => $this->run(fn () => app(Contracts::class)->setStatus($this->record, $to), 'Saved'));

        return [
            Action::make('billNow')->label('Make the bill now')->icon('heroicon-o-document-plus')->visible(fn () => $can() && $this->record->kind === 'garage')
                ->requiresConfirmation()->modalDescription('All job cards billed up to now that are not in an earlier bill.')
                ->action(fn () => $this->run(fn () => app(Contracts::class)->billNext($this->record, auth()->user(), now: true) ?? throw new RuntimeException('No new job cards to bill.'), 'Bill made')),
            Action::make('printContract')->label('Print')->icon('heroicon-o-printer')->color('gray')->url(fn () => route('admin.contracts.print', $this->record->id))->openUrlInNewTab(),
            $set('pause', 'Pause', 'paused', 'gray', ['active']), $set('resume', 'Start again', 'active', 'success', ['paused']), $set('endIt', 'End', 'ended', 'danger', ['active', 'paused']),
            EditAction::make(),
        ];
    }

    public function payAction(): Action
    {
        $bill = fn (array $a) => $this->record->bills()->findOrFail((int) ($a['id'] ?? 0));

        return Action::make('pay')->label('Take money')->size('sm')->icon('heroicon-o-banknotes')
            ->fillForm(fn (array $arguments) => ['amount' => $bill($arguments)->due(), 'method' => 'cash'])
            ->form([
                Forms\Components\TextInput::make('amount')->numeric()->minValue(1)->required()->prefix('৳'),
                Forms\Components\Select::make('method')->options(fn () => CustomerPayments::methods())->required(),
                Forms\Components\TextInput::make('reference')->label('Reference / TrxID')->maxLength(100),
            ])
            ->action(fn (array $data, array $arguments) => $this->run(fn () => app(Contracts::class)->pay($bill($arguments), (float) $data['amount'], $data['method'], $data['reference'] ?? null, auth()->user()), 'Payment saved'));
    }

    public function canPay(ContractBill $b): bool
    {
        return Permissions::can('contracts', 'edit') && $b->due() > 0;
    }

    private function run(callable $fn, string $ok): void
    {
        abort_unless(Permissions::can('contracts', 'edit'), 403);
        try {
            $fn();
            $this->record->refresh();
            Notification::make()->title($ok)->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            throw new Halt;
        }
    }
}
