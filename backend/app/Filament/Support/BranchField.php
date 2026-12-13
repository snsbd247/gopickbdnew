<?php

namespace App\Filament\Support;

use App\Models\Branch;
use App\Support\Branches;
use Filament\Forms;
use Filament\Tables;

/** Multi-branch: ফর্মে "Branch" বাছাই আর টেবিলে শাখার কলাম/ফিল্টার (মডিউল বন্ধ থাকলে লুকানো) */
class BranchField
{
    /** স্টাফ যে শাখাগুলো দেখতে পারে শুধু সেগুলো */
    public static function options(): array
    {
        $ids = Branches::allowedIds(auth()->user());
        $all = Branch::options();

        return $ids === null ? $all : array_intersect_key($all, array_flip($ids));
    }

    public static function select(string $name = 'branch_id'): Forms\Components\Select
    {
        return Forms\Components\Select::make($name)->label('Branch')->required()
            ->options(fn () => self::options())
            ->default(fn () => Branches::currentId())
            ->visible(fn () => Branches::enabled());
    }

    public static function column(): Tables\Columns\TextColumn
    {
        return Tables\Columns\TextColumn::make('branch.code')->label('Branch')->badge()->color('gray')
            ->tooltip(fn ($record) => $record->branch?->name)
            ->visible(fn () => Branches::enabled() && Branches::filterIds() !== null ? count(Branches::filterIds()) > 1 : Branches::enabled());
    }

    public static function filter(): Tables\Filters\SelectFilter
    {
        return Tables\Filters\SelectFilter::make('branch_id')->label('Branch')
            ->options(fn () => self::options())
            ->visible(fn () => Branches::enabled() && count(self::options()) > 1);
    }
}
