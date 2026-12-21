<?php

namespace App\Filament\Resources\SupplierResource\Pages;

use App\Filament\Resources\SupplierResource;
use App\Filament\Support\PartyPayment;
use Filament\Actions;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

/** সাপ্লায়ার প্রোফাইল (v1.36.0): কার্ড, টাকা দেয়া (পুরনো পারচেজ আগে), স্টেটমেন্ট, ট্যাব */
class ViewSupplier extends ViewRecord
{
    protected static string $resource = SupplierResource::class;

    public function getTitle(): string
    {
        return $this->record->name;
    }

    public function getSubheading(): ?string
    {
        return collect([$this->record->contact_person, $this->record->phone])->filter()->implode(' · ') ?: null;
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\ViewEntry::make('account_summary')->hiddenLabel()->columnSpanFull()
                ->view('filament.party.supplier-summary')
                ->state(fn () => \App\Services\Payments\SupplierPayments::summary($this->record)),
            Infolists\Components\Section::make('Details')->collapsible()->collapsed()->columns(4)->schema([
                Infolists\Components\TextEntry::make('contact_person')->placeholder('—'),
                Infolists\Components\TextEntry::make('phone')->placeholder('—'),
                Infolists\Components\TextEntry::make('email')->placeholder('—'),
                Infolists\Components\TextEntry::make('bin')->label('BIN')->placeholder('—'),
                Infolists\Components\TextEntry::make('address')->placeholder('—')->columnSpan(2),
                Infolists\Components\TextEntry::make('notes')->placeholder('—')->columnSpan(2),
            ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        $from = now()->startOfYear()->toDateString();
        $to = now()->toDateString();

        return [
            PartyPayment::supplier(Actions\Action::class, fn () => $this->record)
                ->after(fn () => $this->redirect(SupplierResource::getUrl('view', ['record' => $this->record]))),
            Actions\ActionGroup::make([
                Actions\Action::make('statementPrint')->label('Print / PDF')->icon('heroicon-o-printer')
                    ->url(fn () => route('admin.statement', ['type' => 'supplier', 'id' => $this->record->id, 'from' => $from, 'to' => $to]))->openUrlInNewTab(),
                Actions\Action::make('statementCsv')->label('Excel (CSV)')->icon('heroicon-o-arrow-down-tray')
                    ->url(fn () => route('admin.statement', ['type' => 'supplier', 'id' => $this->record->id, 'from' => $from, 'to' => $to, 'format' => 'csv'])),
            ])->label('Statement')->icon('heroicon-o-document-chart-bar')->button()->color('gray'),
            Actions\Action::make('newPurchase')->label('New purchase')->icon('heroicon-o-plus')->color('gray')
                ->visible(fn () => \App\Filament\Resources\PurchaseResource::canCreate())
                ->url(fn () => \App\Filament\Resources\PurchaseResource::getUrl('create')),
            Actions\EditAction::make()->color('gray')->form(fn (\Filament\Forms\Form $form) => SupplierResource::form($form)),
        ];
    }
}
