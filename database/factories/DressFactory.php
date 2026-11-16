<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<\\App\\Models\\Dress> */
class DressFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true).' dress';
        return [
            'category_id' => Category::query()->firstOrCreate(['slug' => 'formal'], ['name' => 'Formal'])->id,
            'name' => ucfirst($name),
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1000,9999),
            'size' => fake()->randomElement(['XS','S','M','L','XL']),
            'color' => fake()->randomElement(['Champagne','Black','Blush','Sage','Wine']),
            'description' => fake()->sentence(15),
            'rental_price' => fake()->randomElement([650,850,990,1200,1500]),
            'deposit' => 1000,
            'is_active' => true,
            'is_featured' => false,
        ];
    }
}
