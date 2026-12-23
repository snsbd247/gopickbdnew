<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WarrantyClaimResource\Pages;
use App\Filament\Support\Ui;
use App\Models\OrderPayment;
use App\Models\ProductSerial;
use App\Models\Supplier;
use App\Models\WarrantyClaim;
use App\Services\Serial\Serials;
use App\Services\Serial\Warranty;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** ওয়ারেন্টি ক্লেইম (মডিউল serials, v1.33.0): নতুন ক্লেইম Warranty check পাতা থেকে */
class WarrantyClaimResource extends Resource
{
    protected static ?string $model = WarrantyClaim::class;
    protected static ?string $navigationIcon = 'heroicon-o-wrench-screwdriver';
    protected static ?string $modelLabel = 'warranty claim';
    protected static ?string $slug = 'warranty-claims';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Serials::on() && Permissions::canOpen(static::class);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    private static function run(callable $fn, string $ok): void
    {
        try {
            $fn(app(Warranty::class));
            Notification::make()->title($ok)->success()->send();
        } catch (\RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    /** শাখার স্টাফ শুধু নিজের শাখার অর্ডারেরগুলো দেখে */
    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Support\Branches::scopeByOrder(parent::getEloquentQuery(), true);
    }

    public static function table(Table $table): Table
    {
        $edit = fn () => Permissions::can('warranty', 'edit');
        $is = fn (array $st) => fn (WarrantyClaim $r) => $edit() && in_array($r->status, $st, true);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product.mainImage', 'serial', 'order:id,order_no', 'replacement', 'supplier:id,name']))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('claim_no')->label('Claim')->searchable()->weight('bold')
                    ->description(fn (WarrantyClaim $r) => $r->created_at->format('j M Y')),
                Tables\Columns\TextColumn::make('product_id')->label('Product')->html()
                    ->formatStateUsing(fn ($state, WarrantyClaim $r) => Ui::thumb($r->product?->mainImage?->path, $r->product?->name ?? '—', $r->serial ? 'S/N '.$r->serial->serial : ($r->order ? 'Invoice '.$r->order->order_no : null))),
                Tables\Columns\TextColumn::make('name')->label('Customer')->searchable()->description(fn (WarrantyClaim $r) => $r->phone),
                Tables\Columns\TextColumn::make('problem')->limit(50)->wrap(),
                Tables\Columns\TextColumn::make('in_warranty')->label('Warranty')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill($state ? 'In warranty' : 'Out of warranty', $state ? 'green' : 'red')->toHtml()),
                Tables\Columns\TextColumn::make('status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state, WarrantyClaim $r) => Ui::pill(WarrantyClaim::STATUSES[$state] ?? $state, WarrantyClaim::TONES[$state] ?? 'gray')->toHtml()
                        .($r->resolution ? '<br><span class="nr-empty">'.e(WarrantyClaim::RESOLUTIONS[$r->resolution] ?? $r->resolution).($r->replacement ? ': '.e($r->replacement->serial) : '').'</span>' : '')
                        .((float) $r->charge > 0 ? '<br><span class="nr-empty">Charge '.e(Ui::money((float) $r->charge)).($r->charge_paid ? ' (paid)' : '').'</span>' : '')),
            ])
            ->actions([
                Tables\Actions\Action::make('view')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Details')
                    ->modalHeading(fn (WarrantyClaim $r) => 'Claim '.$r->claim_no)->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (WarrantyClaim $r) => view('filament.partials.warranty-claim', ['c' => $r])),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('checking')->label('Start checking')->icon('heroicon-o-magnifying-glass')
                        ->visible($is([WarrantyClaim::RECEIVED]))
                        ->action(fn (WarrantyClaim $r) => self::run(fn (Warranty $w) => $w->checking($r, auth()->user()), 'Checking')),
                    Tables\Actions\Action::make('toSupplier')->label('Send to supplier / service centre')->icon('heroicon-o-truck')
                        ->visible($is([WarrantyClaim::RECEIVED, WarrantyClaim::CHECKING]))
                        ->fillForm(fn (WarrantyClaim $r) => ['supplier_id' => $r->serial?->supplier_id])
                        ->form(fn (WarrantyClaim $r) => [
                            Forms\Components\Select::make('supplier_id')->label('Supplier')->options(fn () => Supplier::orderBy('name')->pluck('name', 'id'))->searchable()
                                ->helperText($r->serial?->supplier_warranty_until ? 'Supplier warranty '.($r->serial->supplier_warranty_until->isPast() ? 'ENDED on ' : 'till ').$r->serial->supplier_warranty_until->format('j M Y') : null),
                        ])
                        ->action(fn (WarrantyClaim $r, array $data) => self::run(fn (Warranty $w) => $w->toSupplier($r, $data['supplier_id'] ? (int) $data['supplier_id'] : null, auth()->user()), 'Sent to supplier')),
                    Tables\Actions\Action::make('back')->label('Back from supplier')->icon('heroicon-o-arrow-uturn-left')
                        ->visible($is([WarrantyClaim::AT_SUPPLIER]))
                        ->action(fn (WarrantyClaim $r) => self::run(fn (Warranty $w) => $w->backFromSupplier($r, auth()->user()), 'Back — now checking')),
                    Tables\Actions\Action::make('repaired')->label('Repaired / not covered → ready')->icon('heroicon-o-check-circle')->color('success')
                        ->visible($is([WarrantyClaim::RECEIVED, WarrantyClaim::CHECKING, WarrantyClaim::AT_SUPPLIER]))
                        ->form(fn (WarrantyClaim $r) => [
                            Forms\Components\Radio::make('resolution')->label('Result')->options(['repaired' => 'Repaired', 'rejected' => 'Rejected (not covered — giving it back as it is)'])->default('repaired')->required(),
                            Forms\Components\TextInput::make('charge')->label('Repair charge to the customer')->numeric()->minValue(0)->prefix('৳')->default(0)
                                ->helperText($r->in_warranty ? 'In warranty — usually free.' : 'Out of warranty.'),
                            Forms\Components\TextInput::make('note')->label('Note')->maxLength(200),
                        ])
                        ->action(fn (WarrantyClaim $r, array $data) => self::run(fn (Warranty $w) => $w->resolve($r, $data['resolution'], (float) ($data['charge'] ?? 0), $data['note'] ?? null, auth()->user()), 'Ready for the customer')),
                    Tables\Actions\Action::make('replace')->label('Replace with a new piece')->icon('heroicon-o-arrow-path')->color('warning')
                        ->visible($is([WarrantyClaim::RECEIVED, WarrantyClaim::CHECKING, WarrantyClaim::AT_SUPPLIER]))
                        ->form(fn (WarrantyClaim $r) => $r->serial ? [
                            Forms\Components\TextInput::make('serial')->label('New piece — scan its serial number')->required()->autofocus()
                                ->datalist(fn () => ProductSerial::where('product_id', $r->product_id)->where('status', ProductSerial::IN_STOCK)->limit(30)->pluck('serial')->all())
                                ->helperText('Warranty of the new piece continues to the old end date ('.($r->serial->warranty_until?->format('j M Y') ?? '—').').'),
                        ] : [Forms\Components\Placeholder::make('i')->hiddenLabel()->content('One piece of this product leaves stock (main warehouse).')])
                        ->action(fn (WarrantyClaim $r, array $data) => self::run(fn (Warranty $w) => $w->replace($r, $data['serial'] ?? null, auth()->user()), 'Replaced — ready for the customer')),
                    Tables\Actions\Action::make('deliver')->label('Give back to customer')->icon('heroicon-o-hand-raised')->color('success')
                        ->visible($is([WarrantyClaim::READY]))
                        ->form(fn (WarrantyClaim $r) => (float) $r->charge > 0 ? [
                            Forms\Components\Select::make('method')->label('Charge '.Ui::money((float) $r->charge).' paid by')->options(collect(OrderPayment::METHODS)->except(['wallet', 'gift_card'])->all())->default('cash')->required(),
                        ] : [])
                        ->requiresConfirmation(fn (WarrantyClaim $r) => (float) $r->charge <= 0)
                        ->action(fn (WarrantyClaim $r, array $data) => self::run(fn (Warranty $w) => $w->deliver($r, $data['method'] ?? null, auth()->user()), 'Claim closed')),
                    Tables\Actions\Action::make('cancel')->label('Cancel claim')->icon('heroicon-o-x-circle')->color('danger')
                        ->authorize(fn () => Permissions::can('warranty', 'edit'))
                        ->visible($is([WarrantyClaim::RECEIVED, WarrantyClaim::CHECKING]))
                        ->form([Forms\Components\TextInput::make('reason')->maxLength(200)])
                        ->action(fn (WarrantyClaim $r, array $data) => self::run(fn (Warranty $w) => $w->cancel($r, $data['reason'] ?? null, auth()->user()), 'Claim cancelled')),
                ]),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListWarrantyClaims::route('/')];
    }
}
