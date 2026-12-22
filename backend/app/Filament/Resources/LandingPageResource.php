<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LandingPageResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Models\LandingPage;
use App\Models\Order;
use App\Models\Product;
use Filament\Forms;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use App\Filament\Support\Ui;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Support\Str;

/**
 * ল্যান্ডিং পেজ বিল্ডার — প্রোডাক্ট ডিটেইল পেজ থেকে সম্পূর্ণ আলাদা সিস্টেম।
 * পেজের লেখা পেজের নিজের ভাষায় (locale) লেখা হয়, তাই এখানে EN/BN পাশাপাশি নয়।
 */
class LandingPageResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'landing_pages';

    protected static ?string $model = LandingPage::class;
    protected static ?string $navigationIcon = 'heroicon-o-rocket-launch';
    protected static ?string $navigationGroup = 'Content';
    protected static ?string $navigationLabel = 'Landing pages';
    protected static ?int $navigationSort = 0;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Tabs::make()->columnSpanFull()->tabs([
                Forms\Components\Tabs\Tab::make('Basics')->icon('heroicon-o-cog-6-tooth')->schema([
                    Forms\Components\Grid::make(3)->schema([
                        Forms\Components\TextInput::make('title')->label('Internal name')->required()->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (?string $state, Set $set, string $operation) => $operation === 'create' ? $set('slug', Str::slug((string) $state)) : null),
                        Forms\Components\TextInput::make('slug')->required()->alphaDash()->unique(ignoreRecord: true)
                            ->prefix('/lp/')->helperText(fn () => 'Link for ads: '.url('/lp').'/{slug}'),
                        Forms\Components\Select::make('product_id')->label('Product')->required()
                            ->relationship('product', 'slug', fn (EloquentBuilder $query) => $query->where('status', Product::STATUS_ACTIVE))
                            ->getOptionLabelFromRecordUsing(fn (Product $record) => $record->name.' — ৳'.number_format($record->effectivePrice()))
                            ->searchable()->preload(),
                    ]),
                    Forms\Components\Grid::make(3)->schema([
                        Forms\Components\Select::make('status')->required()->options([LandingPage::DRAFT => 'Draft', LandingPage::PUBLISHED => 'Published'])->default(LandingPage::DRAFT),
                        Forms\Components\TextInput::make('pixel_id')->label('Facebook Pixel ID')->maxLength(32)->helperText('Empty = the site\'s main pixel'),
                        Forms\Components\DateTimePicker::make('countdown_ends_at')->label('Offer ends at')->helperText('Countdown bar at the top'),
                    ]),
                    Forms\Components\Fieldset::make('Theme')->schema([
                        Forms\Components\ColorPicker::make('theme.primary')->label('Main color')->default(fn () => \App\Services\Theme\ThemeColors::brand()),
                        Forms\Components\ColorPicker::make('theme.accent')->label('Accent color')->default(fn () => app(\App\Services\Theme\ThemeColors::class)->all()['hero']),
                    ]),
                ]),

                Forms\Components\Tabs\Tab::make('Offer & packages')->icon('heroicon-o-tag')->schema([
                    Forms\Components\Grid::make(3)->schema([
                        Forms\Components\TextInput::make('offer_price')->label('Offer price (per piece)')->numeric()->minValue(1)->prefix('৳')
                            ->helperText('Used when there are no packages. Empty = the product price.'),
                        Forms\Components\Toggle::make('free_delivery')->label('Free delivery on this page')->inline(false),
                        Forms\Components\Toggle::make('require_advance')->label('Delivery charge advance (bKash)')->inline(false)
                            ->helperText('Works when bKash is set up'),
                    ]),
                    Forms\Components\Repeater::make('packages')->label('Packages (e.g. "1 piece" / "2 pieces combo")')
                        ->helperText('With packages, the customer picks one and the package price is final.')
                        ->columns(5)->defaultItems(0)->reorderable()->addActionLabel('Add package')
                        ->schema([
                            Forms\Components\TextInput::make('label')->required()->maxLength(60)->columnSpan(2)->placeholder('2 pieces (combo)'),
                            Forms\Components\TextInput::make('qty')->required()->numeric()->minValue(1)->maxValue(10)->default(1),
                            Forms\Components\TextInput::make('price')->label('Total price')->required()->numeric()->minValue(1)->prefix('৳'),
                            Forms\Components\Toggle::make('free_delivery')->inline(false),
                            Forms\Components\TextInput::make('note')->maxLength(80)->columnSpanFull()->placeholder('Free delivery / Most popular'),
                        ]),
                ]),

                Forms\Components\Tabs\Tab::make('Page sections')->icon('heroicon-o-squares-plus')->schema([
                    self::sectionsBuilder(),
                ]),

                Forms\Components\Tabs\Tab::make('SEO & sharing')->icon('heroicon-o-share')->schema([
                    Forms\Components\TextInput::make('seo_title')->maxLength(255)->helperText('Title when shared on Facebook'),
                    Forms\Components\Textarea::make('seo_description')->rows(2)->maxLength(500),
                    Forms\Components\FileUpload::make('og_image')->label('Share image (1200×630)')->image()->directory('landing/og')->maxSize(4096),
                ]),
            ]),
        ]);
    }

    private static function sectionsBuilder(): Builder
    {
        return Builder::make('sections')->hiddenLabel()->collapsible()->cloneable()->reorderableWithDragAndDrop()
            ->addActionLabel('Add section')->blockNumbers(false)
            ->blocks([
                Block::make('hero')->label('Hero (top banner)')->icon('heroicon-o-sparkles')->schema([
                    Forms\Components\TextInput::make('badge')->placeholder('Limited time offer'),
                    Forms\Components\TextInput::make('kicker')->placeholder('Handmade'),
                    Forms\Components\TextInput::make('heading')->label('Heading (product name)')->required()->helperText('The biggest text — put the product name here.'),
                    Forms\Components\TextInput::make('sub_title')->label('Small title (under the heading)')->placeholder('Product highlights:')
                        ->helperText('Shown centred under the name, a little smaller. Can be left empty.'),
                    Forms\Components\Textarea::make('subheading')->rows(5)->autosize()
                        ->helperText('Lines you separate with Enter show as separate lines on the page.'),
                    Forms\Components\FileUpload::make('images')->label('Photos (slider)')->image()->multiple()->reorderable()->appendFiles()
                        ->maxFiles(10)->directory('landing')->imageEditor()->maxSize(4096)->panelLayout('grid')
                        ->helperText('Several images play as a slideshow. Drag to change the order. Empty = the product\'s own images.'),
                    Forms\Components\FileUpload::make('videos')->label('Videos (upload)')->multiple()->reorderable()->appendFiles()
                        ->acceptedFileTypes(['video/mp4', 'video/webm'])->maxFiles(3)->maxSize(LandingPage::MAX_VIDEO_KB)->directory('landing/videos')->previewable(false)->openable()
                        ->helperText('MP4 or WebM, up to 50 MB each. Videos come after the images in the slideshow and play muted.'),
                    Forms\Components\TextInput::make('video_url')->url()->label('YouTube / Facebook video link (optional)')
                        ->helperText('A link also becomes a slide.'),
                    Forms\Components\TextInput::make('button_text')->default('I want to order'),
                ]),
                Block::make('gallery')->label('Image gallery')->icon('heroicon-o-photo')->schema([
                    Forms\Components\TextInput::make('title'),
                    Forms\Components\FileUpload::make('images')->image()->multiple()->reorderable()->maxFiles(12)->directory('landing')->maxSize(4096),
                ]),
                Block::make('video')->label('Video')->icon('heroicon-o-play-circle')->schema([
                    Forms\Components\TextInput::make('title'),
                    Forms\Components\TextInput::make('url')->required()->url()->helperText('YouTube or Facebook video link'),
                ]),
                Block::make('features')->label('Features / benefits')->icon('heroicon-o-check-badge')->schema([
                    Forms\Components\TextInput::make('title')->placeholder('Why choose us?'),
                    Forms\Components\Repeater::make('items')->simple(Forms\Components\TextInput::make('text')->required())->defaultItems(3),
                ]),
                Block::make('reviews')->label('Customer reviews (screenshots)')->icon('heroicon-o-chat-bubble-left-right')->schema([
                    Forms\Components\TextInput::make('title')->placeholder('What customers say'),
                    Forms\Components\FileUpload::make('images')->image()->multiple()->reorderable()->maxFiles(12)->directory('landing')->maxSize(4096),
                ]),
                Block::make('countdown')->label('Countdown timer')->icon('heroicon-o-clock')->schema([
                    Forms\Components\TextInput::make('title')->placeholder('Offer ends in'),
                    Forms\Components\DateTimePicker::make('ends_at')->required(),
                ]),
                Block::make('faq')->label('FAQ')->icon('heroicon-o-question-mark-circle')->schema([
                    Forms\Components\TextInput::make('title')->placeholder('Frequently asked questions'),
                    Forms\Components\Repeater::make('items')->columns(2)->schema([
                        Forms\Components\TextInput::make('q')->label('Question')->required(),
                        Forms\Components\Textarea::make('a')->label('Answer')->rows(2)->required(),
                    ]),
                ]),
                Block::make('rich_text')->label('Text block')->icon('heroicon-o-document-text')->schema([
                    Forms\Components\RichEditor::make('html')->label('Content')
                        ->toolbarButtons(['bold', 'italic', 'underline', 'bulletList', 'orderedList', 'h2', 'h3', 'link', 'undo', 'redo']),
                ]),
                Block::make('order_form')->label('Order form')->icon('heroicon-o-shopping-cart')->schema([
                    Forms\Components\TextInput::make('title')->placeholder('Fill in the form below to order'),
                    Forms\Components\TextInput::make('button_text')->placeholder('Confirm order'),
                ])->maxItems(1),
                Block::make('cta')->label('Call to action')->icon('heroicon-o-cursor-arrow-rays')->schema([
                    Forms\Components\TextInput::make('text')->required(),
                    Forms\Components\TextInput::make('button_text')->default('Order now'),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (EloquentBuilder $query) => $query
                ->with('product.mainImage')
                ->withSum('visits as visits_total', 'visits')
                ->withCount(['orders as orders_total' => fn ($q) => $q->where('status', '!=', Order::CANCELLED)]))
            ->columns([
                Tables\Columns\TextColumn::make('title')->label('Landing page')->html()
                    ->formatStateUsing(fn ($state, LandingPage $r) => Ui::thumb($r->og_image ?: $r->product?->mainImage?->path, $r->title, '/lp/'.$r->slug)),
                Tables\Columns\TextColumn::make('product_id')->label('Product')->html()->wrap()
                    ->formatStateUsing(fn ($state, LandingPage $r) => Ui::two($r->product?->name, $r->product?->sku)),
                Tables\Columns\TextColumn::make('status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill($state === LandingPage::PUBLISHED ? 'Published' : 'Draft', $state === LandingPage::PUBLISHED ? 'green' : 'gray')),
                Tables\Columns\TextColumn::make('visits_total')->label('Visits')->alignCenter()->sortable()->default(0)
                    ->formatStateUsing(fn ($state) => number_format((int) $state))->extraAttributes(['class' => 'nr-col-amt']),
                Tables\Columns\TextColumn::make('orders_total')->label('Orders')->alignCenter()->sortable()->extraAttributes(['class' => 'nr-col-amt']),
                Tables\Columns\TextColumn::make('conversion')->label('Conversion')->html()
                    ->state(fn (LandingPage $r) => $r->visits_total ? new \Illuminate\Support\HtmlString('<span class="nr-conv">'.round($r->orders_total / $r->visits_total * 100, 1).'%</span>') : '—'),
                Tables\Columns\TextColumn::make('created_at')->label('Created')->date('M j, Y')->sortable()->visibleFrom('2xl'),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')
                    ->tooltip(fn (LandingPage $r) => $r->status === 'published' ? 'Open page' : 'Preview')
                    ->url(fn (LandingPage $r) => url('/lp/'.$r->slug).($r->status === 'published' ? '' : '?preview='.$r->previewToken()))
                    ->openUrlInNewTab(),
                Tables\Actions\EditAction::make()->iconButton()->icon('heroicon-o-pencil')->color('gray')->tooltip('Edit'),
                Tables\Actions\Action::make('duplicate')->iconButton()->icon('heroicon-o-document-duplicate')->color('gray')->tooltip('Duplicate')
                    ->requiresConfirmation()->modalHeading('Duplicate as draft?')
                    ->action(function (LandingPage $r) {
                        $copy = $r->replicate(['published_at', 'visits_total', 'orders_total']);
                        $copy->title = $r->title.' (copy)';
                        $copy->slug = $r->slug.'-copy-'.Str::lower(Str::random(4));
                        $copy->status = LandingPage::DRAFT;
                        $copy->save();
                        Notification::make()->title('Copied as draft: /lp/'.$copy->slug)->success()->send();
                    }),
                Tables\Actions\DeleteAction::make()->iconButton()->icon('heroicon-o-trash')->color('danger')->tooltip('Delete')
                    ->modalDescription('The page will no longer open. Earlier orders stay.'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns)
            ->bulkActions([
                Tables\Actions\BulkAction::make('unpublish')->label('Move to draft')->icon('heroicon-o-eye-slash')
                    ->action(fn ($records) => LandingPage::whereKey($records->modelKeys())->update(['status' => LandingPage::DRAFT]))->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLandingPages::route('/'),
            'create' => Pages\CreateLandingPage::route('/create'),
            'edit' => Pages\EditLandingPage::route('/{record}/edit'),
        ];
    }
}
