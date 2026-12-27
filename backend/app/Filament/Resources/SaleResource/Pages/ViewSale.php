<?php

namespace App\Filament\Resources\SaleResource\Pages;

use App\Filament\Resources\SaleResource;
use App\Models\Order;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Throwable;

class ViewSale extends ViewRecord
{
    protected static string $resource = SaleResource::class;

    public function getTitle(): string
    {
        return ($this->record->source === Order::SOURCE_STORE ? 'Sale ' : 'POS sale ').$this->record->order_no;
    }

    protected function getHeaderActions(): array
    {
        $o = $this->record;

        return [
            Actions\Action::make('print')->label('Print invoice (A4)')
                ->icon('heroicon-o-document-text')->url(SaleResource::printUrl($o))->openUrlInNewTab(),
            Actions\Action::make('receipt')->label('Print receipt (thermal)')->color('gray')
                ->icon('heroicon-o-printer')->url(SaleResource::receiptUrl($o))->openUrlInNewTab(),
            // এই ইনভয়েসে টাকা নেয়া (v1.36.0)
            \App\Filament\Support\PartyPayment::invoice(Actions\Action::class, fn () => $this->record->refresh())
                ->after(fn () => $this->redirect(SaleResource::getUrl('view', ['record' => $this->record]))),
            Actions\Action::make('customer')->label('Customer profile')->icon('heroicon-o-user')->color('gray')
                ->visible(fn () => $o->customer_id && $o->phone !== \App\Services\Pos\PosService::WALK_IN_PHONE && \App\Filament\Resources\CustomerResource::canViewAny())
                ->url(fn () => \App\Filament\Resources\CustomerResource::getUrl('view', ['record' => $o->customer_id])),
            // ফেরত / ভুল বিক্রি: Returns মডিউল দিয়ে (স্টক ফেরত, টাকা ফেরত আর হিসাব সেখানে ঠিক হয়)
            Actions\Action::make('openEmi')->label(fn () => \App\Models\EmiPlan::where('order_id', $this->record->id)->exists() ? 'EMI' : 'Make EMI')->icon('heroicon-o-calendar-days')->color('gray')
                ->visible(fn () => \App\Filament\Resources\EmiPlanResource::canAccess() && (\App\Models\EmiPlan::where('order_id', $this->record->id)->exists()
                    || (\App\Filament\Resources\EmiPlanResource::canCreate() && $this->record->status === \App\Models\Order::DELIVERED && $this->record->posDue() > 0)))
                ->url(fn () => ($p = \App\Models\EmiPlan::where('order_id', $this->record->id)->first()) ? \App\Filament\Resources\EmiPlanResource::getUrl('view', ['record' => $p]) : \App\Filament\Resources\EmiPlanResource::getUrl('create').'?order='.$this->record->id),
            Actions\Action::make('returnItems')->label('Return items')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                ->visible(fn () => \App\Support\Modules::enabled('returns') && in_array($o->status, [Order::DELIVERED, Order::PARTIAL_DELIVERED], true)
                    && app(\App\Services\Returns\ReturnService::class)->returnable($o->loadMissing('items')) !== [] && \App\Support\Permissions::can('sales', 'edit'))
                ->modalDescription('A return is created for the items below. Then receive the goods and refund the money on the return page.')
                ->form(fn () => [
                    Forms\Components\Select::make('reason')->options(\App\Models\ReturnRequest::REASONS)->required()->default('other'),
                    Forms\Components\TextInput::make('note')->maxLength(200),
                    ...collect(app(\App\Services\Returns\ReturnService::class)->returnable($o->loadMissing('items')))->map(fn ($left, $id) => Forms\Components\TextInput::make('qty_'.$id)
                        ->label($o->items->firstWhere('id', $id)?->product_name ?? 'Item')->numeric()->minValue(0)->maxValue($left)->default($left))->values()->all(),
                ])
                ->action(function (array $data) use ($o) {
                    $lines = [];
                    foreach ($data as $k => $v) {
                        if (str_starts_with($k, 'qty_') && (float) $v > 0) {
                            $lines[] = ['order_item_id' => (int) substr($k, 4), 'qty' => $v];
                        }
                    }
                    try {
                        $r = app(\App\Services\Returns\ReturnService::class)->create($o, $lines, $data['reason'], $data['note'] ?? null, by: auth()->user());
                        Notification::make()->title('Return '.$r->return_no.' created')->body('Receive the goods and refund on the return page.')->success()->send();
                        $this->redirect(\App\Filament\Resources\ReturnRequestResource::getUrl('view', ['record' => $r]));
                    } catch (Throwable $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
            Actions\Action::make('new')->label('New sale')->icon('heroicon-o-plus')->color('gray')
                ->visible(fn () => SaleResource::canCreate())->url(SaleResource::getUrl('create')),
        ];
    }
}
