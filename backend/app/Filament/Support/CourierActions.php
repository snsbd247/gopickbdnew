<?php

namespace App\Filament\Support;

use App\Models\Order;
use App\Models\Shipment;
use App\Services\Courier\CourierManager;
use App\Services\Courier\PathaoDriver;
use App\Services\Fraud\FraudCheckService;
use Filament\Actions\Action as PageAction;
use Filament\Forms;
use App\Models\PathaoLocation;
use App\Support\BdLocations;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Illuminate\Support\HtmlString;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action as TableAction;
use Filament\Tables\Actions\BulkAction;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/** কুরিয়ারে পাঠানো (শুধু স্টাফের বাটনে) আর ফ্রড চেকের অ্যাকশন */
class CourierActions
{
    private static function form(?Order $order): array
    {
        $pathao = app(PathaoDriver::class);
        $loc = $order ? app(CourierManager::class)->locationDefaults($order) : [];
        $sfDistrict = BdLocations::district($loc['district'] ?? null)['en'] ?? null;
        $sfUpazila = BdLocations::upazilaKey($sfDistrict, $loc['upazila'] ?? null);
        $compose = fn (Get $get) => BdLocations::compose($order?->address, $get('sf_area'), $get('sf_upazila'), $get('sf_district'));
        $refresh = fn (Get $get, Set $set) => $set('address', $compose($get));
        $is = fn (string $c) => fn (Get $get) => $get('courier') === $c;
        // জেলা/থানা আমাদের তালিকা থেকে: Steadfast + (মডিউল more_couriers) RedX, Paperfly, eCourier
        $named = fn (Get $get) => in_array($get('courier'), ['steadfast', 'redx', 'paperfly', 'ecourier'], true);
        $redx = app(\App\Services\Courier\RedxDriver::class);

        return [
            Forms\Components\Placeholder::make('risk')->hiddenLabel()
                ->visible(fn () => $order?->risk_level === 'risky')
                ->content('⚠ Risky customer (low delivery success). Please confirm by phone before sending.'),
            Forms\Components\Placeholder::make('customer')->hiddenLabel()->visible((bool) $order)
                ->content(fn () => new HtmlString('<div style="font-size:.85rem;line-height:1.45"><b>'.e($order?->name).'</b> · '.e($order?->phone)
                    .' · COD ৳'.number_format((float) $order?->cod_amount).'<br><span style="color:#6b6470">'.e($order?->address).'</span></div>')),
            Forms\Components\ToggleButtons::make('courier')->required()->inline()->live()
                ->default(app(CourierManager::class)->defaultCourier())
                ->options(Shipment::couriers() + (\App\Services\Rider\Riders::on() ? [Shipment::RIDER => 'Own rider'] : [])),

            // নিজের রাইডার (মডিউল riders)
            Forms\Components\Select::make('rider_id')->label('Rider')->visible($is(Shipment::RIDER))->required($is(Shipment::RIDER))
                ->options(fn () => \App\Services\Rider\Riders::riders()->mapWithKeys(fn ($u) => [$u->id => $u->name.' · '.\App\Services\Rider\Riders::active($u->id)->count().' on hand'])->all())
                ->helperText(fn () => \App\Services\Rider\Riders::riders()->isEmpty() ? 'No riders yet: add staff with the role "Rider" (Staff & Roles → Staff).' : null),

            // Pathao: Pathao-র নিজের তালিকা (বুকিংয়ে ওদের ID লাগে)
            Forms\Components\Grid::make(3)->visible($is('pathao'))->schema([
                Forms\Components\Select::make('city_id')->label('District')->live()->searchable()->required($is('pathao'))
                    ->default($loc['city_id'] ?? null)
                    ->options(fn () => rescue(fn () => $pathao->locations('city'), [], false))
                    ->afterStateUpdated(function (Set $set) {
                        $set('zone_id', null);
                        $set('area_id', null);
                    }),
                Forms\Components\Select::make('zone_id')->label('Upazila / Thana')->live()->searchable()->required($is('pathao'))
                    ->default($loc['zone_id'] ?? null)
                    ->options(fn (Get $get) => $get('city_id') ? rescue(fn () => $pathao->locations('zone', (int) $get('city_id')), [], false) : [])
                    ->afterStateUpdated(fn (Set $set) => $set('area_id', null)),
                Forms\Components\Select::make('area_id')->label('Area (optional)')->searchable()
                    ->default($loc['area_id'] ?? null)
                    ->options(fn (Get $get) => $get('zone_id') ? rescue(fn () => $pathao->locations('area', (int) $get('zone_id')), [], false) : []),
                Forms\Components\TextInput::make('weight')->label('Weight (kg)')->numeric()->default(0.5)->minValue(0.1),
            ]),

            // Steadfast: API-তে জেলা/থানার ঘর নেই — বাছাই ঠিকানার শেষে যায়। RedX/Paperfly/eCourier-এও একই ঘর
            Forms\Components\Grid::make(3)->visible($named)->schema([
                Forms\Components\Select::make('sf_district')->label('District')->live()->searchable()->required($named)
                    ->default($sfDistrict)
                    ->options(BdLocations::districts())
                    ->afterStateUpdated(function (Get $get, Set $set) use ($refresh) {
                        $set('sf_upazila', null);
                        $set('rx_area_id', null);
                        $refresh($get, $set);
                    }),
                Forms\Components\Select::make('sf_upazila')->label('Upazila / Thana')->live()->searchable()->required($named)
                    ->default($sfUpazila)
                    ->options(fn (Get $get) => BdLocations::upazilas($get('sf_district')))
                    ->afterStateUpdated($refresh),
                Forms\Components\TextInput::make('sf_area')->label('Area (optional)')->maxLength(120)->live(onBlur: true)
                    ->default($loc['area'] ?? null)
                    ->afterStateUpdated($refresh),
                // RedX: নিজের এলাকার তালিকা (API থেকে, জেলা অনুযায়ী)
                Forms\Components\Select::make('rx_area_id')->label('RedX area')->searchable()->columnSpan(2)
                    ->visible($is('redx'))->required($is('redx'))
                    ->default(fn () => $order && ($loc['district'] ?? null) ? rescue(fn () => $redx->matchArea($loc['district'], $loc['upazila'] ?? null, $loc['area'] ?? null, $order->address), null, false) : null)
                    ->options(fn (Get $get) => $get('sf_district') ? rescue(fn () => $redx->areas($get('sf_district')), [], false) : [])
                    ->helperText(fn () => $redx->configured() ? null : 'Add the RedX API token in Settings → Payment & messaging.'),
                Forms\Components\TextInput::make('rx_weight')->label('Weight (kg)')->numeric()->default(0.5)->minValue(0.1)->visible($is('redx')),
                Forms\Components\TextInput::make('pf_weight')->label('Weight (kg)')->numeric()->default(0.5)->minValue(0.1)->visible($is('paperfly')),
                Forms\Components\Textarea::make('address')->label('Address sent to the courier')->rows(2)->columnSpanFull()
                    ->maxLength(250)->required($named)
                    ->default(BdLocations::compose($order?->address, $loc['area'] ?? null, $sfUpazila, $sfDistrict))
                    ->helperText('District / Thana / Area are added to the end automatically. You can still edit it.'),
            ]),

            Forms\Components\Grid::make(3)->visible($is('manual'))->schema([
                Forms\Components\TextInput::make('courier_name')->required($is('manual')),
                Forms\Components\TextInput::make('tracking_code')->required($is('manual')),
                Forms\Components\TextInput::make('tracking_url')->url(),
            ]),
            Forms\Components\TextInput::make('note')->label('Note for courier')->maxLength(200),
        ];
    }

