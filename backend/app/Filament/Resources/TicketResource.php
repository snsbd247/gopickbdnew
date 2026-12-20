<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TicketResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Ticket;
use App\Services\Helpdesk\Helpdesk;
use App\Support\Permissions;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/** Helpdesk (মডিউল helpdesk): কাস্টমারের টিকিট — তালিকা আর কথোপকথনের পাতা */
class TicketResource extends Resource
{
    protected static ?string $model = Ticket::class;
    protected static ?string $navigationIcon = 'heroicon-o-lifebuoy';
    protected static ?string $navigationLabel = 'Helpdesk';
    protected static ?string $modelLabel = 'ticket';
    protected static ?string $slug = 'helpdesk';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Helpdesk::on() && Permissions::canOpen(static::class);
    }

    public static function canCreate(): bool
    {
        return false; // "New ticket" পপ-আপ দিয়ে
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function statusHtml(Ticket $t): HtmlString
    {
        $tone = [Ticket::OPEN => 'amber', Ticket::PENDING => 'blue', Ticket::SOLVED => 'green', Ticket::CLOSED => 'gray'][$t->status] ?? 'gray';

        return Ui::pill(Ticket::STATUSES[$t->status] ?? $t->status, $tone);
    }

    public static function isLate(Ticket $t): bool
    {
        return $t->status === Ticket::OPEN && ! $t->first_response_at && $t->created_at->lt(now()->subHours(Helpdesk::FIRST_REPLY_HOURS));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_message_at', 'desc')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->recordUrl(fn (Ticket $t) => static::getUrl('view', ['record' => $t]))
            ->columns([
                Tables\Columns\TextColumn::make('no')->label('Ticket')->searchable()->weight('bold')
                    ->description(fn (Ticket $t) => Ticket::CATEGORIES[$t->category] ?? $t->category),
                Tables\Columns\TextColumn::make('subject')->label('Subject')->searchable()->wrap()->limit(70)
                    ->description(fn (Ticket $t) => $t->order ? 'Order #'.$t->order->order_no : null),
                Tables\Columns\TextColumn::make('name')->label('Customer')->searchable(['name', 'phone'])->description(fn (Ticket $t) => $t->phone),
                Tables\Columns\TextColumn::make('status')->label('Status')->html()
                    ->state(fn (Ticket $t) => new HtmlString(self::statusHtml($t)->toHtml()
                        .($t->priority === 'high' ? ' '.Ui::pill('High', 'red')->toHtml() : '')
                        .(self::isLate($t) ? '<span class="nr-sub-line" style="color:#B3261E">No reply for '.Helpdesk::hours($t->created_at->diffInMinutes(now()) / 60).'</span>' : ''))),
                Tables\Columns\TextColumn::make('assignee.name')->label('Staff')->placeholder('Unassigned'),
                Tables\Columns\TextColumn::make('last_message_at')->label('Last message')->since()->sortable(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTickets::route('/'),
            'view' => Pages\ViewTicket::route('/{record}'),
        ];
    }
}
