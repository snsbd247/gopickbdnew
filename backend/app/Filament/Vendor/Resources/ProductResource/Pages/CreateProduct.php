<?php

namespace App\Filament\Vendor\Resources\ProductResource\Pages;

use App\Filament\Vendor\CurrentVendor;
use App\Filament\Vendor\Resources\ProductResource;
use App\Models\Product;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        abort_unless(CurrentVendor::approved(), 403);
        $name = is_array($data['name'] ?? null) ? ($data['name']['en'] ?? reset($data['name'])) : ($data['name'] ?? 'product');
        $base = Str::limit(Str::slug((string) $name) ?: 'product', 150, '').'-'.CurrentVendor::get()->slug;
        $slug = $base;
        while (Product::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }

        return array_merge($data, [
            'vendor_id' => CurrentVendor::id(), 'slug' => $slug, 'approval_status' => 'pending', 'approval_note' => null,
            'cost_price' => null, 'is_featured' => false, 'commission_type' => null, 'commission_value' => null,
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return ProductResource::getUrl();
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Saved — the shop will check it before it goes on the website';
    }
}