    /** পপ-আপের ঘর → CourierManager::send()-এর opts (জেলা/থানা/এরিয়ার নামসহ) */
    private static function opts(array $data): array
    {
        if (($data['courier'] ?? null) === 'pathao') {
            $name = fn (string $type, $id) => $id ? PathaoLocation::where('type', $type)->where('pathao_id', $id)->value('name') : null;

            return $data + ['district' => $name('city', $data['city_id'] ?? null), 'upazila' => $name('zone', $data['zone_id'] ?? null), 'area' => $name('area', $data['area_id'] ?? null) ?? ''];
        }
        if (in_array($data['courier'] ?? null, ['steadfast', 'redx', 'paperfly', 'ecourier'], true)) {
            return $data + ['district' => $data['sf_district'] ?? null, 'upazila' => $data['sf_upazila'] ?? null, 'area' => $data['sf_area'] ?? ''];
        }

        return $data;
    }

    private static function run(Order $order, array $data): void
    {
        try {
            $s = app(CourierManager::class)->send($order, $data['courier'], self::opts($data), auth()->user());
            Notification::make()->title('Sent to '.$s->courierLabel())->body('Tracking: '.($s->tracking_code ?? '—'))->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('Could not send')->body($e->getMessage())->danger()->persistent()->send();
        }
    }

