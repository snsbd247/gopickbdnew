<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SmsCampaignResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\CustomerGroup;
use App\Models\MemberTier;
use App\Models\SmsCampaign;
use App\Services\Campaigns\Campaigns;
use App\Services\Membership\Membership;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/** SMS ক্যাম্পেইন (মডিউল sms_campaigns) */
class SmsCampaignResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'sms_campaigns';

    protected static ?string $model = SmsCampaign::class;
    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';
    protected static ?string $modelLabel = 'SMS campaign';
    protected static ?string $slug = 'sms-campaigns';
    protected static ?string $recordTitleAttribute = 'name';
    protected static bool $shouldRegisterNavigation = false;

    public static function canEdit($record): bool
    {
        return $record->status === SmsCampaign::DRAFT && Permissions::can('sms_campaigns', 'edit');
    }

    public static function canDelete($record): bool
    {
        return $record->status !== SmsCampaign::SENDING && Permissions::can('sms_campaigns', 'delete');
    }

    public static function form(Form $form): Form
    {
        $days = ['' => 'Any time', 7 => '7 days', 15 => '15 days', 30 => '1 month', 60 => '2 months', 90 => '3 months', 180 => '6 months', 365 => '1 year'];

        return $form->columns(['default' => 1, 'lg' => 3])->schema([
            Forms\Components\Group::make([
                Forms\Components\Section::make('Message')->schema([
                    Forms\Components\TextInput::make('name')->label('Campaign name')->required()->maxLength(120)->placeholder('Eid offer')->helperText('Only you see this.'),
                    Forms\Components\Textarea::make('message')->label('SMS')->required()->rows(4)->maxLength(600)->live(debounce: 700)->default('Dear {name}, ')
                        ->helperText('{name} customer\'s name · {shop} shop name · {phone} shop phone · {stop} a link where the customer can stop offer SMS. English is 160 letters in one SMS, Bangla only 70.'),
                ]),
                Forms\Components\Section::make('Who gets it')->description('Leave a box empty to not use it. Blocked customers, those who stopped SMS and wrong numbers are always left out.')->columns(2)->statePath('filters')->schema([
                    Forms\Components\Select::make('bought_within')->label('Bought in the last')->options(array_slice($days, 1, null, true))->placeholder('Any time')->live(),
                    Forms\Components\Select::make('not_bought_for')->label('Has not bought for')->options(array_slice($days, 1, null, true))->placeholder('Not used')->live()->helperText('Old customers who do not come now.'),
                    Forms\Components\TextInput::make('min_spent')->label('Bought at least (in all)')->numeric()->minValue(0)->prefix('৳')->live(debounce: 700),
                    Forms\Components\TextInput::make('max_spent')->label('Bought at most (in all)')->numeric()->minValue(0)->prefix('৳')->live(debounce: 700),
                    Forms\Components\TextInput::make('min_orders')->label('Orders at least')->integer()->minValue(0)->live(debounce: 700),
                    Forms\Components\TextInput::make('area')->label('Area')->maxLength(80)->placeholder('Mirpur')->live(debounce: 700)->helperText('A word in the customer\'s address.'),
                    Forms\Components\Select::make('group_id')->label('Customer group')->options(fn () => CustomerGroup::orderBy('name')->pluck('name', 'id'))->placeholder('All')->live(),
                    Forms\Components\Select::make('tier_id')->label('Member tier')->options(fn () => MemberTier::orderBy('min_spent')->pluck('name', 'id'))->placeholder('All')->live()->visible(fn () => Membership::on()),
                ]),
            ])->columnSpan(['lg' => 2]),
            Forms\Components\Section::make('How many, how much')->columnSpan(['lg' => 1])->schema([
                Forms\Components\Placeholder::make('estimate')->hiddenLabel()->content(fn (Get $get) => self::estimateBox((string) $get('message'), (array) $get('filters'))),
            ]),
        ]);
    }

    public static function estimateBox(string $message, array $filters): HtmlString
    {
        $e = app(Campaigns::class)->estimate($message, $filters);

        return new HtmlString(view('filament.campaigns.estimate', ['e' => $e, 'price' => app(Campaigns::class)->price()])->render());
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->recordUrl(fn (SmsCampaign $r) => static::getUrl('view', ['record' => $r]))->columns([
            Tables\Columns\TextColumn::make('name')->weight('bold')->limit(32)->description(fn (SmsCampaign $r) => mb_strimwidth($r->message, 0, 34, '…')),
            Tables\Columns\TextColumn::make('people')->label('People')->alignEnd()->formatStateUsing(fn ($state, SmsCampaign $record) => $record->status === SmsCampaign::DRAFT ? '—' : number_format($state)),
            Tables\Columns\TextColumn::make('sent_count')->label('Sent')->alignEnd()->counts(['list as sent_count' => fn ($q) => $q->where('status', 'sent')])->formatStateUsing(fn ($state) => number_format((int) $state)),
            Tables\Columns\TextColumn::make('send_at')->label('Date')->placeholder('—')->dateTime('M j, g:i A')->sortable(),
            Tables\Columns\TextColumn::make('status')->html()->formatStateUsing(fn (SmsCampaign $record) => Ui::pill(...$record->state())),
        ])->actions([
            Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')->url(fn (SmsCampaign $r) => static::getUrl('view', ['record' => $r])),
            Tables\Actions\EditAction::make()->iconButton(),
            Tables\Actions\DeleteAction::make()->iconButton(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSmsCampaigns::route('/'), 'create' => Pages\CreateSmsCampaign::route('/create'), 'edit' => Pages\EditSmsCampaign::route('/{record}/edit'), 'view' => Pages\ViewSmsCampaign::route('/{record}')];
    }
}
