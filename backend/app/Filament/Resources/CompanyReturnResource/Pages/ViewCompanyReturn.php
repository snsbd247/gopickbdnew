<?php

namespace App\Filament\Resources\CompanyReturnResource\Pages;

use App\Filament\Resources\CompanyReturnResource;
use App\Models\Account;
use App\Models\CompanyReturn;
use App\Services\Pharmacy\CompanyReturns;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Exceptions\Halt;
use RuntimeException;

class ViewCompanyReturn extends ViewRecord
{
    protected static string $resource = CompanyReturnResource::class;
    protected static string $view = 'filament.pharmacy.return';

    public function getTitle(): string
    {
        return $this->record->return_no.' — '.$this->record->supplier->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('printReturn')->label('Print')->icon('heroicon-o-printer')->color('gray')->url(fn () => route('admin.pharmacy.return', $this->record->id))->openUrlInNewTab(),
            Action::make('settle')->label('Company answered')->icon('heroicon-o-check')->visible(fn () => $this->record->status === CompanyReturn::SENT && Permissions::can('pharmacy_returns', 'edit'))
                ->modalDescription('If they gave new medicines instead, enter those as a purchase first, then choose "Taken off our bill".')
                ->fillForm(fn () => ['as' => 'bill', 'amount' => $this->record->value])
                ->form([
                    Forms\Components\Radio::make('as')->label('What did the company give?')->options(CompanyReturn::AS)->required()->live(),
                    Forms\Components\TextInput::make('amount')->numeric()->minValue(0.01)->required()->prefix('৳')->hidden(fn (Get $get) => $get('as') === 'none'),
                    Forms\Components\Select::make('account_id')->label('Money went to')->required()->visible(fn (Get $get) => $get('as') === 'money')
                        ->options(fn () => Account::where('is_cash_bank', true)->where('is_active', true)->orderBy('code')->pluck('name', 'id')),
                ])
                ->action(function (array $data) {
                    abort_unless(Permissions::can('pharmacy_returns', 'edit'), 403);
                    try {
                        app(CompanyReturns::class)->settle($this->record, $data['as'], (float) ($data['amount'] ?? 0), isset($data['account_id']) ? (int) $data['account_id'] : null);
                        $this->record->refresh();
                        Notification::make()->title('Saved')->success()->send();
                    } catch (RuntimeException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                        throw new Halt;
                    }
                }),
        ];
    }
}
