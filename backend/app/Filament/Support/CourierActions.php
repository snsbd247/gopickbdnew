<?php

namespace App\Filament\Support;

use App\Models\Order;
use App\Models\Shipment;
use App\Services\Courier\CourierManager;
use App\Services\Courier\PathaoDriver;
use App\Services\Fraud\FraudCheckService;
use Filament\Actions\Action as PageAction;
use Filament\Forms;
use Filament\Forms\Get;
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

        return [
            Forms\Components\Placeholder::make('risk')->hiddenLabel()
                ->visible(fn () => $order?->risk_level === 'risky')
                ->content('⚠ Risky customer (low delivery success). Please confirm by phone before sending.'),
            Forms\Components\ToggleButtons::make('courier')->required()->inline()->live()
                ->default(app(CourierManager::class)->defaultCourier())
                ->options(Shipment::COURIERS),
            Forms\Components\Grid::make(3)->visible(fn (Get $get) => $get('courier') === 'pathao')->schema([
                Forms\Components\Select::make('city_id')->label('City')->live()->searchable()
                    ->default($order?->pathao_city_id)
                    ->options(fn () => rescue(fn () => $pathao->locations('city'), [], false)),
                Forms\Components\Select::make('zone_id')->label('Zone')->live()->searchable()
                    ->default($order?->pathao_zone_id)
                    ->options(fn (Get $get) => $get('city_id') ? rescue(fn () => $pathao->locations('zone', (int) $get('city_id')), [], false) : []),
                Forms\Components\Select::make('area_id')->label('Area (optional)')->searchable()
                    ->default($order?->pathao_area_id)
                    ->options(fn (Get $get) => $get('zone_id') ? rescue(fn () => $pathao->locations('area', (int) $get('zone_id')), [], false) : []),
                Forms\Components\TextInput::make('weight')->label('Weight (kg)')->numeric()->default(0.5)->minValue(0.1),
            ]),
            Forms\Components\Grid::make(3)->visible(fn (Get $get) => $get('courier') === 'manual')->schema([
                Forms\Components\TextInput::make('courier_name')->required(fn (Get $get) => $get('courier') === 'manual'),
                Forms\Components\TextInput::make('tracking_code')->required(fn (Get $get) => $get('courier') === 'manual'),
                Forms\Components\TextInput::make('tracking_url')->url(),
            ]),
            Forms\Components\TextInput::make('note')->label('Note for courier')->maxLength(200),
        ];
    }

    private static function run(Order $order, array $data): void
    {
        try {
            $s = app(CourierManager::class)->send($order, $data['courier'], $data, auth()->user());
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
            ->requiresConfirmation()
            ->modalDescription('শুধু কনফার্মড অর্ডার পাঠানো হবে; বাকিগুলো কারণসহ বাদ যাবে।')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) use ($courier) {
                $r = app(CourierManager::class)->sendMany($records, $courier, auth()->user());
                Notification::make()
                    ->title(count($r['ok']).' sent to '.ucfirst($courier))
                    ->body($r['failed'] ? collect($r['failed'])->map(fn ($m, $no) => "• {$m}")->implode("\n") : null)
                    ->{$r['failed'] ? 'warning' : 'success'}()->persistent()->send();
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
