<?php

namespace App\Filament\Resources\GarageJobResource\Pages;

use App\Filament\Resources\GarageJobResource;
use App\Filament\Resources\VehicleResource;
use App\Filament\Support\ProductPicker;
use App\Filament\Support\Ui;
use App\Models\GarageApproval;
use App\Models\GaragePackage;
use App\Models\GaragePhoto;
use App\Models\GarageService;
use App\Models\GarageWork;
use App\Models\RepairJob;
use App\Models\RepairPayment;
use App\Models\Supplier;
use App\Services\Garage\Fitment;
use App\Services\Garage\Garage;
use App\Services\Repair\Repairs;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** জব কার্ডের পাতা: গাড়ি বুঝে নেয়া → পরীক্ষা → এস্টিমেট ও অনুমতি → কাজ → শেষ চেক → বিল → গেট পাস */
class ViewGarageJob extends ViewRecord
{
    protected static string $resource = GarageJobResource::class;
    protected static string $view = 'filament.garage.card';

    public function getTitle(): string
    {
        return $this->record->job_no.' — '.$this->record->card->vehicle->plate;
    }

    private function svc(): Garage
    {
        return app(Garage::class);
    }

    public function canWork(): bool
    {
        return $this->record->isOpen() && Permissions::can('garage', 'edit');
    }

    public function approval(): string
    {
        return $this->svc()->approvalState($this->record);
    }

    public function billNow(): array
    {
        return app(Repairs::class)->bill($this->record);
    }

    /** ধাপের তালিকা: [নাম, হয়েছে?] */
    public function steps(): array
    {
        $j = $this->record;
        $c = $j->card;
        $closed = ! $j->isOpen();
        $ok = in_array($this->approval(), ['approved', 'off'], true);

        return [
            ['Job card', true], ['Check-in', (bool) $c->checked_in_at], ['Inspection', filled($c->inspection)], ['Approval', $ok || $closed],
            ['Work', $closed || ($ok && $j->works->isNotEmpty() && $j->works->every(fn ($w) => $w->status === 'done'))], ['Final check', (bool) $c->final_checked_at],
            ['Bill', $j->status === RepairJob::DELIVERED], ['Gate pass', (bool) $c->gate_pass_no],
        ];
    }

    // ---------- হেডারের বাটন ----------

