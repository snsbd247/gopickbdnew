<?php

namespace App\Filament\Resources\SmsCampaignResource\Pages;

use App\Filament\Resources\SmsCampaignResource;
use App\Filament\Resources\SmsOptOutResource;
use App\Filament\Support\NrListPage;
use App\Models\SmsCampaign;
use App\Models\SmsCampaignPerson;
use App\Models\SmsOptOut;
use App\Services\Campaigns\Campaigns;
use App\Services\Settings\SettingsRepository;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListSmsCampaigns extends ListRecords
{
    use NrListPage;

    protected static string $resource = SmsCampaignResource::class;

    public function nrMeta(): array
    {
        [$a, $b] = app(Campaigns::class)->hours();
        $h = fn (int $x) => ($x % 12 ?: 12).($x < 12 ? ' am' : ' pm');

        return ['title' => 'SMS campaigns', 'subtitle' => 'Offers by SMS to chosen customers. Sent only between '.$h($a).' and '.$h($b).'.', 'icon' => 'heroicon-o-chat-bubble-left-right', 'unit' => 'campaigns', 'search' => 'Search name or text...'];
    }

    public function nrButtons(): array
    {
        return array_values(array_filter([
            ['label' => 'Stopped numbers', 'icon' => 'heroicon-o-no-symbol', 'url' => SmsOptOutResource::getUrl()],
            Permissions::can('sms_campaigns', 'edit') ? ['label' => 'Settings', 'icon' => 'heroicon-o-cog-6-tooth', 'action' => 'setup'] : null,
            SmsCampaignResource::canCreate() ? ['label' => 'New campaign', 'icon' => 'heroicon-o-plus', 'url' => SmsCampaignResource::getUrl('create'), 'solid' => true] : null,
        ]));
    }

    public function setupAction(): Action
    {
        $h = fn (int $a, int $b) => collect(range($a, $b))->mapWithKeys(fn ($x) => [$x => ($x % 12 ?: 12).($x < 12 ? ' am' : ' pm')])->all();

        return Action::make('setup')->modalHeading('Campaign settings')
            ->fillForm(function () {
                [$a, $b] = app(Campaigns::class)->hours();

                return ['price' => app(Campaigns::class)->price(), 'from' => $a, 'to' => $b];
            })
            ->form([
                Forms\Components\TextInput::make('price')->label('Price of one SMS')->numeric()->minValue(0)->maxValue(20)->step(0.01)->prefix('৳')->required()->helperText('What your SMS company takes. Only used to show the cost.'),
                Forms\Components\Select::make('from')->label('Send from')->options($h(8, 20))->required()->selectablePlaceholder(false),
                Forms\Components\Select::make('to')->label('Until')->options($h(9, 21))->required()->selectablePlaceholder(false)->helperText('Never before 8 am or after 9 pm. What is left goes the next morning.'),
            ])
            ->action(function (array $data) {
                abort_unless(Permissions::can('sms_campaigns', 'edit'), 403);
                $s = app(SettingsRepository::class);
                $s->set(Campaigns::PRICE, (string) $data['price']);
                $s->set(Campaigns::FROM, (string) (int) $data['from']);
                $s->set(Campaigns::TO, (string) max((int) $data['from'] + 1, (int) $data['to']));
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function nrCards(): array
    {
        return [
            ['Campaigns', SmsCampaign::count(), 'pink', 'heroicon-o-chat-bubble-left-right', null],
            ['Going now', SmsCampaign::where('status', SmsCampaign::SENDING)->count(), 'amber', 'heroicon-o-paper-airplane', SmsCampaign::SENDING],
            ['Sent, 30 days', number_format(SmsCampaignPerson::where('status', 'sent')->where('sent_at', '>=', now()->subDays(30))->count()), 'green', 'heroicon-o-check-circle', null],
            ['Stopped SMS', SmsOptOut::count(), 'red', 'heroicon-o-no-symbol', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $q->where('status', $card);
    }

    public function nrSearchColumns(): array
    {
        return ['name', 'message'];
    }
}
