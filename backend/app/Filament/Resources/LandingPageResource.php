<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LandingPageResource\Pages;
use App\Filament\Support\CatalogAccess;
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
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Support\Str;

/**
 * ল্যান্ডিং পেজ বিল্ডার — প্রোডাক্ট ডিটেইল পেজ থেকে সম্পূর্ণ আলাদা সিস্টেম।
 * পেজের লেখা পেজের নিজের ভাষায় (locale) লেখা হয়, তাই এখানে EN/BN পাশাপাশি নয়।
 */
class LandingPageResource extends Resource
{
    use CatalogAccess;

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
                            ->prefix('/lp/')->helperText('অ্যাডের লিংক: nokshirong.com/lp/{slug}'),
                        Forms\Components\Select::make('product_id')->label('Product')->required()
                            ->relationship('product', 'slug', fn (EloquentBuilder $query) => $query->where('status', Product::STATUS_ACTIVE))
                            ->getOptionLabelFromRecordUsing(fn (Product $record) => $record->name.' — ৳'.number_format($record->effectivePrice()))
                            ->searchable()->preload(),
                    ]),
                    Forms\Components\Grid::make(4)->schema([
                        Forms\Components\Select::make('status')->required()->options([LandingPage::DRAFT => 'Draft', LandingPage::PUBLISHED => 'Published'])->default(LandingPage::DRAFT),
                        Forms\Components\Select::make('locale')->label('Page language')->required()->options(['bn' => 'বাংলা', 'en' => 'English'])->default('bn'),
                        Forms\Components\TextInput::make('pixel_id')->label('Facebook Pixel ID')->maxLength(32)->helperText('খালি = সাইটের মূল পিক্সেল'),
                        Forms\Components\DateTimePicker::make('countdown_ends_at')->label('Offer ends at')->helperText('উপরের কাউন্টডাউন বার'),
                    ]),
                    Forms\Components\Fieldset::make('Theme')->schema([
                        Forms\Components\ColorPicker::make('theme.primary')->label('Main color')->default('#8F2252'),
                        Forms\Components\ColorPicker::make('theme.accent')->label('Accent color')->default('#C50F52'),
                    ]),
                ]),

                Forms\Components\Tabs\Tab::make('Offer & packages')->icon('heroicon-o-tag')->schema([
                    Forms\Components\Grid::make(3)->schema([
                        Forms\Components\TextInput::make('offer_price')->label('Offer price (per piece)')->numeric()->minValue(1)->prefix('৳')
                            ->helperText('প্যাকেজ না থাকলে এই দাম। খালি = প্রোডাক্টের দাম।'),
                        Forms\Components\Toggle::make('free_delivery')->label('Free delivery on this page')->inline(false),
                        Forms\Components\Toggle::make('require_advance')->label('Delivery charge advance (bKash)')->inline(false)
                            ->helperText('ফেজ ৫-এ বিকাশ চালু হলে কার্যকর'),
                    ]),
                    Forms\Components\Repeater::make('packages')->label('Packages (e.g. "1 piece" / "2 pieces combo")')
                        ->helperText('প্যাকেজ থাকলে কাস্টমার এর থেকে বাছাই করবে, আর প্যাকেজের দামই চূড়ান্ত।')
                        ->columns(5)->defaultItems(0)->reorderable()->addActionLabel('Add package')
                        ->schema([
                            Forms\Components\TextInput::make('label')->required()->maxLength(60)->columnSpan(2)->placeholder('২টি কাঁথা (কম্বো)'),
                            Forms\Components\TextInput::make('qty')->required()->numeric()->minValue(1)->maxValue(10)->default(1),
                            Forms\Components\TextInput::make('price')->label('Total price')->required()->numeric()->minValue(1)->prefix('৳'),
                            Forms\Components\Toggle::make('free_delivery')->inline(false),
                            Forms\Components\TextInput::make('note')->maxLength(80)->columnSpanFull()->placeholder('ফ্রি ডেলিভারি / সবচেয়ে জনপ্রিয়'),
                        ]),
                ]),

                Forms\Components\Tabs\Tab::make('Page sections')->icon('heroicon-o-squares-plus')->schema([
                    self::sectionsBuilder(),
                ]),

                Forms\Components\Tabs\Tab::make('SEO & sharing')->icon('heroicon-o-share')->schema([
                    Forms\Components\TextInput::make('seo_title')->maxLength(255)->helperText('Facebook-এ শেয়ার করলে শিরোনাম'),
                    Forms\Components\Textarea::make('seo_description')->rows(2)->maxLength(500),
                    Forms\Components\FileUpload::make('og_image')->label('Share image (1200×630)')->image()->directory('landing/og'),
                ]),
            ]),
        ]);
    }

    private static function sectionsBuilder(): Builder
    {
        $img = fn (string $name, string $label = 'Image') => Forms\Components\FileUpload::make($name)->label($label)->image()
            ->directory('landing')->imageEditor()->maxSize(4096);

        return Builder::make('sections')->hiddenLabel()->collapsible()->cloneable()->reorderableWithDragAndDrop()
            ->addActionLabel('Add section')->blockNumbers(false)
            ->blocks([
                Block::make('hero')->label('Hero (top banner)')->icon('heroicon-o-sparkles')->schema([
                    Forms\Components\TextInput::make('badge')->placeholder('সীমিত সময়ের অফার'),
                    Forms\Components\TextInput::make('kicker')->placeholder('হাতের সেলাইয়ে'),
                    Forms\Components\TextInput::make('heading')->required(),
                    Forms\Components\Textarea::make('subheading')->rows(2),
                    $img('image'),
                    Forms\Components\TextInput::make('video_url')->url()->label('or YouTube / Facebook video URL'),
                    Forms\Components\TextInput::make('button_text')->default('অর্ডার করতে চাই'),
                ]),
                Block::make('gallery')->label('Image gallery')->icon('heroicon-o-photo')->schema([
                    Forms\Components\TextInput::make('title'),
                    Forms\Components\FileUpload::make('images')->image()->multiple()->reorderable()->maxFiles(12)->directory('landing')->maxSize(4096),
                ]),
                Block::make('video')->label('Video')->icon('heroicon-o-play-circle')->schema([
                    Forms\Components\TextInput::make('title'),
                    Forms\Components\TextInput::make('url')->required()->url()->helperText('YouTube বা Facebook ভিডিওর লিংক'),
                ]),
                Block::make('features')->label('Features / benefits')->icon('heroicon-o-check-badge')->schema([
                    Forms\Components\TextInput::make('title')->placeholder('কেন আমাদের কাঁথা?'),
                    Forms\Components\Repeater::make('items')->simple(Forms\Components\TextInput::make('text')->required())->defaultItems(3),
                ]),
                Block::make('reviews')->label('Customer reviews (screenshots)')->icon('heroicon-o-chat-bubble-left-right')->schema([
                    Forms\Components\TextInput::make('title')->placeholder('কাস্টমারদের মতামত'),
                    Forms\Components\FileUpload::make('images')->image()->multiple()->reorderable()->maxFiles(12)->directory('landing')->maxSize(4096),
                ]),
                Block::make('countdown')->label('Countdown timer')->icon('heroicon-o-clock')->schema([
                    Forms\Components\TextInput::make('title')->placeholder('অফার শেষ হতে বাকি'),
                    Forms\Components\DateTimePicker::make('ends_at')->required(),
                ]),
                Block::make('faq')->label('FAQ')->icon('heroicon-o-question-mark-circle')->schema([
                    Forms\Components\TextInput::make('title')->placeholder('সাধারণ প্রশ্ন'),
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
                    Forms\Components\TextInput::make('title')->placeholder('অর্ডার করতে নিচের ফর্মটি পূরণ করুন'),
                    Forms\Components\TextInput::make('button_text')->placeholder('অর্ডার কনফার্ম করুন'),
                ])->maxItems(1),
                Block::make('cta')->label('Call to action')->icon('heroicon-o-cursor-arrow-rays')->schema([
                    Forms\Components\TextInput::make('text')->required(),
                    Forms\Components\TextInput::make('button_text')->default('এখনই অর্ডার করুন'),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (EloquentBuilder $query) => $query
                ->with('product')
                ->withSum('visits as visits_total', 'visits')
                ->withCount(['orders as orders_total' => fn ($q) => $q->where('status', '!=', Order::CANCELLED)]))
            ->columns([
                Tables\Columns\TextColumn::make('title')->searchable()->weight('bold')
                    ->description(fn (LandingPage $r) => '/lp/'.$r->slug),
                Tables\Columns\TextColumn::make('product.name')->label('Product')->limit(30),
                Tables\Columns\TextColumn::make('locale')->badge()->color('gray'),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn ($state) => $state === 'published' ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('visits_total')->label('Visits')->numeric()->default(0)->alignCenter(),
                Tables\Columns\TextColumn::make('orders_total')->label('Orders')->alignCenter(),
                Tables\Columns\TextColumn::make('conversion')->label('Conversion')->alignCenter()
                    ->state(fn (LandingPage $r) => $r->visits_total ? round($r->orders_total / $r->visits_total * 100, 1).'%' : '—'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published']),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->label(fn (LandingPage $r) => $r->status === 'published' ? 'Open' : 'Preview')
                    ->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (LandingPage $r) => url('/lp/'.$r->slug).($r->status === 'published' ? '' : '?preview='.$r->previewToken()))
                    ->openUrlInNewTab(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('duplicate')->icon('heroicon-o-document-duplicate')->color('gray')
                    ->requiresConfirmation()
                    ->action(function (LandingPage $r) {
                        $copy = $r->replicate(['published_at']);
                        $copy->title = $r->title.' (copy)';
                        $copy->slug = $r->slug.'-copy-'.Str::lower(Str::random(4));
                        $copy->status = LandingPage::DRAFT;
                        $copy->save();
                        Notification::make()->title('Copied as draft: /lp/'.$copy->slug)->success()->send();
                    }),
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
