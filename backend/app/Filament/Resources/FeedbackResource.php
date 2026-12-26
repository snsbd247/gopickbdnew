<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FeedbackResource\Pages;
use App\Filament\Support\Ui;
use App\Models\OrderFeedback;
use App\Services\Feedback\Feedback;
use App\Support\Permissions;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/** Customers → Feedback (মডিউল feedback): কাস্টমারের রেটিং — শুধু দেখা */
class FeedbackResource extends Resource
{
    protected static ?string $model = OrderFeedback::class;
    protected static ?string $slug = 'feedback';
    protected static ?string $navigationIcon = 'heroicon-o-face-smile';
    protected static ?string $navigationLabel = 'Feedback';
    protected static ?string $modelLabel = 'feedback';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Feedback::on() && Permissions::canOpen(static::class);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('answered_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('rating')->label('Rating')->html()->sortable()->placeholder('No answer yet')
                    ->formatStateUsing(fn (int $state) => new HtmlString('<span style="color:#F5A524;letter-spacing:.05em" aria-label="'.$state.' of 5">'.str_repeat('★', $state).'<span style="color:#D9CFD4">'.str_repeat('★', 5 - $state).'</span></span>')),
                Tables\Columns\TextColumn::make('comment')->wrap()->extraAttributes(['style' => 'min-width:190px'])->placeholder('—')->limit(200),
                Tables\Columns\TextColumn::make('order.order_no')->label('Order')->weight('bold')->description(fn (OrderFeedback $f) => $f->order?->name.' · '.$f->phone)
                    ->url(fn (OrderFeedback $f) => $f->order && Permissions::can('orders', 'view') ? OrderResource::getUrl('view', ['record' => $f->order_id]) : null),
                Tables\Columns\TextColumn::make('sent_at')->label('Asked')->date('M j, Y')->sortable(),
                Tables\Columns\TextColumn::make('answered_at')->label('Answered')->dateTime('M j, g:i A')->sortable()->placeholder('—'),
                Tables\Columns\TextColumn::make('ticket_id')->label('Ticket')->html()->placeholder('—')->formatStateUsing(fn () => Ui::pill('Open ticket', 'amber'))
                    ->url(fn (OrderFeedback $f) => $f->ticket_id && TicketResource::canAccess() ? TicketResource::getUrl('view', ['record' => $f->ticket_id]) : null),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListFeedback::route('/')];
    }
}
