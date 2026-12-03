<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use App\Services\Catalog\ProductCsv;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;

/** Products তালিকা — মালিকের স্যাম্পল (design/Products List.png, UI.md §৩.ঘ) */
class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;
    protected static string $view = 'filament.resources.product-resource.pages.list-products';

    public const STATUS_OPTIONS = ['active' => 'Active', 'draft' => 'Draft', 'archived' => 'Archived', 'featured' => 'Featured', 'deleted' => 'Deleted'];
    public const STOCK_OPTIONS = ['in' => 'In stock', 'low' => 'Low stock', 'out' => 'Out of stock'];
    public const SORT_OPTIONS = ['latest' => 'Latest', 'oldest' => 'Oldest', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'name' => 'Name A–Z', 'stock_asc' => 'Stock: low to high'];

    #[Url]
    public ?string $category = null;
    #[Url]
    public ?string $pstatus = null;
    #[Url]
    public ?string $stock = null;
    #[Url]
    public string $sort = 'latest';
    #[Url]
    public ?string $brand = null;
    #[Url(as: 'q')]
    public ?string $search = null;
    #[Url]
    public string $display = 'list';

    public function getHeading(): string
    {
        return '';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['category', 'pstatus', 'stock', 'sort'], true)) {
            $this->resetPage();
        }
    }

    public function applyFilters(): void
    {
        $this->resetPage();
    }

    public function setCard(?string $status, ?string $stock): void
    {
        $this->pstatus = $status;
        $this->stock = $stock;
        $this->resetPage();
    }

    public function setLayout(string $layout): void
    {
        $this->display = $layout === 'grid' ? 'grid' : 'list';
    }

    public function table(Table $table): Table
    {
        $table = ProductResource::table($table)
            ->modifyQueryUsing(fn (Builder $query) => $this->applyBar(ProductResource::baseQuery($query)));

        if ($this->display === 'grid') {
            $table->columns([
                Tables\Columns\Layout\Stack::make([
                    Tables\Columns\TextColumn::make('card')->html()->state(fn (Product $r) => new HtmlString(
                        '<span class="nr-pcard"><img src="'.e($r->mainImage ? Storage::disk('public')->url($r->mainImage->path) : asset('images/logo-round.png')).'" alt="" loading="lazy">'
                        .'<b class="nr-bn">'.e($r->getTranslation('name', 'bn', false) ?: $r->name).'</b>'
                        .'<small>'.e($r->sku ?: '—').' · '.ProductResource::categoryPill($r).'</small>'
                        .'<span class="nr-pcard-row">'.ProductResource::priceHtml($r).'<span>'.ProductResource::stockPill((float) $r->total_stock, $r->unitLabel()).' '.ProductResource::statusPill($r, (float) $r->total_stock).'</span></span></span>')),
                ]),
            ])->contentGrid(['md' => 2, 'xl' => 4]);
        }

        return $table;
    }

    public function applyBar(Builder $q): Builder
    {
        $stock = ProductResource::stockSql();
        if ($this->category && ($cat = Category::find($this->category))) {
            $q->whereIn('products.category_id', $cat->selfAndChildIds());
        }
        $q->when($this->brand, fn ($q, $b) => $q->where('products.brand_id', $b));
        match ($this->pstatus) {
            'active', 'draft', 'archived' => $q->where('products.status', $this->pstatus),
            'featured' => $q->where('products.is_featured', true),
            'deleted' => $q->onlyTrashed(),
            default => $q->whereNull('products.deleted_at'),
        };
        match ($this->stock) {
            'in' => $q->whereRaw($stock.' > ?', [ProductResource::LOW_STOCK]),
            'low' => $q->whereRaw($stock.' between 1 and ?', [ProductResource::LOW_STOCK]),
            'out' => $q->whereRaw($stock.' <= 0'),
            default => null,
        };
        if ($term = trim((string) $this->search)) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $q->where(fn ($w) => $w->where('products.name->en', 'like', $like)->orWhere('products.name->bn', 'like', $like)->orWhere('products.sku', 'like', $like));
        }
        // টেবিলের কলাম-সর্ট না থাকলে Sort By অনুযায়ী
        if (! $this->getTableSortColumn()) {
            $q->reorder();
            match ($this->sort) {
                'oldest' => $q->orderBy('products.created_at'),
                'price_asc' => $q->orderByRaw('coalesce(products.sale_price, products.price) asc'),
                'price_desc' => $q->orderByRaw('coalesce(products.sale_price, products.price) desc'),
                'name' => $q->orderBy('products.name->en'),
                'stock_asc' => $q->orderByRaw($stock.' asc'),
                default => $q->orderByDesc('products.created_at'),
            };
        }

        return $q;
    }

    public function getDefaultTableSortColumn(): ?string
    {
        return null; // Sort By সিলেক্ট নিয়ন্ত্রণ করে
    }

    /** কার্ডের সংখ্যা */
    public function counts(): array
    {
        $stock = ProductResource::stockSql();
        $active = fn () => Product::query()->where('status', Product::STATUS_ACTIVE);

        return [
            'total' => Product::count(),
            'active' => $active()->count(),
            'low' => $active()->whereRaw($stock.' between 1 and ?', [ProductResource::LOW_STOCK])->count(),
            'out' => $active()->whereRaw($stock.' <= 0')->count(),
            'featured' => Product::where('is_featured', true)->count(),
            'draft' => Product::where('status', Product::STATUS_DRAFT)->count(),
        ];
    }

    public function categoryOptions(): array
    {
        return Category::with('children')->whereNull('parent_id')->orderBy('sort')->get()
            ->flatMap(fn (Category $c) => [$c->id => $c->name] + $c->children->mapWithKeys(fn ($ch) => [$ch->id => '— '.$ch->name])->all())
            ->all();
    }

    public function exportCsvAction(): Actions\Action
    {
        return Actions\Action::make('exportCsv')
            ->action(fn () => app(ProductCsv::class)->download($this->getFilteredTableQuery(), 'products-'.now()->format('Ymd-His').'.csv'));
    }

    public function importCsvAction(): Actions\Action
    {
        return Actions\Action::make('importCsv')->modalHeading('Import products (CSV)')
            ->modalDescription(new HtmlString('কলাম: <code>'.e(implode(', ', ProductCsv::COLUMNS)).'</code>। SKU মিললে আপডেট, না মিললে নতুন প্রোডাক্ট। সঠিক ফরম্যাট পেতে আগে একবার Export করে নিন। ছবি আর ভ্যারিয়েন্ট পরে অ্যাডমিন থেকে।'))
            ->modalSubmitActionLabel('Import')
            ->form([
                Forms\Components\FileUpload::make('file')->label('CSV file')->required()->disk('local')->directory('imports')
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/csv'])->maxSize(5120)
                    ->saveUploadedFileUsing(fn ($file) => $file->storeAs('imports', 'products-'.now()->format('YmdHis').'.csv', 'local')),
            ])
            ->action(function (array $data) {
                $path = Storage::disk('local')->path($data['file']);
                $r = app(ProductCsv::class)->import($path);
                Storage::disk('local')->delete($data['file']);
                $errs = collect($r['errors'])->take(8)->map(fn ($m, $line) => $line ? "Row {$line}: {$m}" : $m)->implode("\n");
                Notification::make()
                    ->title("{$r['created']} created, {$r['updated']} updated".($r['errors'] ? ', '.count($r['errors']).' skipped' : ''))
                    ->body($errs ?: null)
                    ->{$r['errors'] ? 'warning' : 'success'}()->persistent()->send();
                $this->resetPage();
            });
    }
}
