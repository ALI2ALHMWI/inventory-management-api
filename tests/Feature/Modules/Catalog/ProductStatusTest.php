<?php

namespace Tests\Feature\Modules\Catalog;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_status_is_cast_to_enum(): void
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
            'status' => ProductStatus::Active,
        ]);

        $this->assertSame(ProductStatus::Active, $product->status);

        $this->assertSame('active', $product->getRawOriginal('status'));
    }

    public function test_product_status_is_cast_to_enum_after_retrieving_from_database(): void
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
            'status' => ProductStatus::Active,
        ]);

        $retrievedProduct = Product::findOrFail($product->id);

        $this->assertSame(
            ProductStatus::Active,
            $retrievedProduct->status
        );
    }
}
