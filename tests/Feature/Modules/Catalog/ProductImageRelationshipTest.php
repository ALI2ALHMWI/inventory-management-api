<?php

namespace Tests\Feature\Modules\Catalog;

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductImageRelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_image_belongs_to_product(): void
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

        $image = ProductImage::create([
            'product_id' => $product->id,
            'path' => 'products/iphone-17/front.jpg',
            'alt_text' => 'iPhone front view',
            'sort_order' => 0,
            'is_primary' => true,
        ]);

        $this->assertSame($product->id, $image->product->id);
    }

    public function test_product_has_many_images(): void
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

        $firstImage = ProductImage::create([
            'product_id' => $product->id,
            'path' => 'products/iphone-17/front.jpg',
            'sort_order' => 0,
            'is_primary' => true,
        ]);

        $secondImage = ProductImage::create([
            'product_id' => $product->id,
            'path' => 'products/iphone-17/back.jpg',
            'sort_order' => 1,
            'is_primary' => false,
        ]);

        $this->assertCount(2, $product->images);

        $this->assertTrue(
            $product->images->contains('id', $firstImage->id)
        );

        $this->assertTrue(
            $product->images->contains('id', $secondImage->id)
        );
    }

    public function test_product_image_attributes_are_cast_correctly(): void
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

        $image = ProductImage::create([
            'product_id' => $product->id,
            'path' => 'products/iphone-17/front.jpg',
            'sort_order' => 2,
            'is_primary' => true,
        ]);

        $retrievedImage = ProductImage::findOrFail($image->id);

        $this->assertIsInt($retrievedImage->sort_order);
        $this->assertIsBool($retrievedImage->is_primary);

        $this->assertSame(2, $retrievedImage->sort_order);
        $this->assertTrue($retrievedImage->is_primary);
    }
}
