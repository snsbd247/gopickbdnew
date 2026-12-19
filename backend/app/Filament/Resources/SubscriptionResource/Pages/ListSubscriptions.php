<?php

namespace App\Filament\Resources\SubscriptionResource\Pages;

use App\Filament\Resources\SubscriptionResource;
use App\Filament\Support\NrListPage;
use App\Models\Order;
use App\Models\Subscription;
use App\Services\Subscription\Subscriptions;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

class ListSubscriptions extends ListRecords
{
    use NrListPage;

    protected static string $resource = SubscriptionResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Subscriptions', 'subtitle' => 'Orders that repeat every week, 2 weeks or month — created automatically every morning at 7:00', 'icon' => 'heroicon-o-arrow-path', 'unit' => 'subscriptions', 'search' => 'Search name or phone...'];
    }

    public function nrButtons(): array
    {
        return Permissions::can('subscriptions', 'create')
            ? [['label' => 'New subscription', 'icon' => 'heroicon-o-plus', 'action' => 'newSubscription', 'solid' => true]]
            : [];
    }

    /** কাস্টমার ফোনে বললে: আগের অর্ডার নম্বর থেকে */
    public function newSubscriptionAction(): Action
    {
        return Action::make('newSubscription')->label('New subscription')
            ->modalDescription('Repeats an earlier order: same products, quantities, address and delivery area. Prices are taken fresh each time.')
            ->form([
                Forms\Components\TextInput::make('order_no')->label('Order number')->required()->maxLength(40)->placeholder('e.g. GP-261220-3'),
                Forms\Components\Select::make('every')->label('How often')->options(Subscription::EVERY)->default('month')->required(),
                Forms\Components\DatePicker::make('next_on')->label('First new order on')->native(false)->minDate(today()->addDay())->default(today()->addWeek()->toDateString())->required(),
            ])
            ->action(function (array $data) {
                $order = Order::where('order_no', ltrim(trim((string) $data['order_no']), '#'))->first();
                if (! $order) {
                    Notification::make()->title('Order not found')->danger()->send();

                    return;
                }
                try {
                    app(Subscriptions::class)->fromOrder($order, $data['every'], auth()->user(), $data['next_on']);
                    Notification::make()->title('Subscription started for '.$order->name)->success()->send();
                } catch (RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public function nrCards(): array
    {
        $base = Subscription::query();

        return [
            ['Active', (clone $base)->where('status', Subscription::ACTIVE)->count(), 'green', 'heroicon-o-arrow-path', 'active'],
            ['Due in 7 days', (clone $base)->where('status', Subscription::ACTIVE)->whereDate('next_on', '<=', today()->addDays(7))->count(), 'blue', 'heroicon-o-calendar-days', 'soon'],
            ['Paused', (clone $base)->where('status', Subscription::PAUSED)->count(), 'amber', 'heroicon-o-pause', 'paused'],
            ['Last order failed', (clone $base)->where('status', '!=', Subscription::CANCELLED)->whereNotNull('last_error')->count(), 'red', 'heroicon-o-exclamation-triangle', 'failed'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'soon' => $q->where('status', Subscription::ACTIVE)->whereDate('next_on', '<=', today()->addDays(7)),
            'failed' => $q->where('status', '!=', Subscription::CANCELLED)->whereNotNull('last_error'),
            default => $q->where('status', $card),
        };
    }

    public function nrFilters(): array
    {
        return [
            'state' => ['All statuses', Subscription::STATUSES],
            'every' => ['How often', Subscription::EVERY],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->with(['lastOrder:id,order_no', 'fromOrder:id,order_no']);
        $q->when($this->fv('state'), fn ($q, $v) => $q->where('status', $v));
        $q->when($this->fv('every'), fn ($q, $v) => $q->where('every', $v));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['name', 'phone'];
    }
}
