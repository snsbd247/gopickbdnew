<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ProductResource;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Product;
use App\Models\Vendor;
use App\Services\Marketplace\VendorService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * ভেন্ডরের প্রোডাক্ট অনুমোদন (ফেজ ১৫)। ভেন্ডর নতুন প্রোডাক্ট দিলে বা বদলালে "Waiting" — অনুমোদনের পরই সাইটে।
 * পুরো প্রোডাক্ট দেখতে/ঠিক করতে সাধারণ Products এডিট পেজ।
 */
class ProductApprovals extends Page implements HasTable
{
    use InteractsWithTable, ModuleAccess, NrListPage {
        NrListPage::table insteadof InteractsWithTable;
    }

    public const MODULE = 'multivendor';

    protected static ?string $navigationIcon = 'heroicon-o-check-badge';
    protected static ?string $title = 'Vendor products';
    protected static ?string $slug = 'marketplace/products';
    protected static bool $shouldRegisterNavigation = false;

    public function mount(): void
    {
        $this->card ??= 'pending';
    }

    public function nrMeta(): array
    {
        return ['title' => 'Vendor products', 'subtitle' => 'Check vendor products before they go on the website — approve or send back with a reason', 'icon' => 'heroicon-o-check-badge', 'unit' => 'products', 'search' => 'Search product name or SKU...'];
    }

    public function nrButtons(): array
    {
        return [['label' => 'Vendors', 'icon' => 'heroicon-o-building-storefront', 'url' => \App\Filament\Resources\VendorResource::getUrl()]];
    }

    public function nrCards(): array
    {
        $v = fn () => Product::whereNotNull('vendor_id');

        return [
            ['Waiting approval', $v()->where('approval_status', 'pending')->count(), 'amber', 'heroicon-o-clock', 'pending'],
            ['Approved', $v()->where('approval_status', 'approved')->count(), 'green', 'heroicon-o-check-badge', 'approved'],
            ['Sent back', $v()->where('approval_status', 'rejected')->count(), 'red', 'heroicon-o-x-circle', 'rejected'],
            ['All vendor products', $v()->count(), 'pink', 'heroicon-o-cube', 'all'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return in_array($card, ['pending', 'approved', 'rejected'], true) ? $q->where('approval_status', $card) : $q;
    }

    public function nrFilters(): array
    {
        return ['vendor' => ['All vendors', Vendor::orderBy('shop_name')->pluck('shop_name', 'id')->all()]];
    }

    public function nrApply(Builder $q): Builder
    {
        return ($v = $this->fv('vendor')) ? $q->where('vendor_id', $v) : $q;
    }

    public function nrSearchColumns(): array
    {
        return ['name->en', 'name->bn', 'sku'];
    }

    public function nrBaseTable(Table $table): Table
    {
        return $table
            ->query(Product::query()->whereNotNull('vendor_id')->with(['vendor', 'mainImage', 'category']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Product')->html()
                    ->formatStateUsing(fn ($state, Product $r) => Ui::thumb($r->mainImage?->path, $r->name, $r->category?->name)),
                Tables\Columns\TextColumn::make('vendor.shop_name')->label('Vendor'),
                Tables\Columns\TextColumn::make('price')->alignEnd()->html()->formatStateUsing(fn ($state, Product $r) => ProductResource::priceHtml($r)),
                Tables\Columns\TextColumn::make('stock')->alignCenter()->formatStateUsing(fn ($state, Product $r) => $r->totalStock()),
                Tables\Columns\TextColumn::make('approval_status')->label('Approval')->alignCenter()->html()
                    ->formatStateUsing(fn ($state, Product $r) => Ui::pill(['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Sent back'][$state] ?? $state,
                        ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red'][$state] ?? 'gray')),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->since()->alignCenter(),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')->label('Approve')->button()->icon('heroicon-o-check')
                    ->visible(fn (Product $r) => $r->approval_status !== 'approved')
                    ->action(function (Product $r) {
                        app(VendorService::class)->approveProduct($r);
                        Notification::make()->title('Approved'.($r->status === Product::STATUS_ACTIVE ? ' — now on the website' : ' (product is '.$r->status.')'))->success()->send();
                    }),
                Tables\Actions\Action::make('reject')->iconButton()->icon('heroicon-o-x-mark')->color('danger')->tooltip('Send back')
                    ->visible(fn (Product $r) => $r->approval_status !== 'rejected')
                    ->form([Forms\Components\TextInput::make('note')->label('What to fix (vendor can see)')->required()->maxLength(255)])
                    ->action(function (Product $r, array $data) {
                        try {
                            app(VendorService::class)->rejectProduct($r, $data['note']);
                            Notification::make()->title('Sent back to the vendor')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('edit')->iconButton()->icon('heroicon-o-pencil-square')->color('gray')->tooltip('Open product')
                    ->url(fn (Product $r) => ProductResource::getUrl('edit', ['record' => $r])),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }
}
