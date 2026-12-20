<?php

namespace App\Filament\Pages\Field;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SrRoute;
use App\Services\FieldSales\FieldSales;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Throwable;

/** SR-এর নিজের পাতা (মডিউল field_sales): আজকের রুটের দোকান — অর্ডার নাও / অর্ডার নেই / দোকান বন্ধ, নতুন দোকান, টার্গেট */
class MyRoute extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-map';
    protected static ?string $title = 'My route';
    protected static ?string $slug = 'my-route';
    protected static string $view = 'filament.pages.my-route';
    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public ?int $route = null;

    public static function canAccess(): bool
    {
        return FieldSales::on() && Permissions::canOpen(static::class);
    }

    private function fs(): FieldSales
    {
        return app(FieldSales::class);
    }

    public function myRoutes(): Collection
    {
        return $this->fs()->routes(auth()->user());
    }

    public function current(): ?SrRoute
    {
        $all = $this->myRoutes();

        return ($this->route ? $all->firstWhere('id', $this->route) : null) ?? $all->first();
    }

    public function outlets(): Collection
    {
        $r = $this->current();

        return $r ? $this->fs()->outlets(auth()->user(), $r) : collect();
    }

    public function progress(): array
    {
        return $this->fs()->progress((int) auth()->id());
    }

    private function outlet(array $arguments): Customer
    {
        $r = $this->current();
        abort_unless($r, 404);

        return $r->customers()->findOrFail((int) ($arguments['id'] ?? 0));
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

    public function orderAction(): Action
    {
        return Action::make('order')->label('Take order')->icon('heroicon-o-shopping-cart')->color('primary')
            ->modalHeading(fn (array $arguments) => 'Order — '.rescue(fn () => $this->outlet($arguments)->business_name ?: $this->outlet($arguments)->name, '', report: false))
            ->modalDescription('Prices are worked out by the system (dealer prices for dealers). The office confirms and delivers the order.')
            ->form([
                Forms\Components\Repeater::make('items')->label('Products')->minItems(1)->defaultItems(1)->required()
                    ->schema([
                        Forms\Components\Select::make('item')->label('Product')->required()->searchable()
                            ->getSearchResultsUsing(fn (string $search) => \App\Filament\Support\ProductPicker::search($search))
                            ->getOptionLabelUsing(fn ($value) => \App\Filament\Support\ProductPicker::label((string) $value)),
                        Forms\Components\TextInput::make('qty')->label('Qty')->numeric()->minValue(0.001)->default(1)->required(),
                    ])->columns(2),
                Forms\Components\TextInput::make('note')->label('Note')->maxLength(150),
                Forms\Components\Hidden::make('lat'),
                Forms\Components\Hidden::make('lng'),
            ])
            ->action(fn (array $arguments, array $data) => $this->run(function () use ($arguments, $data) {
                $items = array_map(function ($i) {
                    [$pid, $vid] = \App\Filament\Support\ProductPicker::parse($i['item'] ?? null);

                    return ['product_id' => $pid, 'variant_id' => $vid, 'qty' => (float) ($i['qty'] ?? 0)];
                }, $data['items'] ?? []);
                $o = $this->fs()->takeOrder(auth()->user(), $this->outlet($arguments), $items, $this->current()?->id,
                    $data['note'] ?? null, self::coord($data['lat'] ?? null, 90), self::coord($data['lng'] ?? null, 180));
                Notification::make()->title('Order '.$o->order_no.' — ৳'.number_format((float) $o->total))->success()->send();
            }, 'Saved'));
    }

    private static function coord(mixed $v, int $max): ?float
    {
        return is_numeric($v) && abs((float) $v) <= $max ? round((float) $v, 7) : null;
    }

    public function noOrderAction(): Action
    {
        return Action::make('noOrder')->label('No order')->icon('heroicon-o-x-mark')->color('gray')
            ->form([
                Forms\Components\Radio::make('result')->label('What happened?')->options(['no_order' => 'Visited, no order', 'closed' => 'Shop was closed'])->default('no_order')->required()->live(),
                Forms\Components\Select::make('reason')->label('Why no order?')->options(array_combine(FieldSales::NO_ORDER_REASONS, FieldSales::NO_ORDER_REASONS))
                    ->visible(fn (Forms\Get $get) => $get('result') === 'no_order')->required(fn (Forms\Get $get) => $get('result') === 'no_order'),
                Forms\Components\TextInput::make('more')->label('Note')->maxLength(150),
            ])
            ->action(fn (array $arguments, array $data) => $this->run(fn () => $this->fs()->noOrder(auth()->user(), $this->outlet($arguments), $data['result'],
                trim(($data['reason'] ?? '').(filled($data['more'] ?? null) ? ' — '.$data['more'] : ''), ' —') ?: null, $this->current()?->id), 'Visit saved'));
    }

    public function addShopAction(): Action
    {
        return Action::make('addShop')->label('Add shop')->icon('heroicon-o-plus')->color('gray')
            ->visible(fn () => $this->current() !== null)
            ->modalHeading(fn () => 'New shop on '.$this->current()?->name)
            ->form([
                Forms\Components\TextInput::make('shop')->label('Shop name')->required()->maxLength(120),
                Forms\Components\TextInput::make('owner')->label('Owner name')->required()->maxLength(100),
                Forms\Components\TextInput::make('phone')->label('Mobile')->tel()->required()->maxLength(20),
                Forms\Components\TextInput::make('address')->label('Address')->required()->maxLength(255),
            ])
            ->action(fn (array $data) => $this->run(fn () => $this->fs()->addOutlet(auth()->user(), $data['shop'], $data['owner'], $data['phone'], $data['address'], $this->current()?->id), 'Shop added'));
    }
}