    protected function getHeaderActions(): array
    {
        $j = fn (): RepairJob => $this->record;
        $ready = fn () => $this->canWork() && $j()->status === RepairJob::READY;

        return [
            $this->estimateAction()->visible(fn () => $this->canWork() && in_array($this->approval(), ['needed', 'rejected', 'waiting'], true)),
            $this->finalAction()->visible(fn () => $this->canWork() && ! $ready()),
            $this->billAction()->visible($ready),
            $this->gateAction()->visible(fn () => ! $j()->isOpen() && ! $j()->card->gate_pass_no && Permissions::can('garage', 'edit')),
            ActionGroup::make([
                Action::make('printCustomer')->label('Customer copy')->icon('heroicon-o-printer')->url(fn () => route('admin.garage.print', [$j()->id, 'card']))->openUrlInNewTab(),
                Action::make('printWorkshop')->label('Workshop copy (no prices)')->icon('heroicon-o-printer')->url(fn () => route('admin.garage.print', [$j()->id, 'workshop']))->openUrlInNewTab(),
                Action::make('printEstimate')->label('Estimate')->icon('heroicon-o-printer')->url(fn () => route('admin.garage.print', [$j()->id, 'estimate']))->openUrlInNewTab()->visible(fn () => $j()->isOpen()),
                Action::make('printBill')->label('Bill')->icon('heroicon-o-printer')->visible(fn () => (bool) $j()->order_id)->url(fn () => route('admin.garage.print', [$j()->id, 'bill']))->openUrlInNewTab(),
                Action::make('printGate')->label('Gate pass')->icon('heroicon-o-printer')->visible(fn () => (bool) $j()->card->gate_pass_no)->url(fn () => route('admin.garage.print', [$j()->id, 'gate']))->openUrlInNewTab(),
            ])->label('Print')->icon('heroicon-o-printer')->color('gray')->button(),
            ActionGroup::make([
                Action::make('details')->label('Edit card details')->icon('heroicon-o-pencil-square')->visible(fn () => $this->canWork())
                    ->fillForm(fn () => $j()->only(['name', 'phone', 'address', 'problem', 'note', 'promised_on']))
                    ->form([
                        Forms\Components\Grid::make(2)->schema([
                            Forms\Components\TextInput::make('name')->label('Customer name')->required()->maxLength(120), Forms\Components\TextInput::make('phone')->tel()->required()->maxLength(20),
                            Forms\Components\TextInput::make('address')->maxLength(500), Forms\Components\DatePicker::make('promised_on')->label('Ready by')->native(false)->displayFormat('d M Y'),
                        ]),
                        Forms\Components\Textarea::make('problem')->label('What does the customer want done?')->required()->rows(3)->maxLength(2000),
                        Forms\Components\Textarea::make('note')->label('Private note')->rows(2)->maxLength(1000),
                    ])
                    ->action(fn (array $data) => $this->run(function () use ($j, $data) {
                        app(Repairs::class)->save($j(), $data + $j()->only(['device_type', 'brand', 'model', 'warehouse_id', 'technician_id']), auth()->user());
                        $j()->card->vehicle->update(['customer_id' => $j()->fresh()->customer_id]);
                    }, 'Saved')),
                Action::make('advance')->label('Take advance')->icon('heroicon-o-banknotes')->visible(fn () => $this->canWork())
                    ->form([
                        Forms\Components\TextInput::make('amount')->numeric()->minValue(1)->required()->prefix('৳'),
                        Forms\Components\Select::make('method')->options(RepairPayment::METHODS)->default('cash')->required(),
                        Forms\Components\TextInput::make('reference')->label('Reference / TrxID')->maxLength(100),
                    ])
                    ->action(fn (array $data) => $this->run(fn () => app(Repairs::class)->takeAdvance($j(), (float) $data['amount'], $data['method'], $data['reference'] ?? null, auth()->user()), 'Advance saved')),
                Action::make('waitParts')->label('Waiting for parts')->icon('heroicon-o-clock')->visible(fn () => $this->canWork() && $j()->status === 'repairing')
                    ->form([Forms\Components\TextInput::make('note')->label('Which part?')->maxLength(300)])
                    ->action(fn (array $data) => $this->run(fn () => app(Repairs::class)->setStatus($j(), 'parts', $data['note'] ?? null, auth()->user()), 'Saved')),
                Action::make('customerPage')->label('Customer page')->icon('heroicon-o-link')->url(fn () => $j()->publicUrl())->openUrlInNewTab(),
                Action::make('cancelCard')->label('Cancel card')->icon('heroicon-o-x-mark')->color('danger')->visible(fn () => $this->canWork())
                    ->modalDescription(fn () => 'Parts go back to stock.'.($j()->advance() > 0 ? ' The advance ('.Ui::money($j()->advance()).') is returned to the customer.' : '').($j()->works->whereNotNull('purchase_id')->isNotEmpty() ? ' You still owe the supplier for the outside work.' : ''))
                    ->form([
                        Forms\Components\Textarea::make('why')->label('Why?')->rows(2)->maxLength(500),
                        Forms\Components\Select::make('method')->label('Advance returned by')->options(RepairPayment::METHODS)->default('cash')->required()->visible(fn () => $j()->advance() > 0),
                    ])
                    ->action(fn (array $data) => $this->run(fn () => $this->svc()->cancel($j(), $data['why'] ?? null, $data['method'] ?? 'cash', auth()->user()), 'Card cancelled')),
            ])->label('More')->icon('heroicon-m-ellipsis-vertical')->color('gray')->button(),
        ];
    }

    public function estimateAction(): Action
    {
        return Action::make('estimate')->label('Get approval')->icon('heroicon-o-hand-raised')->color('warning')
            ->modalDescription(fn () => 'Total now: '.Ui::money(Garage::sum($this->svc()->lines($this->record))).' (before VAT and discount)')
            ->form([
                Forms\Components\Radio::make('how')->hiddenLabel()->required()->default('link')->live()->options([
                    'link' => 'Send the estimate — the customer approves or rejects it from a link', 'phone' => 'The customer agreed on the phone', 'counter' => 'The customer agreed here',
                ]),
                Forms\Components\Toggle::make('sms')->label('Send the link by SMS')->default(true)->visible(fn (Get $get) => $get('how') === 'link'),
                Forms\Components\TextInput::make('who')->label('Who agreed?')->default(fn () => $this->record->name)->maxLength(120)->required(fn (Get $get) => $get('how') !== 'link')->visible(fn (Get $get) => $get('how') !== 'link'),
                Forms\Components\TextInput::make('note')->maxLength(300)->visible(fn (Get $get) => $get('how') !== 'link'),
            ])
            ->action(fn (array $data) => $this->run(fn () => $data['how'] === 'link' ? $this->svc()->sendEstimate($this->record, (bool) ($data['sms'] ?? false), auth()->user())
                : $this->svc()->recordApproval($this->record, $data['how'], (string) $data['who'], $data['note'] ?? null, auth()->user()), $data['how'] === 'link' ? 'Estimate sent' : 'Approval saved'));
    }

