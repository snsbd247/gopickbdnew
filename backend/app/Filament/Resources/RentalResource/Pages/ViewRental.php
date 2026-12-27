<?php

namespace App\Filament\Resources\RentalResource\Pages;

use App\Filament\Resources\RentalResource;
use App\Filament\Support\RunsService;
use App\Services\Payments\CustomerPayments;
use App\Services\Rentals\Rentals;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Pages\ViewRecord;

class ViewRental extends ViewRecord
{
    use RunsService;

    protected static string $resource = RentalResource::class;
    protected static string $view = 'filament.rentals.view';

    public function getTitle(): string
    {
        return $this->record->rental_no.' — '.$this->record->customer->name;
    }

    private function how(string $name = 'method', string $label = 'Paid by'): Forms\Components\Select
    {
        return Forms\Components\Select::make($name)->label($label)->options(fn () => CustomerPayments::methods())->default('cash')->required()->selectablePlaceholder(false);
    }

    protected function getHeaderActions(): array
    {
        $r = $this->record;
        $can = fn (string ...$st) => Permissions::can('rentals', 'edit') && in_array($this->record->status, $st, true);
        $svc = fn () => app(Rentals::class);
        $money = fn (string $k, string $l) => Forms\Components\TextInput::make($k)->label($l)->numeric()->minValue(0)->default(0)->required()->prefix('৳');

        return [
            Action::make('takeDeposit')->label('Take deposit')->icon('heroicon-o-lock-closed')->color('gray')->visible(fn () => $can('booked', 'out') && $this->record->deposit > 0 && $this->record->deposit_paid <= 0)
                ->fillForm(fn () => ['amount' => $this->record->deposit, 'method' => 'cash'])->form([Forms\Components\TextInput::make('amount')->numeric()->minValue(1)->required()->prefix('৳'), $this->how()])
                ->action(fn (array $data) => $this->go('rentals', 'edit', fn () => $svc()->takeDeposit($this->record, (float) $data['amount'], $data['method']), 'Deposit taken', true)),
            Action::make('handOut')->label('Give the items')->icon('heroicon-o-arrow-up-tray')->visible(fn () => $can('booked'))
                ->modalDescription(fn () => 'The rent bill is made: Tk '.number_format(Rentals::total($this->record), 2).'. What is not paid now goes to the due.')
                ->fillForm(fn () => ['paid' => Rentals::total($this->record), 'method' => 'cash'])
                ->form([$money('paid', 'Rent paid now'), $this->how(), Forms\Components\TextInput::make('reference')->label('Reference / TrxID')->maxLength(100)])
                ->action(fn (array $data) => $this->go('rentals', 'edit', fn () => $svc()->handOut($this->record, $data, auth()->user()), 'Items given', true)),
            Action::make('takeBack')->label('Take back')->icon('heroicon-o-arrow-down-tray')->visible(fn () => $can('out'))
                ->modalDescription(fn () => collect([$this->record->isLate() ? 'Late since '.$this->record->ends_at->format('j M, g:i A').'.' : null, $this->record->due() > 0 ? 'Rent due: Tk '.number_format($this->record->due(), 2).'.' : null, $this->record->deposit_paid > 0 ? 'Deposit held: Tk '.number_format($this->record->deposit_paid, 2).'. Due, late and damage money is cut from it first, the rest is given back.' : null])->filter()->implode(' ') ?: 'Check the items before you save.')
                ->fillForm(fn () => ['late' => Rentals::lateCharge($this->record->loadMissing('lines')), 'damage' => 0, 'back_method' => $this->record->deposit_method ?? 'cash'])
                ->form([
                    Forms\Components\Grid::make(2)->schema([$money('late', 'For being late'), $money('damage', 'For damage or loss')]),
                    Forms\Components\TextInput::make('damage_note')->label('What was damaged')->maxLength(150),
                    $this->how('back_method', 'Deposit given back by')->visible(fn () => $this->record->deposit_paid > 0),
                ])
                ->action(fn (array $data) => $this->go('rentals', 'edit', fn () => $svc()->giveBack($this->record, $data, auth()->user()), 'Items are back', true)),
            Action::make('printPaper')->label('Print')->icon('heroicon-o-printer')->color('gray')->url(fn () => route('admin.rentals.print', $r->id))->openUrlInNewTab(),
            EditAction::make()->color('gray')->visible(fn () => RentalResource::canEdit($this->record)),
            Action::make('cancelBooking')->label('Cancel booking')->icon('heroicon-o-x-circle')->color('danger')->visible(fn () => Permissions::can('rentals', 'delete') && $this->record->status === 'booked')->requiresConfirmation()
                ->modalDescription(fn () => $this->record->deposit_paid > 0 ? 'Give back the deposit of Tk '.number_format($this->record->deposit_paid, 2).'.' : 'The items are free for others again.')
                ->form(fn () => $this->record->deposit_paid > 0 ? [$this->how('back_method', 'Given back by')] : [])
                ->action(fn (array $data) => $this->go('rentals', 'delete', fn () => $svc()->cancel($this->record, $data['back_method'] ?? null, auth()->user()), 'Booking cancelled', true)),
        ];
    }
}
