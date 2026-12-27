<?php

namespace App\Filament\Resources\SmsCampaignResource\Pages;

use App\Filament\Resources\SmsCampaignResource;
use App\Jobs\SendShopSms;
use App\Models\SmsCampaign;
use App\Services\Campaigns\Campaigns;
use App\Support\Permissions;
use App\Support\Phone;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Carbon;
use RuntimeException;

class ViewSmsCampaign extends ViewRecord
{
    protected static string $resource = SmsCampaignResource::class;
    protected static string $view = 'filament.campaigns.view';

    public function getTitle(): string
    {
        return $this->record->name;
    }

    protected function getHeaderActions(): array
    {
        $svc = app(Campaigns::class);
        $draft = fn () => $this->record->status === SmsCampaign::DRAFT && Permissions::can('sms_campaigns', 'edit');

        return [
            Action::make('send')->label('Send')->icon('heroicon-o-paper-airplane')->visible($draft)->modalHeading('Send this SMS?')
                ->modalDescription(function () use ($svc) {
                    $e = $svc->estimate($this->record->message, (array) $this->record->filters);

                    return number_format($e['people']).' people will get it: about '.number_format($e['total']).' SMS'.($svc->price() > 0 ? ', ৳'.number_format($e['cost'], 2) : '').'. An SMS that has gone cannot be taken back.';
                })
                ->modalSubmitActionLabel('Send')->fillForm(['when' => 'now'])
                ->form([
                    Forms\Components\Radio::make('when')->hiddenLabel()->options(['now' => 'Start now', 'later' => 'At a day and time'])->required()->live(),
                    Forms\Components\DateTimePicker::make('at')->label('Day and time')->native(false)->seconds(false)->displayFormat('d M Y, g:i A')->minDate(now())->required()->visible(fn (Get $get) => $get('when') === 'later'),
                ])
                ->action(fn (array $data) => $this->run(fn () => app(Campaigns::class)->start($this->record, $data['when'] === 'later' ? Carbon::parse($data['at']) : null, auth()->user()), $data['when'] === 'later' ? 'Scheduled' : 'Sending has started')),
            Action::make('test')->label('Test on my phone')->icon('heroicon-o-device-phone-mobile')->color('gray')->visible($draft)->modalSubmitActionLabel('Send test')
                ->fillForm(fn () => ['phone' => auth()->user()->phone])
                ->form([Forms\Components\TextInput::make('phone')->label('Mobile number')->tel()->required()->maxLength(20)->helperText('Costs SMS balance like any SMS.')])
                ->action(fn (array $data) => $this->run(function () use ($data) {
                    $p = Phone::normalize((string) $data['phone']) ?: throw new RuntimeException('Enter a valid mobile number.');
                    SendShopSms::dispatch($p, app(Campaigns::class)->render($this->record->message, auth()->user()->name, null), 'campaign_test');
                }, 'Test SMS is going')),
            Action::make('stopIt')->label('Stop')->icon('heroicon-o-stop')->color('danger')->requiresConfirmation()->modalDescription('Those who did not get it yet will not get it.')
                ->visible(fn () => $this->record->status === SmsCampaign::SENDING && Permissions::can('sms_campaigns', 'edit'))
                ->action(fn () => $this->run(fn () => app(Campaigns::class)->stop($this->record), 'Stopped')),
            Action::make('copy')->label('Use again')->icon('heroicon-o-document-duplicate')->color('gray')->visible(fn () => $this->record->status !== SmsCampaign::DRAFT && Permissions::can('sms_campaigns', 'create'))
                ->action(function () {
                    abort_unless(Permissions::can('sms_campaigns', 'create'), 403);
                    $n = SmsCampaign::create(['name' => mb_substr($this->record->name, 0, 110).' (copy)', 'message' => $this->record->message, 'filters' => $this->record->filters, 'created_by' => auth()->id()]);
                    $this->redirect(SmsCampaignResource::getUrl('edit', ['record' => $n]));
                }),
            EditAction::make()->visible($draft),
        ];
    }

    private function run(callable $fn, string $ok): void
    {
        abort_unless(Permissions::can('sms_campaigns', 'edit'), 403);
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
