<?php

namespace Tests\Feature\Modules\Catalog;

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryRelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_belongs_to_parent_category(): void
    {
        $parent = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $child = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Phones',
            'slug' => 'phones',
        ]);

        $this->assertEquals($parent->id, $child->parent->id);
    }

    public function test_category_has_many_children(): void
    {
        $parent = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $firstChild = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Phones',
            'slug' => 'phones',
        ]);

        $secondChild = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Laptops',
            'slug' => 'laptops',
        ]);

        $this->assertCount(2, $parent->children);

        $this->assertTrue(
            $parent->children->contains('id', $firstChild->id)
        );

        $this->assertTrue(
            $parent->children->contains('id', $secondChild->id)
        );
    }

    public function test_category_has_many_products(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'iPhone 17',
            'slug' => 'iphone-17',
            'sku' => 'IPHONE-17',
            'price' => 999.00,
            'status' => 'active',
        ]);

        $this->assertCount(1, $category->products);

        $this->assertTrue(
            $category->products->contains('id', $product->id)
        );
    }
}
