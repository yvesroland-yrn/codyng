<?php

namespace Database\Factories;

use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ProductFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Produit test '.fake()->unique()->numberBetween(1, 99999);

        return [
            'product_category_id' => ProductCategory::factory(),
            'reference' => strtoupper(Str::random(8)),
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => 'Description de test.',
            'price' => fake()->numberBetween(5, 60) * 1000,
            'currency' => 'XOF',
            'is_available' => true,
            'selling_points' => ['Argument de test'],
        ];
    }
}
