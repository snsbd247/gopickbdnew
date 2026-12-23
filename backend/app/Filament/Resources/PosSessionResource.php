<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PosSessionResource\Pages;
use App\Filament\Support\PosAccess;
use App\Filament\Support\Ui;
use App\Models\PosSession;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/** POS শিফট: কে কখন খুলল/বন্ধ করল, বিক্রি, ক্যাশের পার্থক্য, Z-রিপোর্ট */
class PosSessionResource extends Resource
{
    use PosAccess;

    protected static ?string $model = PosSession::class;
    protected static ?string $modelLabel = 'shift';
    protected static ?string $navigationIcon = 'heroicon-o-clock';
    protected static ?string $slug = 'pos/shifts';
    protected static bool $shouldRegisterNavigation = false;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['terminal', 'user'])->withCount('orders')->withSum('orders as sales', 'total'))
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('Shift')->formatStateUsing(fn ($state) => '#'.$state)->sortable(),
                Tables\Columns\TextColumn::make('terminal.name')->label('Counter')->html()
                    ->formatStateUsing(fn ($state, PosSession $r) => Ui::two((string) $state, (string) $r->user?->name)),
                Tables\Columns\TextColumn::make('opened_at')->label('Opened')->dateTime('M j, h:i A')->sortable(),
                Tables\Columns\TextColumn::make('closed_at')->label('Closed')->html()
                    ->state(fn (PosSession $r) => $r->closed_at ? e($r->closed_at->format('M j, h:i A')) : Ui::pill('Open', 'green')),
                Tables\Columns\TextColumn::make('orders_count')->label('Sales')->alignCenter(),
                Tables\Columns\TextColumn::make('sales')->label('Total')->formatStateUsing(fn ($state) => Ui::money((float) $state))->default(0),
                Tables\Columns\TextColumn::make('difference')->label('Cash difference')->html()
                    ->state(fn (PosSession $r) => $r->difference === null ? '—' : new HtmlString(
                        (abs((float) $r->difference) < 0.01 ? Ui::pill('Matched', 'green')->toHtml() : '<b style="color:'.((float) $r->difference < 0 ? '#b91c1c' : '#047857').'">'.e(((float) $r->difference > 0 ? '+' : '').Ui::money((float) $r->difference)).'</b>'))),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('pos_terminal_id')->label('Counter')->relationship('terminal', 'name'),
                // শুধু স্টাফ (কাস্টমার আর লুকানো ডেভেলপার নয়)
                Tables\Filters\SelectFilter::make('user_id')->label('Cashier')
                    ->relationship('user', 'name', fn ($query) => $query->where('type', \App\Models\User::TYPE_ADMIN)->visibleToStaff()),
            ])
            ->actions([
                Tables\Actions\Action::make('z')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Shift report (Z)')
                    ->url(fn (PosSession $r) => route('admin.pos.shift', $r))->openUrlInNewTab(),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPosSessions::route('/')];
    }
}