    public function finalAction(): Action
    {
        return Action::make('final')->label('Final check')->icon('heroicon-o-clipboard-document-check')->color('success')->modalSubmitActionLabel('Mark ready')
            ->form(fn () => [
                Forms\Components\CheckboxList::make('done')->label('Tick everything you checked')->options(array_combine($l = $this->svc()->checklist(), $l))->bulkToggleable(),
                Forms\Components\Toggle::make('sms')->label('Tell the customer by SMS that it is ready')->default(app(Repairs::class)->readySmsDefault()),
            ])
            ->action(fn (array $data) => $this->run(fn () => $this->svc()->finalCheck($this->record, $data['done'] ?? [], (bool) ($data['sms'] ?? false), auth()->user()), 'Ready'));
    }

    public function billAction(): Action
    {
        return Action::make('bill')->label('Bill')->icon('heroicon-o-banknotes')->color('success')->modalWidth('2xl')->modalSubmitActionLabel('Make bill')
            ->fillForm(function () {
                $s = app(SettingsRepository::class);
                $km = (int) $s->get(Garage::NEXT_KM, 3000);
                $days = (int) $s->get(Garage::NEXT_DAYS, 90);

                return ['discount' => null, 'paid' => $this->record->card->contract_id ? 0 : max(0, round($this->billNow()['total'] - $this->record->advance(), 2)), 'method' => 'cash',
                    'next_service_on' => $days > 0 ? today()->addDays($days)->toDateString() : null, 'next_service_km' => $km > 0 && $this->record->card->km_in ? $this->record->card->km_in + $km : null];
            })
            ->form([
                Forms\Components\Placeholder::make('sum')->hiddenLabel()->content(fn (Get $get) => $this->summary((float) $get('discount')).($this->record->card->contract ? ' Billed to '.$this->record->card->contract->customer->name.' (contract '.$this->record->card->contract->contract_no.'), so it can stay due.' : '')),
                Forms\Components\Grid::make(2)->schema([
                    Forms\Components\TextInput::make('discount')->numeric()->minValue(0)->prefix('৳')->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Forms\Set $set) => $this->record->card->contract_id ? null : $set('paid', $this->toPay((float) $get('discount')))),
                    Forms\Components\TextInput::make('paid')->label('Paid now')->numeric()->minValue(0)->prefix('৳')->live(onBlur: true)->helperText('Less than the bill = due.'),
                    Forms\Components\Select::make('method')->options(RepairPayment::METHODS)->required(),
                    Forms\Components\TextInput::make('reference')->label('Reference / TrxID')->maxLength(100),
                    Forms\Components\DatePicker::make('next_service_on')->label('Next service on')->native(false)->displayFormat('d M Y'),
                    Forms\Components\TextInput::make('next_service_km')->label('or at kilometres')->integer()->minValue(0)->helperText('The reminder uses whichever comes first.'),
                ]),
                Forms\Components\Placeholder::make('no_release')->hiddenLabel()->content('The bill can be saved with a due, but you may not release a vehicle on due. Someone with that permission must give the gate pass.')
                    ->visible(fn (Get $get) => ! $this->record->card->contract_id && ! Garage::canRelease(auth()->user()) && (float) $get('paid') < $this->toPay((float) $get('discount'))),
                Forms\Components\Toggle::make('release')->label('Release the vehicle with the due')->visible(fn (Get $get) => ! $this->record->card->contract_id && Garage::canRelease(auth()->user()) && (float) $get('paid') < $this->toPay((float) $get('discount'))),
            ])
            ->action(fn (array $data) => $this->run(fn () => $this->svc()->bill($this->record, $data, auth()->user()), 'Bill saved'));
    }

    public function gateAction(): Action
    {
        return Action::make('gate')->label('Gate pass')->icon('heroicon-o-arrow-right-start-on-rectangle')->color('success')->modalSubmitActionLabel('Give gate pass')
            ->modalDescription(fn () => ($due = $this->svc()->due($this->record)) > 0 ? 'Due: '.Ui::money($due).'. The vehicle leaves with this due.' : 'Nothing is due.')
            ->form([Forms\Components\TextInput::make('note')->label('Note')->maxLength(300)])
            ->action(fn (array $data) => $this->run(fn () => $this->svc()->gatePass($this->record, $data['note'] ?? null, auth()->user()), 'Gate pass given'));
    }

    // ---------- কার্ডের ভেতরের বাটন ----------

    public function checkInAction(): Action
    {
        return Action::make('checkIn')->label(fn () => $this->record->card->checked_in_at ? 'Edit' : 'Check in')->icon('heroicon-o-truck')->size('sm')->visible(fn () => $this->canWork())
            ->modalHeading('Vehicle check-in')
            ->fillForm(fn () => $this->record->card->only(['km_in', 'fuel', 'items', 'bay']))
            ->form(fn () => [
                Forms\Components\Grid::make(2)->schema([
                    Forms\Components\TextInput::make('km_in')->label('Kilometres')->integer()->minValue(0)->maxValue(3000000)
                        ->helperText(fn () => ($k = $this->record->card->vehicle->last_km) ? 'Last time: '.number_format($k) : null),
                    Forms\Components\Select::make('fuel')->options([0 => 'Empty', 1 => '1/8', 2 => '2/8', 3 => '3/8', 4 => 'Half', 5 => '5/8', 6 => '6/8', 7 => '7/8', 8 => 'Full']),
                ]),
                Forms\Components\CheckboxList::make('items')->label('What came with the vehicle')->columns(2)
                    ->options(array_combine($l = array_values(array_unique([...$this->svc()->list(Garage::ITEMS, Garage::DEFAULT_ITEMS), ...($this->record->card->items ?? [])])), $l)),
                Forms\Components\Select::make('bay')->label('Bay')->options(array_combine($b = $this->svc()->list(Garage::BAYS), $b))->visible($b !== []),
            ])
            ->action(fn (array $data) => $this->run(fn () => $this->svc()->checkIn($this->record, $data, auth()->user()), 'Checked in'));
    }

    public function addPhotoAction(): Action
    {
        return Action::make('addPhoto')->label('Add photos')->icon('heroicon-o-camera')->size('sm')->color('gray')->visible(fn () => $this->canWork())
            ->modalDescription('Dents, scratches, broken lights. Only staff can see them.')
            ->form([
                Forms\Components\FileUpload::make('files')->label('Photos')->multiple()->maxFiles(10)->image()->maxSize(12288)->required()
                    ->disk('local')->directory('garage/'.$this->record->id)->visibility('private'), // WebP আর ছোট করা AppServiceProvider-এ
                Forms\Components\TextInput::make('note')->maxLength(200),
            ])
            ->action(fn (array $data) => $this->run(function () use ($data) {
                foreach ($data['files'] as $path) {
                    GaragePhoto::create(['repair_job_id' => $this->record->id, 'path' => $path, 'note' => $data['note'] ?? null, 'created_by' => auth()->id()]);
                }
            }, 'Photos saved'));
    }

    public function removePhotoAction(): Action
    {
        return Action::make('removePhoto')->label('Delete photo')->requiresConfirmation()->color('danger')->visible(fn () => $this->canWork())
            ->action(fn (array $arguments) => $this->run(function () use ($arguments) {
                $p = $this->record->photos()->findOrFail((int) ($arguments['id'] ?? 0));
                Storage::disk('local')->delete($p->path);
                $p->delete();
            }, 'Photo deleted'));
    }

    public function inspectionAction(): Action
    {
        return Action::make('inspection')->label(fn () => filled($this->record->card->inspection) ? 'Edit' : 'Write')->icon('heroicon-o-magnifying-glass')->size('sm')->visible(fn () => $this->canWork())
            ->modalHeading('What did you find?')->fillForm(fn () => ['text' => $this->record->card->inspection])
            ->form([Forms\Components\Textarea::make('text')->hiddenLabel()->rows(6)->maxLength(4000)->required()])
            ->action(fn (array $data) => $this->run(fn () => $this->svc()->saveInspection($this->record, $data['text'], auth()->user()), 'Saved'));
    }

    private function workForm(): array
    {
        return [
            Forms\Components\Select::make('garage_service_id')->label('Work')->searchable()->live()->placeholder('Choose from the list, or type a name below')
                ->options(fn () => GarageService::where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn ($s) => [$s->id => $s->name.' · '.Ui::money($s->price)]))
                ->afterStateUpdated(function ($state, Forms\Set $set) {
                    if ($s = GarageService::find($state)) {
                        $set('name', $s->name);
                        $set('price', $s->price);
                    }
                }),
            Forms\Components\Grid::make(2)->schema([
                Forms\Components\TextInput::make('name')->label('Name on the bill')->required()->maxLength(160),
                Forms\Components\TextInput::make('price')->label('Labour price')->numeric()->minValue(0)->required()->prefix('৳'),
                Forms\Components\Select::make('mechanic_id')->label('Mechanic')->searchable()->options(fn () => GarageJobResource::mechanics()),
                Forms\Components\TextInput::make('note')->label('Note for the mechanic')->maxLength(300),
            ]),
        ];
    }

    public function addWorkAction(): Action
    {
        return Action::make('addWork')->label('Add work')->icon('heroicon-o-plus')->size('sm')->visible(fn () => $this->canWork())
            ->form($this->workForm())
            ->action(fn (array $data) => $this->run(fn () => $this->svc()->saveWork($this->record, null, $data, auth()->user()), 'Work added'));
    }

    public function editWorkAction(): Action
    {
        return Action::make('editWork')->label('Edit')->link()
            ->modalHeading('Work')->fillForm(fn (array $arguments) => $this->work($arguments)->only(['garage_service_id', 'name', 'price', 'mechanic_id', 'note']))
            ->form($this->workForm())
            ->action(fn (array $data, array $arguments) => $this->run(fn () => $this->svc()->saveWork($this->record, $this->work($arguments), $data, auth()->user()), 'Saved'));
    }

    private function work(array $arguments): GarageWork
    {
        return $this->record->works()->findOrFail((int) ($arguments['id'] ?? 0));
    }

    public function removeWorkAction(): Action
    {
        return Action::make('removeWork')->label('Remove')->link()->color('danger')->requiresConfirmation()
            ->action(fn (array $arguments) => $this->run(fn () => $this->svc()->removeWork($this->record, (int) ($arguments['id'] ?? 0), auth()->user()), 'Work removed'));
    }

    public function setWork(int $id, string $to): void
    {
        $this->run(fn () => $this->svc()->setWork($this->work(['id' => $id]), $to, auth()->user()), GarageWork::STATES[$to][0] ?? 'Saved', false);
    }

    public function outsideAction(): Action
    {
        return Action::make('outside')->label('Send outside')->link()->color('gray')
            ->modalDescription('For work done by another workshop (lathe, paint, AC). Their bill goes to the supplier ledger as payable. The customer still pays your price.')
            ->form([
                Forms\Components\Select::make('supplier_id')->label('Who does it?')->required()->searchable()->options(fn () => Supplier::where('is_active', true)->orderBy('name')->pluck('name', 'id')),
                Forms\Components\TextInput::make('cost')->label('They charge')->numeric()->minValue(1)->required()->prefix('৳'),
                Forms\Components\TextInput::make('invoice')->label('Their bill no.')->maxLength(60),
            ])
            ->action(fn (array $data, array $arguments) => $this->run(fn () => $this->svc()->sendOutside($this->record, $this->work($arguments), (int) $data['supplier_id'], (float) $data['cost'], $data['invoice'] ?? null, auth()->user()), 'Saved in the supplier ledger'));
    }

    public function canOutside(): bool
    {
        return Modules::enabled('purchases');
    }

    public function addPartAction(): Action
    {
        return Action::make('addPart')->label('Add part')->icon('heroicon-o-cube')->size('sm')->visible(fn () => $this->canWork())
            ->modalDescription('Goes into the estimate. Stock goes down when you take it out.')
            ->form([
                Forms\Components\Select::make('item')->label('Part')->searchable()->required()
                    ->options(fn () => Fitment::options($this->record->card->vehicle, '', $this->record->warehouse_id))
                    ->getSearchResultsUsing(fn (string $search) => Fitment::options($this->record->card->vehicle, $search, $this->record->warehouse_id))
                    ->getOptionLabelUsing(fn (?string $value) => ProductPicker::label($value)),
                Forms\Components\Grid::make(2)->schema([
                    Forms\Components\TextInput::make('qty')->label('Quantity')->numeric()->step('any')->minValue(0.001)->default(1)->required(),
                    Forms\Components\TextInput::make('unit_price')->label('Price for one')->numeric()->minValue(0)->prefix('৳')->helperText('Empty = normal selling price.'),
                ]),
            ])
            ->action(fn (array $data) => $this->run(function () use ($data) {
                [$pid, $vid] = ProductPicker::parse($data['item']);
                $this->svc()->planPart($this->record, $pid, $vid, (float) $data['qty'], $data['unit_price'] ?? null, auth()->user());
            }, 'Part added'));
    }

    public function packageAction(): Action
    {
        return Action::make('package')->label('Add package')->icon('heroicon-o-gift')->size('sm')->color('gray')->visible(fn () => $this->canWork() && GaragePackage::where('is_active', true)->exists())
            ->form([
                Forms\Components\Select::make('id')->label('Package')->required()->options(fn () => GaragePackage::where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn ($p) => [$p->id => $p->name.' · '.Ui::money($p->total())])),
                Forms\Components\Select::make('mechanic_id')->label('Mechanic')->searchable()->options(fn () => GarageJobResource::mechanics()),
            ])
            ->action(fn (array $data) => $this->run(fn () => $this->svc()->applyPackage($this->record, GaragePackage::findOrFail($data['id']), ($data['mechanic_id'] ?? null) ?: null, auth()->user()), 'Package added'));
    }

    public function takeParts(?int $id = null): void
    {
        $this->run(function () use ($id) {
            if ($this->svc()->issue($this->record, $id ? [$id] : null, auth()->user()) === 0) {
                throw new RuntimeException('Nothing left to take.');
            }
        }, 'Taken from stock', false);
    }

    public function returnPart(int $id): void
    {
        $this->run(fn () => $this->svc()->putBack($this->record, $id, auth()->user()), 'Back in stock', false);
    }

    public function removePart(int $id): void
    {
        $this->run(fn () => $this->svc()->removePart($this->record, $id, auth()->user()), 'Part removed', false);
    }

    public function vehicleUrl(): ?string
    {
        return VehicleResource::getUrl('view', ['record' => $this->record->card->vehicle_id]);
    }

    public function viaLabel(GarageApproval $a): string
    {
        return GarageApproval::VIA[$a->via] ?? $a->via;
    }

    private function toPay(float $discount): float
    {
        try {
            return max(0, round(app(Repairs::class)->bill($this->record, null, $discount)['total'] - $this->record->advance(), 2));
        } catch (RuntimeException) {
            return 0;
        }
    }

    private function summary(float $discount): string
    {
        try {
            $b = app(Repairs::class)->bill($this->record, null, $discount);
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
        $adv = $this->record->advance();
        $back = round($adv - $b['total'], 2);

        return 'Parts '.Ui::money($b['parts']).' + labour '.Ui::money($b['service']).($b['discount'] > 0 ? ' − discount '.Ui::money($b['discount']) : '').($b['vat'] > 0 && ! $b['vat_inclusive'] ? ' + VAT '.Ui::money($b['vat']) : '')
            .' = bill '.Ui::money($b['total']).($adv > 0 ? '. Advance '.Ui::money($adv).($back > 0 ? ', give back '.Ui::money($back) : ', to pay '.Ui::money(-$back)) : '').'.';
    }

    /** $halt: মডালের বাটনে ভুল হলে মডাল খোলা থাকে; সরাসরি বাটনে (wire:click) শুধু বার্তা */
    private function run(callable $fn, string $ok, bool $halt = true): void
    {
        abort_unless(Permissions::can('garage', 'edit'), 403);
        try {
            $fn();
            $this->reload();
            Notification::make()->title($ok)->success()->send();
        } catch (RuntimeException $e) {
            $this->reload();
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            if ($halt) {
                throw new Halt;
            }
        }
    }

    private function reload(): void
    {
        $this->record = $this->record->newQueryWithoutScopes()->findOrFail($this->record->getKey());
    }
}
