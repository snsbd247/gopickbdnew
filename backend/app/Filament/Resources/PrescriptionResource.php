<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PrescriptionResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Models\Prescription;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** প্রেসক্রিপশন রেজিস্টার: কোন ওষুধ কাকে, কোন ডাক্তারের লেখায়, কবে (মডিউল pharmacy) */
class PrescriptionResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'pharmacy';

    protected static ?string $model = Prescription::class;
    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';
    protected static ?string $modelLabel = 'prescription';
    protected static ?string $slug = 'pharmacy/prescriptions';
    protected static bool $shouldRegisterNavigation = false;

    public static function canCreate(): bool
    {
        return false; // বিক্রির সময় নিজে হয়
    }

    /** প্রেসক্রিপশনের ওষুধগুলো: "Name × ১০" */
    public static function medicines(Prescription $p): string
    {
        $items = $p->order?->items ?? collect();
        $rx = \App\Services\Pharmacy\Pharmacy::of($items->pluck('product_id'))->where('rx', true);

        return $items->filter(fn ($i) => $rx->has($i->product_id))->map(fn ($i) => $i->product_name.' × '.\App\Support\Qty::fmt($i->qty))->implode(', ') ?: '—';
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            Tables\Columns\TextColumn::make('created_at')->label('Date')->dateTime('M j, Y')->description(fn (Prescription $p) => $p->order?->order_no),
            Tables\Columns\TextColumn::make('patient')->weight('bold')->description(fn (Prescription $p) => collect([$p->patient_age ? 'Age '.$p->patient_age : null, $p->customer?->phone])->filter()->implode(' · ')),
            Tables\Columns\TextColumn::make('doctor'),
            Tables\Columns\TextColumn::make('meds')->label('Medicines')->state(fn (Prescription $p) => self::medicines($p))->wrap(),
            Tables\Columns\TextColumn::make('creator.name')->label('Sold by')->placeholder('—'),
        ])->actions([
            Tables\Actions\Action::make('viewPhoto')->iconButton()->icon('heroicon-o-photo')->color('gray')->tooltip('Photo of the prescription')->visible(fn (Prescription $p) => filled($p->photo))
                ->url(fn (Prescription $p) => route('admin.pharmacy.photo', $p->id))->openUrlInNewTab(),
            Tables\Actions\Action::make('viewBill')->iconButton()->icon('heroicon-o-document-text')->color('gray')->tooltip('Bill')
                ->visible(fn (Prescription $p) => $p->order !== null && (\App\Support\Permissions::can('pos', 'view') || \App\Support\Permissions::can('sales', 'view')))
                ->url(fn (Prescription $p) => $p->order->source === \App\Models\Order::SOURCE_STORE ? route('admin.sales.invoice', $p->order_id) : route('admin.pos.receipt', $p->order_id))->openUrlInNewTab(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPrescriptions::route('/')];
    }
}
