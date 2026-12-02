<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $tree = [
            'Electronics' => ['Mobiles', 'Laptops', 'Headphones'],
            'Fashion' => ['Men', 'Women', 'Kids'],
            'Home & Kitchen' => ['Furniture', 'Cookware'],
        ];

        $order = 1;
        foreach ($tree as $parentName => $children) {
            $parent = Category::firstOrCreate(
                ['name' => $parentName, 'parent_id' => null],
                ['sort_order' => $order++]
            );

            foreach ($children as $i => $childName) {
                Category::firstOrCreate(
                    ['name' => $childName, 'parent_id' => $parent->id],
                    ['sort_order' => $i + 1]
                );
            }
        }
    }
}
