<?php

namespace App\Rules;

use App\Models\Product;
use App\Models\ProductVariant;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * একটা বারকোড পুরো দোকানে একবারই — প্রোডাক্ট আর ভ্যারিয়েন্ট দুই টেবিল মিলিয়ে (POS স্ক্যান, plan.md §১৪.ঘ)।
 * $type = 'product' | 'variant', $ignoreId = যে রেকর্ড এডিট হচ্ছে।
 */
class UniqueBarcode implements ValidationRule
{
    public function __construct(private string $type, private ?int $ignoreId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $code = trim((string) $value);
        if ($code === '') {
            return;
        }
        $p = Product::withTrashed()->where('barcode', $code)
            ->when($this->type === 'product' && $this->ignoreId, fn ($q) => $q->whereKeyNot($this->ignoreId))->first();
        $v = ProductVariant::where('barcode', $code)
            ->when($this->type === 'variant' && $this->ignoreId, fn ($q) => $q->whereKeyNot($this->ignoreId))->first();
        if ($p || $v) {
            $fail('This barcode is already used by '.($p ? $p->name : 'a variant of '.$v->product?->name).'.');
        }
    }
}
