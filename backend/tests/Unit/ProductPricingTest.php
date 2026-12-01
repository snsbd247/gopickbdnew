<?php

namespace Tests\Unit;

use App\Models\Product;
use PHPUnit\Framework\TestCase;

class ProductPricingTest extends TestCase
{
    private function product(float $price, ?float $sale): Product
    {
        return (new Product)->forceFill(['price' => $price, 'sale_price' => $sale]);
    }

    public function test_effective_price_uses_valid_sale_price(): void
    {
        $p = $this->product(1600, 1280);
        $this->assertSame(1280.0, $p->effectivePrice());
        $this->assertTrue($p->isOnSale());
        $this->assertSame(20, $p->discountPercent());
    }

    public function test_sale_price_higher_than_price_is_ignored(): void
    {
        $p = $this->product(1000, 1200);
        $this->assertSame(1000.0, $p->effectivePrice());
        $this->assertSame(0, $p->discountPercent());
    }

    public function test_zero_or_null_sale_price_is_ignored(): void
    {
        $this->assertSame(500.0, $this->product(500, 0)->effectivePrice());
        $this->assertSame(500.0, $this->product(500, null)->effectivePrice());
    }
}
