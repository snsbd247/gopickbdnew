<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MessageTemplateResource\Pages;
use App\Filament\Support\CatalogAccess;
use App\Models\MessageTemplate;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** কাস্টমারকে পাঠানো মেসেজের লেখা (SMS) আর WhatsApp টেমপ্লেটের নাম/প্যারামিটার */
class MessageTemplateResource extends Resource
{
    use CatalogAccess;

    protected static ?string $model = MessageTemplate::class;
    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-bottom-center-text';
    protected static ?string $navigationGroup = 'Settings';
    protected static ?string $navigationLabel = 'Message templates';
    protected static ?int $navigationSort = 4;

    /** English only (v1.39.0): old Bangla templates are not used or shown */
    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->where('locale', 'en');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        $varsFor = fn (?MessageTemplate $r) => implode(' ', array_map(fn ($v) => '{'.$v.'}', match ($r?->key) {
            'otp' => MessageTemplate::OTP_VARIABLES,
            'abandoned_cart' => MessageTemplate::CART_VARIABLES,
            default => MessageTemplate::VARIABLES,
        }));

        return $form->schema([
            Forms\Components\Section::make()->columns(3)->schema([
                Forms\Components\Placeholder::make('event')->content(fn (?MessageTemplate $record) => MessageTemplate::label($record?->key)),
                Forms\Components\Placeholder::make('ch')->label('Channel')->content(fn (?MessageTemplate $record) => strtoupper((string) $record?->channel)),
                Forms\Components\Toggle::make('is_active')->inline(false)
                    ->visible(fn (?MessageTemplate $record) => $record?->key !== 'abandoned_cart'), // স্টাফ নিজে পাঠায় — চালু/বন্ধের কিছু নেই
                Forms\Components\TextInput::make('whatsapp_template_name')->label('Meta template name')->columnSpanFull()
                    ->visible(fn (Get $get, ?MessageTemplate $record) => $record?->channel === 'whatsapp')
                    ->helperText('An approved template with this name must exist in Meta Business Manager'),
                Forms\Components\Textarea::make('body')->required()->rows(3)->columnSpanFull()
                    ->label(fn (?MessageTemplate $record) => $record?->channel === 'whatsapp' ? 'Parameters in order (comma separated)' : 'SMS text')
                    ->helperText(fn (?MessageTemplate $record) => $record?->channel === 'whatsapp'
                        ? 'E.g. name,order_no,total,track_url — filled into the template\'s {{1}}, {{2}}... in this order'
                        : 'Variables: '.$varsFor($record).'. One SMS is 160 characters — keep it short.'
                            .($record?->key === 'otp' ? ' {code} is required. Some SMS companies add the shop name at the start themselves — then remove {site}.' : '')
                            .($record?->key === 'abandoned_cart' ? ' Sent only when staff press Send SMS on Abandoned carts (the text can be changed there too). {link} is a short link to the product or landing page; a name in Bangla becomes "Customer" so the SMS stays English.' : ''))
                    ->rule(fn (?MessageTemplate $record) => function (string $attribute, $value, \Closure $fail) use ($record) {
                        if ($record?->key === 'otp' && ! str_contains((string) $value, '{code}')) {
                            $fail('OTP text must contain {code}.');
                        }
                    }),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('key')
            ->columns([
                Tables\Columns\TextColumn::make('key')->label('Event')->formatStateUsing(fn ($state) => MessageTemplate::label($state)),
                Tables\Columns\TextColumn::make('channel')->badge()->color(fn ($state) => $state === 'whatsapp' ? 'success' : 'info'),
                Tables\Columns\TextColumn::make('body')->limit(70)->wrap(),
                Tables\Columns\ToggleColumn::make('is_active')->disabled(fn (MessageTemplate $record) => $record->key === 'abandoned_cart' || ! \App\Support\Permissions::canEditInline(MessageTemplate::class)),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('channel')->options(['sms' => 'SMS', 'whatsapp' => 'WhatsApp']),
            ])
            ->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMessageTemplates::route('/'),
            'edit' => Pages\EditMessageTemplate::route('/{record}/edit'),
        ];
    }

    /** সেটিংস-ধরনের: Shareholder (শুধু দেখা) দেখবে না — plan.md §১৪.ঙ-খ */
    protected static function managersOnly(): bool
    {
        return true;
    }
}
