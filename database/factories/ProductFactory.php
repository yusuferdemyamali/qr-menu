<?php

namespace Database\Factories;

use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'name' => fake()->words(3, true),
            'description' => null,
            'ingredients' => null,
            'allergens' => null,
            'calories' => null,
            'price' => '9.99',
            'image_path' => null,
            'sort_order' => 0,
            'is_visible' => true,
            'is_available' => true,
        ];
    }

    public function hidden(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_visible' => false,
        ]);
    }

    public function unavailable(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_available' => false,
        ]);
    }
}
