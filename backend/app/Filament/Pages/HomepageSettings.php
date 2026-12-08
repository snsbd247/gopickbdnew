<?php

namespace App\Filament\Pages;

use App\Filament\Resources\CategoryResource;
use App\Filament\Resources\ProductResource;
use App\Models\Category;
use App\Services\Catalog\HomeSections;
use App\Services\Settings\SettingsRepository;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\HtmlString;

/** Settings → Homepage: কোন ক্যাটাগরির সেকশন হোমপেজে কোন ক্রমে দেখাবে (মালিকের নির্দেশ, UI.md §২.ক) */
class HomepageSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-home-modern';
    protected static ?string $title = 'Homepage';
    protected static ?string $slug = 'homepage';
    protected static string $view = 'filament.pages.general-settings';
    protected static bool $shouldRegisterNavigation = false; // Settings হাব থেকে

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return \App\Support\Permissions::canOpen(static::class);
    }

    public function mount(HomeSections $sections): void
    {
        $settings = app(SettingsRepository::class);
        $this->form->fill([
            'show_popular_categories' => (bool) $settings->get('homepage.show_popular_categories', true),
            'show_popular_products' => (bool) $settings->get('homepage.show_popular_products', true),
            'sections' => $sections->config(),
        ]);
    }

    public function form(Form $form): Form
    {
        $options = Category::with('parent')->orderByRaw('coalesce(parent_id, id)')->orderByRaw('parent_id is not null')->orderBy('sort')->get()
            ->mapWithKeys(fn (Category $c) => [$c->id => ($c->parent ? '— '.$c->parent->name.' › ' : '').$c->name.($c->is_active ? '' : ' (hidden)')]);

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Show on homepage')->columns(2)->schema([
                Forms\Components\Toggle::make('show_popular_categories')->label('Our Popular Categories')
                    ->helperText('Category tiles under the banner.'),
                Forms\Components\Toggle::make('show_popular_products')->label('Popular Products')
                    ->helperText('Featured products with category tabs.'),
            ]),
            Forms\Components\Section::make('How the homepage is built')
                ->description(new HtmlString(
                    '১. <b>Popular Categories</b> — এক লাইনে ৭টা, মোট ১৪টা: <a class="text-primary-600 underline" href="'.e(CategoryResource::getUrl()).'">Categories</a> পেজে "Home" টগল চালু করুন, "Order" দিয়ে ক্রম।<br>'
                    .'২. <b>Popular Products</b> — এক লাইনে ৫টা, মোট ১০টা: <a class="text-primary-600 underline" href="'.e(ProductResource::getUrl()).'">Products</a> পেজে "Featured" টগল।<br>'
                    .'৩. <b>ক্যাটাগরি সেকশন</b> — নিচে বাছাই করুন; প্রতিটায় ১০টা প্রোডাক্ট (আগে Featured, তারপর নতুন), মোবাইলে ৬টা। সাব-ক্যাটাগরির প্রোডাক্টও আসে।'
                ))
                ->schema([
                    Forms\Components\Repeater::make('sections')->label('Category sections (drag to reorder)')
                        ->reorderableWithDragAndDrop()->collapsible()->columns(4)->addActionLabel('Add category section')
                        ->itemLabel(fn (array $state) => isset($state['category_id']) ? ($options[$state['category_id']] ?? null) : null)
                        ->schema([
                            Forms\Components\Select::make('category_id')->label('Category')->options($options)->searchable()->required()
                                ->distinct()->columnSpan(2),
                            Forms\Components\TextInput::make('title_en')->label('Title (English)')->placeholder('Category name')->maxLength(80),
                            Forms\Components\TextInput::make('title_bn')->label('শিরোনাম (বাংলা)')->placeholder('ক্যাটাগরির নাম')->maxLength(80),
                            Forms\Components\Toggle::make('enabled')->label('Show on homepage')->default(true),
                        ]),
                ]),
        ]);
    }

    public function save(HomeSections $sections): void
    {
        $state = $this->form->getState();
        $settings = app(SettingsRepository::class);
        $settings->set('homepage.show_popular_categories', ! empty($state['show_popular_categories']) ? '1' : '0');
        $settings->set('homepage.show_popular_products', ! empty($state['show_popular_products']) ? '1' : '0');
        $sections->save($state['sections'] ?? []);
        Notification::make()->title('Homepage saved')->success()->send();
    }
}
