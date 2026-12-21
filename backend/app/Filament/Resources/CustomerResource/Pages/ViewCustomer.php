<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Filament\Resources\CustomerResource;
use App\Filament\Support\PartyPayment;
use App\Services\Due\DueBook;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Throwable;

/** কাস্টমার প্রোফাইল (v1.36.0): কার্ড, টাকা নেয়া (পুরনো বিল আগে), স্টেটমেন্ট, SMS রিমাইন্ডার, ট্যাব */
class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    public function getTitle(): string
    {
        return $this->record->name ?: 'Customer';
    }

    public function getSubheading(): ?string
    {
        return $this->record->phone;
    }

    protected function getHeaderActions(): array
    {
        $c = fn () => $this->record;
        $from = now()->startOfYear()->toDateString();
        $to = now()->toDateString();

        return [
            PartyPayment::customer(Actions\Action::class, $c)
                ->after(fn () => $this->redirect(CustomerResource::getUrl('view', ['record' => $this->record]))),
            Actions\ActionGroup::make([
                Actions\Action::make('statementPrint')->label('Print / PDF')->icon('heroicon-o-printer')
                    ->url(fn () => route('admin.statement', ['type' => 'customer', 'id' => $this->record->id, 'from' => $from, 'to' => $to]))->openUrlInNewTab(),
                Actions\Action::make('statementCsv')->label('Excel (CSV)')->icon('heroicon-o-arrow-down-tray')
                    ->url(fn () => route('admin.statement', ['type' => 'customer', 'id' => $this->record->id, 'from' => $from, 'to' => $to, 'format' => 'csv'])),
            ])->label('Statement')->icon('heroicon-o-document-chart-bar')->button()->color('gray'),
            Actions\Action::make('smsReminder')->label('SMS reminder')->icon('heroicon-o-chat-bubble-left-ellipsis')->color('gray')
                ->visible(fn () => DueBook::on() && \App\Support\Permissions::can('due_book', 'edit') && \App\Services\Pos\PosService::customerDue($this->record) > 0)
                ->requiresConfirmation()
                ->modalDescription(fn () => app(DueBook::class)->message($this->record))
                ->action(function () {
                    try {
                        app(DueBook::class)->remind($this->record, auth()->user());
                        Notification::make()->title('Reminder SMS queued')->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
            Actions\EditAction::make()->color('gray'),
        ];
    }
}
