<?php

namespace App\Filament\Resources\CustomerResource\RelationManagers;

use App\Filament\Support\StatementTab;

class StatementRelationManager extends StatementTab
{
    protected static string $relationship = 'orders';

    public static function partyType(): string
    {
        return 'customer';
    }
}
