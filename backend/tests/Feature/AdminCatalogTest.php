<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $admin->assignRole(User::ROLE_MANAGER);
        $this->actingAs($admin);
    }

    public function test_manager_creates_bilingual_product(): void
    {
        $cat = Category::factory()->create();

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => ['en' => 'Silk Saree', 'bn' => 'সিল্ক শাড়ি'],
                'slug' => 'silk-saree',
                'category_id' => $cat->id,
                'status' => Product::STATUS_ACTIVE,
                'price' => 5000,
                'sale_price' => 4500,
                'stock' => 3,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $p = Product::where('slug', 'silk-saree')->firstOrFail();
        $this->assertSame('Silk Saree', $p->getTranslation('name', 'en'));
        $this->assertSame('সিল্ক শাড়ি', $p->getTranslation('name', 'bn'));
        $this->assertSame(4500.0, $p->effectivePrice());
    }

    public function test_sale_price_must_be_lower_than_price(): void
    {
        $cat = Category::factory()->create();

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => ['en' => 'X'], 'slug' => 'x', 'category_id' => $cat->id,
                'status' => 'active', 'price' => 100, 'sale_price' => 150, 'stock' => 1,
            ])
            ->call('create')
            ->assertHasFormErrors(['sale_price']);
    }

    public function test_edit_form_loads_both_languages(): void
    {
        $p = Product::factory()->create(['name' => ['en' => 'Kantha', 'bn' => 'কাঁথা']]);

        Livewire::test(EditProduct::class, ['record' => $p->getRouteKey()])
            ->assertFormSet(['name' => ['en' => 'Kantha', 'bn' => 'কাঁথা']])
            ->fillForm(['name' => ['en' => 'Kantha New', 'bn' => 'নতুন কাঁথা']])
            ->call('save')
            ->assertHasNoFormErrors();

        $p->refresh();
        $this->assertSame('নতুন কাঁথা', $p->getTranslation('name', 'bn'));
    }
}
