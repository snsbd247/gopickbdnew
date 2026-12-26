<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PayrollRunResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\PayrollRun;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** মাসিক বেতন (ফেজ ১৪) */
class PayrollRunResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'hrm';

    protected static ?string $model = PayrollRun::class;
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $modelLabel = 'payroll';
    protected static ?string $slug = 'hr/payroll';
    protected static bool $shouldRegisterNavigation = false;

    public static function canCreate(): bool
    {
        return false; // "Run payroll" অ্যাকশন দিয়ে
    }

    public static function tone(string $s): string
    {
        return match ($s) { 'paid' => 'green', 'approved' => 'blue', default => 'amber' };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('payslips')->withSum('payslips as paid_sum', 'paid_amount'))
            ->defaultSort('month', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('month')->label('Month')->formatStateUsing(fn ($state, PayrollRun $r) => $r->label())->sortable(),
                Tables\Columns\TextColumn::make('payslips_count')->label('Staff')->alignCenter(),
                Tables\Columns\TextColumn::make('working_days')->label('Working days')->alignCenter(),
                Tables\Columns\TextColumn::make('total_net')->label('Net pay')->alignEnd()->formatStateUsing(fn ($state) => Ui::money($state)),
                Tables\Columns\TextColumn::make('paid_sum')->label('Paid')->alignEnd()->formatStateUsing(fn ($state) => Ui::money($state))
                    ->description(fn (PayrollRun $r) => $r->status === 'approved' && ($due = (float) $r->total_net - (float) $r->paid_sum) > 0 ? 'Due '.Ui::money($due) : null),
                Tables\Columns\TextColumn::make('status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state, PayrollRun $r) => Ui::pill($state === 'approved' && (float) $r->paid_sum > 0 ? 'Partly paid' : (PayrollRun::STATUSES[$state] ?? $state), self::tone($state))),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')
                    ->url(fn (PayrollRun $r) => self::getUrl('view', ['record' => $r])),
                Tables\Actions\Action::make('print')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print payslips')
                    ->url(fn (PayrollRun $r) => route('admin.print', ['type' => 'payroll', 'id' => $r->id]), shouldOpenInNewTab: true),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayrollRuns::route('/'),
            'view' => Pages\ViewPayrollRun::route('/{record}'),
        ];
    }
}
