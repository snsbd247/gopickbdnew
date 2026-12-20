<?php

namespace App\Filament\Pages\Rider;

use App\Models\Shipment;
use App\Services\Rider\Riders;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Throwable;

/** রাইডারের নিজের পাতা (মডিউল riders): হাতে থাকা পার্সেল, Delivered / Couldn't deliver / Returned, হাতে কত টাকা */
class MyDeliveries extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-truck';
    protected static ?string $title = 'My deliveries';
    protected static ?string $slug = 'my-deliveries';
    protected static string $view = 'filament.pages.my-deliveries';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Riders::on() && Permissions::canOpen(static::class);
    }

    public function parcels(): Collection
    {
        return Riders::active((int) auth()->id())->with(['order.items'])->orderBy('attempts')->orderBy('sent_at')->get();
    }

    public function today(): array
    {
        $q = Shipment::where('courier', Shipment::RIDER)->where('rider_id', auth()->id())->where('updated_at', '>=', now()->startOfDay());

        return ['delivered' => (clone $q)->where('courier_status', 'delivered')->count(), 'returned' => (clone $q)->where('courier_status', 'returned')->count()];
    }

    public function cash(): float
    {
        return Riders::cashInHand((int) auth()->id());
    }

    public function feeThisMonth(): float
    {
        return (float) Shipment::where('courier', Shipment::RIDER)->where('rider_id', auth()->id())->where('courier_status', 'delivered')
            ->where('updated_at', '>=', now()->startOfMonth())->sum('delivery_fee');
    }

    private function shipment(array $arguments): Shipment
    {
        return Riders::active((int) auth()->id())->findOrFail((int) ($arguments['id'] ?? 0));
    }

    private function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->title($ok)->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function deliveredAction(): Action
    {
        return Action::make('delivered')->label('Delivered')->icon('heroicon-o-check')->color('success')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Delivered '.$this->shipment($arguments)->order?->order_no.'?')
            ->modalDescription(fn (array $arguments) => ($cod = (float) $this->shipment($arguments)->cod_amount) > 0
                ? 'Did you collect ৳'.number_format($cod).' from the customer?' : 'Already paid — nothing to collect.')
            ->action(fn (array $arguments) => $this->run(fn () => app(Riders::class)->delivered($this->shipment($arguments), auth()->user()), 'Marked delivered'));
    }

    public function failedAction(): Action
    {
        return Action::make('failed')->label('Couldn\'t deliver')->icon('heroicon-o-clock')->color('warning')
            ->form([Forms\Components\Select::make('reason')->label('Why?')->required()->options(array_combine($r = [
                'Phone off / not answering', 'Customer not at home', 'Customer asked for another day', 'Wrong address', 'Other',
            ], $r)), Forms\Components\TextInput::make('more')->label('Note')->maxLength(150)])
            ->action(fn (array $arguments, array $data) => $this->run(fn () => app(Riders::class)->failed($this->shipment($arguments),
                trim($data['reason'].(filled($data['more'] ?? null) ? ' — '.$data['more'] : '')), auth()->user()), 'Saved — try again later'));
    }

    public function returnedAction(): Action
    {
        return Action::make('returned')->label('Return to shop')->icon('heroicon-o-arrow-uturn-left')->color('danger')
            ->requiresConfirmation()->modalDescription('The customer did not take the parcel. Bring it back to the shop.')
            ->form([Forms\Components\TextInput::make('reason')->label('Reason')->required()->maxLength(200)])
            ->action(fn (array $arguments, array $data) => $this->run(fn () => app(Riders::class)->returned($this->shipment($arguments), (string) $data['reason'], auth()->user()), 'Marked returned'));
    }
}
