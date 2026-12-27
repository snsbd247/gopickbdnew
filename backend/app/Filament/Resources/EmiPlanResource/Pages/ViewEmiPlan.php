<?php

namespace App\Filament\Resources\EmiPlanResource\Pages;

use App\Filament\Resources\EmiPlanResource;
use App\Services\Emi\Emi;
use App\Services\Payments\CustomerPayments;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\MaxWidth;
use Filament\Support\Exceptions\Halt;
use RuntimeException;

class ViewEmiPlan extends ViewRecord
{
    protected static string $resource = EmiPlanResource::class;
    protected static string $view = 'filament.emi.view';

    public function getTitle(): string
    {
        return $this->record->plan_no.' — '.$this->record->customer->name;
    }

    /** @return array{rows: array, due: float, overdue: float, late: int, next: ?array, state: string} */
    public function status(): array
    {
        return app(Emi::class)->status($this->record);
    }

    protected function getHeaderActions(): array
    {
        $st = $this->status();

        return [
            Action::make('pay')->label('Take instalment')->icon('heroicon-o-banknotes')->visible(fn () => Permissions::can('emi', 'edit') && $st['due'] > 0)
                ->fillForm(fn () => ['amount' => $st['overdue'] > 0 ? $st['overdue'] : ($st['next']['left'] ?? $st['due']), 'method' => 'cash'])
                ->form([Forms\Components\TextInput::make('amount')->numeric()->minValue(1)->maxValue($st['due'])->required()->prefix('৳')->helperText('Left in all: ৳'.number_format($st['due'], 2)), ...$this->how()])
                ->action(fn (array $data) => $this->run('edit', fn () => app(Emi::class)->pay($this->record, (float) $data['amount'], $data['method'], $data['reference'] ?? null, auth()->user()), 'Payment saved')),
            Action::make('printPaper')->label('Agreement')->icon('heroicon-o-printer')->color('gray')->url(fn () => route('admin.emi.print', $this->record->id))->openUrlInNewTab(),
            Action::make('editDetails')->label('Edit details')->icon('heroicon-o-pencil-square')->color('gray')->visible(fn () => Permissions::can('emi', 'edit'))->modalWidth(MaxWidth::ThreeExtraLarge)
                ->fillForm(fn () => ['customer_nid' => $this->record->customer_nid, 'guarantor_nid' => $this->record->guarantor_nid] + $this->record->only('guarantor_name', 'guarantor_phone', 'guarantor_relation', 'guarantor_address', 'photos', 'note', 'late_fee', 'grace_days'))
                ->form([
                    Forms\Components\TextInput::make('late_fee')->label('Fine for a late instalment')->numeric()->minValue(0)->maxValue(100000)->prefix('৳')->required()->helperText('Fines already added do not change.'),
                    Forms\Components\TextInput::make('grace_days')->label('Days allowed after the date')->integer()->minValue(0)->maxValue(60)->required(),
                    ...EmiPlanResource::people(),
                ])
                ->action(fn (array $data) => $this->run('edit', fn () => $this->record->update(['photos' => array_values($data['photos'] ?? []) ?: null] + $data), 'Saved')),
            Action::make('cancelEmi')->label('Remove EMI')->icon('heroicon-o-trash')->color('danger')->visible(fn () => Permissions::can('emi', 'delete'))->requiresConfirmation()
                ->modalDescription('The instalments, guarantor and papers are deleted. The bill and the money already taken stay; the rest is ordinary due again.')
                ->action(function () {
                    $this->run('delete', fn () => app(Emi::class)->cancel($this->record), 'EMI removed', false);
                    $this->redirect(EmiPlanResource::getUrl());
                }),
        ];
    }

    private function how(): array
    {
        return [
            Forms\Components\Select::make('method')->options(fn () => CustomerPayments::methods())->default('cash')->required()->selectablePlaceholder(false),
            Forms\Components\TextInput::make('reference')->label('Reference / TrxID')->maxLength(100),
        ];
    }

    public function fineAction(): Action
    {
        return Action::make('fine')->label('Take fine')->size('sm')->modalHeading('Take the late fine')->fillForm(['method' => 'cash'])->form($this->how())
            ->action(fn (array $data, array $arguments) => $this->run('edit', fn () => app(Emi::class)->collectFine($this->record->fines()->findOrFail((int) ($arguments['id'] ?? 0)), $data['method'], $data['reference'] ?? null, auth()->user()), 'Fine taken'));
    }

    public function waiveAction(): Action
    {
        return Action::make('waive')->label('Forgive')->size('sm')->color('gray')->requiresConfirmation()->modalHeading('Forgive this fine?')
            ->action(fn (array $arguments) => $this->run('delete', fn () => app(Emi::class)->waiveFine($this->record->fines()->findOrFail((int) ($arguments['id'] ?? 0)), auth()->user()), 'Fine forgiven'));
    }

    public function allowed(string $ability): bool
    {
        return Permissions::can('emi', $ability);
    }

    private function run(string $ability, callable $fn, string $ok, bool $refresh = true): void
    {
        abort_unless(Permissions::can('emi', $ability), 403);
        try {
            $fn();
            $refresh ? $this->record = $this->record->fresh() : null;
            Notification::make()->title($ok)->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            throw new Halt;
        }
    }
}
