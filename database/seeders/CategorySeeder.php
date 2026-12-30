<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /**
     * Shared with FoodPackSeeder, which adds it to stores that already exist.
     *
     * @var array{name: string, slug: string, description: string}
     */
    public const FOOD_PACK_CATEGORY = [
        'name' => 'Food Pack Combos',
        'slug' => 'food-pack-combos',
        'description' => 'Ready-made combos of non-perishable foodstuffs (rice, beans, oil, pasta and more) at one pack price.',
    ];

    public function run(): void
    {
        $categories = [
            [
                'name' => 'Fresh Foodstuff',
                'slug' => 'fresh-foodstuff',
                'description' => 'Everyday market staples sourced fresh and delivered to your door.',
            ],
            [
                'name' => 'Vegetables',
                'slug' => 'vegetables',
                'description' => 'Leafy greens and soup vegetables, cleaned and ready for the pot.',
            ],
            [
                'name' => 'Fruits',
                'slug' => 'fruits',
                'description' => 'Seasonal Nigerian fruits, hand-picked for ripeness.',
            ],
            [
                'name' => 'Spices & Seasonings',
                'slug' => 'spices-seasonings',
                'description' => 'Local spices and seasoning blends that give Nigerian food its flavour.',
            ],
            [
                'name' => 'Staples',
                'slug' => 'staples',
                'description' => 'Rice, yam, garri, beans and the pantry basics every kitchen needs.',
            ],
            [
                'name' => 'Protein',
                'slug' => 'protein',
                'description' => 'Beef, chicken, fish and assorted meat, cut and portioned for cooking.',
            ],
            [
                'name' => 'Fresh protein',
                'slug' => 'fresh-protein',
                'parent' => 'protein',
                'description' => 'Beef, chicken and fish bought the same day, cleaned and cut.',
            ],
            [
                'name' => 'Frozen protein',
                'slug' => 'frozen-protein',
                'parent' => 'protein',
                'description' => 'Frozen chicken, turkey, fish, prawns, goat meat, beef and shaki — sold by weight and delivered in insulated cooler bags.',
            ],
            [
                'name' => 'Ready-to-Cook Meal Kits',
                'slug' => 'meal-kits',
                'description' => 'Every ingredient for a Nigerian dish, washed, chopped and portioned. You just cook.',
            ],
            [
                'name' => 'Food Boxes',
                'slug' => 'food-boxes',
                'description' => 'Curated bundles that stock your kitchen for the week or the month.',
            ],
            self::FOOD_PACK_CATEGORY,
        ];

        foreach ($categories as $index => $category) {
            Category::updateOrCreate(
                ['slug' => $category['slug']],
                [
                    // Parents are listed before their subcategories.
                    'parent_id' => isset($category['parent']) ? Category::where('slug', $category['parent'])->value('id') : null,
                    'name' => $category['name'],
                    'description' => $category['description'],
                    'position' => $index,
                    'is_active' => true,
                ],
            );
        }
    }
}
