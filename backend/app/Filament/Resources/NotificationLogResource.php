<?php

namespace App\Filament\Resources;

use App\Filament\Resources\NotificationLogResource\Pages;
use App\Models\NotificationLog;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** পাঠানো WhatsApp/SMS-এর লগ (শুধু দেখা) */
class NotificationLogResource extends Resource
{
    protected static ?string $model = NotificationLog::class;
    protected static ?string $navigationIcon = 'heroicon-o-inbox-stack';
    protected static ?string $navigationGroup = 'Settings';
    protected static ?string $navigationLabel = 'Message log';
    protected static ?int $navigationSort = 5;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->dateTime('d M, h:i A')->sortable(),
                Tables\Columns\TextColumn::make('order.order_no')->label('Order')->searchable(),
                Tables\Columns\TextColumn::make('phone')->searchable(),
                Tables\Columns\TextColumn::make('channel')->badge()->color(fn ($state) => $state === 'whatsapp' ? 'success' : 'info')
                    ->description(fn (NotificationLog $r) => $r->provider),
                Tables\Columns\TextColumn::make('template_key')->label('Event')->formatStateUsing(fn ($state) => \App\Models\MessageTemplate::label($state)),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                    'delivered', 'read' => 'success', 'sent' => 'info', 'failed' => 'danger', default => 'gray',
                }),
                Tables\Columns\IconColumn::make('fallback_of')->label('Fallback')->boolean()->state(fn (NotificationLog $r) => $r->fallback_of !== null),
                Tables\Columns\TextColumn::make('message')->limit(50)->wrap()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('error')->limit(50)->color('danger')->placeholder('—'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('channel')->options(['whatsapp' => 'WhatsApp', 'sms' => 'SMS']),
                Tables\Filters\SelectFilter::make('status')->options(['sent' => 'Sent', 'delivered' => 'Delivered', 'read' => 'Read', 'failed' => 'Failed']),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListNotificationLogs::route('/')];
    }
}