    public static function sendPage(): PageAction
    {
        return PageAction::make('sendCourier')->label('Send to courier')->icon('heroicon-o-truck')->color('primary')
            ->visible(fn (Order $record) => in_array($record->status, CourierManager::SENDABLE, true))
            ->form(fn (Order $record) => self::form($record))
            ->action(fn (Order $record, array $data) => self::run($record, $data));
    }

    public static function sendTable(): TableAction
    {
        return TableAction::make('sendCourier')->label('Courier')->icon('heroicon-o-truck')
            ->visible(fn (Order $record) => in_array($record->status, CourierManager::SENDABLE, true))
            ->form(fn (Order $record) => self::form($record))
            ->action(fn (Order $record, array $data) => self::run($record, $data));
    }

    public static function bulk(string $courier, string $label): BulkAction
    {
        return BulkAction::make('bulk_'.$courier)->label($label)->icon('heroicon-o-truck')
            ->visible(fn () => ! isset(Shipment::EXTRA[$courier]) || \App\Support\Modules::enabled('more_couriers'))
            ->requiresConfirmation()
            ->modalDescription('Only confirmed orders are sent; the rest are skipped with the reason.')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) use ($courier) {
                $r = app(CourierManager::class)->sendMany($records, $courier, auth()->user());
                Notification::make()
                    ->title(count($r['ok']).' sent to '.Shipment::label($courier))
                    ->body($r['failed'] ? collect($r['failed'])->map(fn ($m, $no) => "• {$m}")->implode("\n") : null)
                    ->{$r['failed'] ? 'warning' : 'success'}()->persistent()->send();
            });
    }

    /** অনেক কনফার্মড অর্ডার একসাথে নিজের রাইডারকে (মডিউল riders) */
    public static function bulkRider(): BulkAction
    {
        return BulkAction::make('bulk_rider')->label('Give to rider')->icon('heroicon-o-user')
            ->visible(fn () => \App\Services\Rider\Riders::on())
            ->form([Forms\Components\Select::make('rider_id')->label('Rider')->required()
                ->options(fn () => \App\Services\Rider\Riders::riders()->pluck('name', 'id')->all())])
            ->modalDescription('Only confirmed orders are given; the rest are skipped with the reason.')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records, array $data) {
                $ok = 0;
                $failed = [];
                foreach ($records as $order) {
                    try {
                        app(CourierManager::class)->send($order, Shipment::RIDER, ['rider_id' => $data['rider_id']], auth()->user());
                        $ok++;
                    } catch (Throwable $e) {
                        $failed[] = '• '.$order->order_no.': '.$e->getMessage();
                    }
                }
                Notification::make()->title($ok.' given to the rider')->body($failed ? implode("\n", $failed) : null)
                    ->{$failed ? 'warning' : 'success'}()->persistent()->send();
            });
    }

    public static function fraudPage(): PageAction
    {
        return PageAction::make('fraudCheck')->label('Re-check fraud')->icon('heroicon-o-shield-exclamation')->color('gray')
            ->action(function (Order $record) {
                $c = app(FraudCheckService::class)->check($record->phone, true, auth()->id(), $record->id);
                $record->update(['fraud_check_id' => $c->id, 'risk_score' => $c->risk_score, 'risk_level' => $c->risk_level]);
                Notification::make()->title('Fraud check: '.ucfirst($c->risk_level))
                    ->body(($c->success_ratio !== null ? $c->success_ratio.'% success · ' : '').$c->delivered.' delivered / '.$c->returned.' returned')
                    ->send();
            });
    }

    /** তালিকায় দেখানোর লেখা: "Safe 94%" */
    public static function riskLabel(Order $r): ?string
    {
        if (! $r->risk_level) {
            return null;
        }
        $ratio = $r->fraudCheck?->success_ratio;

        return ucfirst($r->risk_level).($ratio !== null ? ' '.rtrim(rtrim((string) $ratio, '0'), '.').'%' : '');
    }

    public static function riskColor(?string $level): string
    {
        return match ($level) {
            'safe' => 'success', 'caution' => 'warning', 'risky' => 'danger', default => 'gray',
        };
    }
}
