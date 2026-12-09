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

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        $varsFor = fn (?MessageTemplate $r) => implode(' ', array_map(fn ($v) => '{'.$v.'}', $r?->key === 'otp' ? MessageTemplate::OTP_VARIABLES : MessageTemplate::VARIABLES));

        return $form->schema([
            Forms\Components\Section::make()->columns(3)->schema([
                Forms\Components\Placeholder::make('event')->content(fn (?MessageTemplate $record) => MessageTemplate::label($record?->key)),
                Forms\Components\Placeholder::make('ch')->label('Channel / language')->content(fn (?MessageTemplate $record) => strtoupper((string) $record?->channel).' · '.$record?->locale),
                Forms\Components\Toggle::make('is_active')->inline(false),
                Forms\Components\TextInput::make('whatsapp_template_name')->label('Meta template name')->columnSpanFull()
                    ->visible(fn (Get $get, ?MessageTemplate $record) => $record?->channel === 'whatsapp')
                    ->helperText('Meta Business Manager-এ এই নামে অনুমোদিত টেমপ্লেট থাকতে হবে'),
                Forms\Components\Textarea::make('body')->required()->rows(3)->columnSpanFull()
                    ->label(fn (?MessageTemplate $record) => $record?->channel === 'whatsapp' ? 'Parameters in order (comma separated)' : 'SMS text')
                    ->helperText(fn (?MessageTemplate $record) => $record?->channel === 'whatsapp'
                        ? 'যেমন: name,order_no,total,track_url — টেমপ্লেটের {{1}}, {{2}}... এই ক্রমে বসবে'
                        : 'ভেরিয়েবল: '.$varsFor($record).'। বাংলা SMS ৭০ অক্ষরে এক SMS — ছোট রাখুন।'
                            .($record?->key === 'otp' ? ' {code} অবশ্যই থাকতে হবে। কিছু SMS কোম্পানি নিজেই শুরুতে দোকানের নাম বসায় — তাহলে {site} বাদ দিন।' : ''))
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
                Tables\Columns\TextColumn::make('locale')->badge()->color('gray'),
                Tables\Columns\TextColumn::make('body')->limit(70)->wrap(),
                Tables\Columns\ToggleColumn::make('is_active'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('channel')->options(['sms' => 'SMS', 'whatsapp' => 'WhatsApp']),
                Tables\Filters\SelectFilter::make('locale')->options(['bn' => 'বাংলা', 'en' => 'English']),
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
