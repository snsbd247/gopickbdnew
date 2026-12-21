<?php

namespace App\Filament\Resources\SupplierResource\RelationManagers;

use App\Filament\Support\StatementTab;

class StatementRelationManager extends StatementTab
{
    protected static string $relationship = 'purchases';

    public static function partyType(): string
    {
        return 'supplier';
    }
}
