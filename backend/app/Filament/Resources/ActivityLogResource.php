<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ActivityLogResource\Pages;
use App\Models\ActivityLog;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** কাজের হিসাব: কে কখন কী বদলাল বা মুছল (শুধু দেখা) — plan.md §১৪.ঠ-১ */
class ActivityLogResource extends Resource
{
    protected static ?string $model = ActivityLog::class;
    protected static ?string $navigationIcon = 'heroicon-o-clock';
    protected static ?string $modelLabel = 'activity';
    protected static ?string $pluralModelLabel = 'activity log';
    protected static ?string $slug = 'activity-log';
    protected static bool $shouldRegisterNavigation = false;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('When')->html()->sortable()
                    ->formatStateUsing(fn ($state) => e($state->format('d M Y')).'<span class="nr-sub-line muted">'.e($state->format('h:i A')).'</span>'),
                Tables\Columns\TextColumn::make('user_name')->label('Who')->placeholder('—'),
                Tables\Columns\TextColumn::make('action')->label('What')->html()
                    ->formatStateUsing(fn ($state, ActivityLog $r) => '<span class="nr-pill '.(['deleted' => 'st-cancelled', 'created' => 'st-delivered', 'updated' => 'st-pending', 'security' => 'nr-pill-violet'][$state] ?? 'nr-pill-gray').'">'.e(ActivityLog::ACTIONS[$state] ?? $state).'</span><span class="nr-sub-line muted">'.e($r->area).'</span>'),
                Tables\Columns\TextColumn::make('subject')->label('Item')->wrap()->html()
                    ->formatStateUsing(fn ($state, ActivityLog $r) => '<b>'.e($state).'</b>'.($r->subject_type ? '<span class="nr-sub-line muted">'.e(str($r->subject_type)->headline()).' #'.$r->subject_id.'</span>' : '')),
                Tables\Columns\TextColumn::make('id')->label('Changes')->html()->wrap()
                    ->formatStateUsing(fn (ActivityLog $r) => self::changes($r, 4)),
                Tables\Columns\TextColumn::make('ip')->label('IP')->visibleFrom('2xl')->placeholder('—'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->iconButton()->tooltip('All changes')->visible(fn (ActivityLog $r) => count($r->changes ?? []) > 4)
                    ->modalHeading(fn (ActivityLog $r) => $r->subject)->modalContent(fn (ActivityLog $r) => new \Illuminate\Support\HtmlString(self::changes($r)))->form([]),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    /** "price: 200 → 180" লাইনগুলো */
    public static function changes(ActivityLog $r, ?int $max = null): string
    {
        $all = $r->changes ?? [];
        if ($all === []) {
            return '<span class="nr-sub-line muted">—</span>';
        }
        $v = fn ($x) => $x === null || $x === '' ? '<i>empty</i>' : e(is_scalar($x) ? (string) $x : json_encode($x));
        $out = '';
        foreach ($max ? array_slice($all, 0, $max, true) : $all as $k => [$a, $b]) {
            $name = e(str($k)->replace('_id', '')->replace('_', ' ')->ucfirst());
            $out .= '<div class="nr-chg"><b>'.$name.':</b> '.match ($r->action) {
                'created' => $v($b),
                'deleted' => $v($a),
                default => '<s>'.$v($a).'</s> → <span>'.$v($b).'</span>',
            }.'</div>';
        }

        return $out.($max && count($all) > $max ? '<span class="nr-sub-line muted">+'.(count($all) - $max).' more</span>' : '');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListActivityLogs::route('/')];
    }
}
