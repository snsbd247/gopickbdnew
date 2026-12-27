<?php

namespace App\Filament\Resources\FleetVehicleResource\Pages;

use App\Filament\Resources\FleetVehicleResource;
use App\Filament\Support\RunsService;
use App\Models\Account;
use App\Models\Expense;
use App\Models\FleetLog;
use App\Services\Fleet\Fleet;
use App\Support\Modules;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Resources\Pages\ViewRecord;
use Livewire\Attributes\Url;

class ViewFleetVehicle extends ViewRecord
{
    use RunsService;

    protected static string $resource = FleetVehicleResource::class;
    protected static string $view = 'filament.fleet.view';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->fix();
    }

    public function updated(): void
    {
        $this->fix();
    }

    private function fix(): void
    {
        $ok = fn (string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
        $this->from = $ok($this->from) ? $this->from : now()->startOfMonth()->toDateString();
        $this->to = $ok($this->to) && $this->to >= $this->from ? $this->to : max($this->from, today()->toDateString());
    }

    public function getTitle(): string
    {
        return $this->record->plate.' — '.$this->record->name;
    }

    public function allowed(string $a): bool
    {
        return Permissions::can('fleet', $a);
    }

    protected function getHeaderActions(): array
    {
        $cost = fn (Get $get) => $get('kind') !== 'km';

        return [
            Action::make('addLog')->label('Write cost or km')->icon('heroicon-o-plus')->visible(fn () => Permissions::can('fleet', 'create') && $this->record->is_active)
                ->form([
                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\Select::make('kind')->label('What')->options(array_map(fn ($k) => $k[0], FleetLog::KINDS))->default('fuel')->required()->selectablePlaceholder(false)->live(),
                        Forms\Components\DatePicker::make('logged_on')->label('Date')->native(false)->displayFormat('d M Y')->maxDate(today())->default(fn () => today()->toDateString())->required(),
                        Forms\Components\TextInput::make('km')->label('Meter now')->integer()->minValue(0)->maxValue(9999999)->suffix('km')->required(fn (Get $get) => $get('kind') === 'km')->helperText('Needed to know the cost of a kilometre.'),
                        Forms\Components\TextInput::make('litres')->numeric()->minValue(0.01)->maxValue(9999)->suffix('L')->visible(fn (Get $get) => $get('kind') === 'fuel'),
                        Forms\Components\TextInput::make('amount')->numeric()->minValue(1)->maxValue(99999999)->required()->prefix('৳')->visible($cost),
                        Forms\Components\Select::make('method')->label('Paid by')->options(Expense::METHODS)->default('cash')->required()->visible($cost),
                        Forms\Components\Select::make('account_id')->label('Paid from (account)')->options(fn () => Account::cashBankOptions())->placeholder('Same as paid by')->visible(fn (Get $get) => $cost($get) && Modules::enabled('accounting')),
                    ]),
                    Forms\Components\TextInput::make('note')->maxLength(300)->placeholder('Brake shoe changed'),
                ])
                ->action(fn (array $data) => $this->go('fleet', 'create', fn () => app(Fleet::class)->add($this->record, $data, auth()->user()), 'Saved', true)),
            EditAction::make(),
        ];
    }

    public function removeLogAction(): Action
    {
        return Action::make('removeLog')->label('Delete')->iconButton()->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()->modalHeading('Delete this entry?')->modalDescription('Its expense is deleted too.')
            ->action(fn (array $arguments) => $this->go('fleet', 'delete', fn () => app(Fleet::class)->remove($this->record->logs()->findOrFail((int) ($arguments['id'] ?? 0))), 'Deleted', true));
    }
}
