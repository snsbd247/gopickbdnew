<?php

namespace App\Filament\Resources\RepairJobResource\Pages;

use App\Filament\Resources\RepairJobResource;
use App\Filament\Support\ProductPicker;
use App\Filament\Support\Ui;
use App\Models\RepairJob;
use App\Models\RepairPayment;
use App\Services\Repair\Repairs;
use App\Support\Permissions;
use Filament\Actions;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Exceptions\Halt;
use RuntimeException;

/** জব কার্ডের পাতা: স্ট্যাটাস, পার্টস, অগ্রিম, Deliver ও বিল, বাতিল */
class ViewRepairJob extends ViewRecord
{
    protected static string $resource = RepairJobResource::class;
    protected static string $view = 'filament.resources.repair-job-resource.pages.view-repair-job';

    public function mount(int|string $record): void
    {
        parent::mount($record);
        if ($this->record->card && \App\Services\Garage\Garage::on()) { // গাড়ির কার্ডের নিয়ম (অনুমতি, শেষ চেক, গেট পাস) এড়ানো যাবে না
            $this->redirect(\App\Filament\Resources\GarageJobResource::getUrl('view', ['record' => $this->record->id]));
        }
    }

    public function canWorkHere(): bool
    {
        return ! ($this->record->card && \App\Services\Garage\Garage::on());
    }

    public function getTitle(): string
    {
        return $this->record->job_no.' — '.$this->record->device();
    }

    public function canWork(): bool
    {
        return $this->canWorkHere() && $this->record->isOpen() && Permissions::can('repairs', 'edit');
    }

    public function bill(): array
    {
        return app(Repairs::class)->bill($this->record);
    }

    public function removePart(int $id): void
    {
        abort_unless($this->canWork(), 403);
        $this->run(fn ($s) => $s->removePart($this->record, $id, auth()->user()), 'Part removed — back in stock');
    }

