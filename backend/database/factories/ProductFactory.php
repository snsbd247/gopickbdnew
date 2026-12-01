<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        $name = ucfirst($this->faker->unique()->words(3, true));

        return [
            'category_id' => Category::factory(),
            'name' => ['en' => $name, 'bn' => 'পণ্য '.$this->faker->unique()->numberBetween(1, 99999)],
            'slug' => Str::slug($name).'-'.$this->faker->unique()->numberBetween(1, 99999),
            'price' => 1000,
            'sale_price' => null,
            'cost_price' => 600,
            'stock' => 10,
            'status' => Product::STATUS_ACTIVE,
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => Product::STATUS_DRAFT]);
    }
}