    protected function getHeaderActions(): array
    {
        $j = fn (): RepairJob => $this->record;

        return [
            Actions\Action::make('status')->label('Change status')->icon('heroicon-o-flag')->visible(fn () => $this->canWork())
                ->fillForm(fn () => ['status' => $j()->status, 'sms' => false])
                ->form([
                    Forms\Components\Select::make('status')->required()->live()->options(collect(RepairJob::STATES)->except(RepairJob::CLOSED)->map(fn ($s) => $s[0]))
                        ->afterStateUpdated(fn (?string $state, Forms\Set $set) => $set('sms', $state === RepairJob::READY && app(Repairs::class)->readySmsDefault())),
                    Forms\Components\Textarea::make('note')->label('Note')->rows(2)->maxLength(500),
                    Forms\Components\Toggle::make('sms')->label('Tell the customer by SMS'),
                ])
                ->action(fn (array $data) => $this->run(fn ($s) => $s->setStatus($j(), $data['status'], $data['note'] ?? null, auth()->user(), (bool) ($data['sms'] ?? false)), 'Saved')),
            Actions\Action::make('part')->label('Add part')->icon('heroicon-o-cube')->color('gray')->visible(fn () => $this->canWork())
                ->modalDescription('Stock goes down now. If you remove the part or cancel the job it comes back.')
                ->form([
                    Forms\Components\Select::make('item')->label('Part')->searchable()->required()
                        ->getSearchResultsUsing(fn (string $search) => ProductPicker::search($search))->getOptionLabelUsing(fn (?string $value) => ProductPicker::label($value)),
                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\TextInput::make('qty')->label('Quantity')->numeric()->step('any')->minValue(0.001)->default(1)->required(),
                        Forms\Components\TextInput::make('unit_price')->label('Price for one')->numeric()->minValue(0)->prefix('৳')->helperText('Empty = normal selling price. 0 = free (warranty).'),
                    ]),
                ])
                ->action(fn (array $data) => $this->run(function ($s) use ($j, $data) {
                    [$pid, $vid] = ProductPicker::parse($data['item']);
                    $s->addPart($j(), ['product_id' => $pid, 'variant_id' => $vid, 'qty' => (float) $data['qty'], 'unit_price' => $data['unit_price'] ?? null], auth()->user());
                }, 'Part added')),
            Actions\Action::make('advance')->label('Take advance')->icon('heroicon-o-banknotes')->color('gray')->visible(fn () => $this->canWork())
                ->form([
                    Forms\Components\TextInput::make('amount')->numeric()->minValue(1)->required()->prefix('৳'),
                    Forms\Components\Select::make('method')->options(RepairPayment::METHODS)->default('cash')->required(),
                    Forms\Components\TextInput::make('reference')->label('Reference / TrxID')->maxLength(100),
                ])
                ->action(fn (array $data) => $this->run(fn ($s) => $s->takeAdvance($j(), (float) $data['amount'], $data['method'], $data['reference'] ?? null, auth()->user()), 'Advance saved')),
            Actions\Action::make('deliver')->label('Deliver and bill')->icon('heroicon-o-check-badge')->color('success')->visible(fn () => $this->canWork())
                ->modalSubmitActionLabel('Deliver')->modalWidth('2xl')
                ->fillForm(function () use ($j) {
                    $b = $this->bill();

                    return ['service_charge' => $j()->service_charge ?: ($j()->in_warranty ? 0 : null), 'discount' => null, 'paid' => max(0, round($b['total'] - $j()->advance(), 2)), 'method' => 'cash'];
                })
                ->form([
                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\TextInput::make('service_charge')->label('Service charge')->numeric()->minValue(0)->required()->prefix('৳')->live(onBlur: true)->afterStateUpdated(fn (Get $get, Forms\Set $set) => $this->fillPaid($get, $set)),
                        Forms\Components\TextInput::make('discount')->numeric()->minValue(0)->prefix('৳')->live(onBlur: true)->afterStateUpdated(fn (Get $get, Forms\Set $set) => $this->fillPaid($get, $set)),
                    ]),
                    Forms\Components\Placeholder::make('sum')->hiddenLabel()->content(fn (Get $get) => $this->summary((float) $get('service_charge'), (float) $get('discount'))),
                    Forms\Components\Grid::make(3)->schema([
                        Forms\Components\TextInput::make('paid')->label('Paid now')->numeric()->minValue(0)->prefix('৳')->helperText('Less than the bill = due.'),
                        Forms\Components\Select::make('method')->options(RepairPayment::METHODS)->required(),
                        Forms\Components\TextInput::make('reference')->label('Reference / TrxID')->maxLength(100),
                    ]),
                ])
                ->action(fn (array $data) => $this->run(fn ($s) => $s->deliver($j(), $data, auth()->user()), 'Delivered')),
            Actions\ActionGroup::make([
                Actions\Action::make('slip')->label('Print job card')->icon('heroicon-o-printer')->url(fn () => route('admin.repairs.slip', $j()->id))->openUrlInNewTab(),
                Actions\Action::make('billPrint')->label('Print bill')->icon('heroicon-o-document-text')->visible(fn () => (bool) $j()->order_id)->url(fn () => route('admin.repairs.bill', $j()->id))->openUrlInNewTab(),
                Actions\Action::make('customerPage')->label('Customer page')->icon('heroicon-o-link')->url(fn () => $j()->publicUrl())->openUrlInNewTab(),
                Actions\EditAction::make()->label('Edit details'),
                Actions\Action::make('cancel')->label('Cancel job')->icon('heroicon-o-x-mark')->color('danger')->visible(fn () => $this->canWork())
                    ->modalDescription(fn () => 'Parts go back to stock.'.($j()->advance() > 0 ? ' The advance ('.Ui::money($j()->advance()).') is returned to the customer.' : ''))
                    ->form([
                        Forms\Components\Textarea::make('why')->label('Why?')->rows(2)->maxLength(500),
                        Forms\Components\Select::make('method')->label('Advance returned by')->options(RepairPayment::METHODS)->default('cash')->required()->visible(fn () => $j()->advance() > 0),
                    ])
                    ->action(fn (array $data) => $this->run(fn ($s) => $s->cancel($j(), $data['why'] ?? null, $data['method'] ?? 'cash', auth()->user()), 'Job cancelled')),
            ])->label('More')->icon('heroicon-m-ellipsis-vertical')->color('gray')->button(),
        ];
    }

    private function fillPaid(Get $get, Forms\Set $set): void
    {
        try {
            $set('paid', max(0, round(app(Repairs::class)->bill($this->record, (float) $get('service_charge'), (float) $get('discount'))['total'] - $this->record->advance(), 2)));
        } catch (RuntimeException) {
            $set('paid', 0);
        }
    }

    private function summary(float $service, float $discount): string
    {
        try {
            $b = app(Repairs::class)->bill($this->record, $service, $discount);
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
        $adv = $this->record->advance();
        $back = round($adv - $b['total'], 2);

        return 'Parts '.Ui::money($b['parts']).' + service '.Ui::money($b['service']).($b['discount'] > 0 ? ' − discount '.Ui::money($b['discount']) : '').($b['vat'] > 0 && ! $b['vat_inclusive'] ? ' + VAT '.Ui::money($b['vat']) : '')
            .' = bill '.Ui::money($b['total']).($adv > 0 ? '. Advance '.Ui::money($adv).($back > 0 ? ' — give back '.Ui::money($back) : ', to pay '.Ui::money(-$back)) : '').'.';
    }

    private function run(callable $fn, string $ok): void
    {
        try {
            $fn(app(Repairs::class));
            $this->record->refresh();
            Notification::make()->title($ok)->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            throw new Halt;
        }
    }
}
