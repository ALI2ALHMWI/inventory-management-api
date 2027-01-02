<?php

namespace Tests\Feature\Modules\Catalog;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\ProductService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProductServiceTest extends TestCase
{
    use RefreshDatabase;

    private ProductService $productService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->productService = new ProductService;
    }

    public function test_it_creates_a_product_successfully(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'sku' => 'LAPTOP-001',
            'price' => 1500.00,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'category_id' => $category->id,
            'name' => 'Laptop',
            'sku' => 'LAPTOP-001',
            'price' => 1500.00,
            'status' => ProductStatus::Draft->value,
            'is_featured' => false,
        ]);

        $this->assertSame('laptop', $product->slug);
    }

    public function test_it_creates_a_product_with_optional_fields(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Gaming Laptop',
            'sku' => 'LAPTOP-002',
            'barcode' => '123456789',
            'brand' => 'Dell',
            'description' => 'High performance laptop.',
            'price' => 2000.00,
            'cost' => 1500.00,
            'status' => ProductStatus::Active,
            'is_featured' => true,
            'meta_title' => 'Gaming Laptop',
            'meta_description' => 'Powerful gaming laptop.',
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'barcode' => '123456789',
            'brand' => 'Dell',
            'cost' => 1500.00,
            'is_featured' => true,
            'meta_title' => 'Gaming Laptop',
        ]);
    }

    public function test_it_defaults_product_status_to_draft(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'sku' => 'LAPTOP-003',
            'price' => 0,
        ]);

        $this->assertSame(ProductStatus::Draft, $product->status);
    }

    public function test_it_defaults_is_featured_to_false(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'sku' => 'LAPTOP-004',
            'price' => 1000,
        ]);

        $this->assertFalse($product->is_featured);
    }

    public function test_it_rejects_creating_product_under_inactive_category(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => false,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'sku' => 'LAPTOP-005',
            'price' => 1000,
        ]);
    }

    public function test_it_rejects_creating_product_under_soft_deleted_category(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $category->delete();

        $this->expectException(ValidationException::class);

        $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'sku' => 'LAPTOP-006',
            'price' => 1000,
        ]);
    }

    public function test_it_generates_a_unique_slug_when_name_already_exists(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-007',
            'price' => 1000,
            'status' => ProductStatus::Draft,
        ]);

        $product = $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'sku' => 'LAPTOP-008',
            'price' => 1200,
        ]);

        $this->assertSame('laptop-2', $product->slug);
    }

    public function test_it_rejects_manually_supplied_duplicate_slug(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-009',
            'price' => 1000,
            'status' => ProductStatus::Draft,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Gaming Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-010',
            'price' => 1500,
        ]);
    }

    public function test_it_does_not_reuse_slug_of_soft_deleted_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $existingProduct = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-011',
            'price' => 1000,
            'status' => ProductStatus::Draft,
        ]);

        $existingProduct->delete();

        $this->expectException(ValidationException::class);

        $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Gaming Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-012',
            'price' => 1500,
        ]);
    }

    public function test_it_rejects_duplicate_sku(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-013',
            'price' => 1000,
            'status' => ProductStatus::Draft,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Gaming Laptop',
            'sku' => 'LAPTOP-013',
            'price' => 1500,
        ]);
    }

    public function test_it_rejects_duplicate_barcode(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-014',
            'barcode' => '123456789',
            'price' => 1000,
            'status' => ProductStatus::Draft,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Gaming Laptop',
            'sku' => 'LAPTOP-015',
            'barcode' => '123456789',
            'price' => 1500,
        ]);
    }

    public function test_it_allows_multiple_products_with_null_barcode(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $firstProduct = $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'sku' => 'LAPTOP-016',
            'price' => 1000,
        ]);

        $secondProduct = $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Keyboard',
            'sku' => 'KEYBOARD-001',
            'price' => 50,
        ]);

        $this->assertNull($firstProduct->barcode);
        $this->assertNull($secondProduct->barcode);

        $this->assertDatabaseCount('products', 2);
    }

    public function test_it_rejects_zero_price_for_active_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'sku' => 'LAPTOP-017',
            'price' => 0,
            'status' => ProductStatus::Active,
        ]);
    }

    public function test_it_allows_zero_price_for_draft_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'sku' => 'LAPTOP-018',
            'price' => 0,
            'status' => ProductStatus::Draft,
        ]);

        $this->assertSame('0.00', $product->price);
    }

    public function test_it_rejects_negative_cost(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'sku' => 'LAPTOP-019',
            'price' => 1000,
            'cost' => -100,
        ]);
    }

    public function test_it_rejects_sku_used_by_a_soft_deleted_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $existingProduct = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-020',
            'price' => 1000,
            'status' => ProductStatus::Draft,
        ]);

        $existingProduct->delete();

        $this->expectException(ValidationException::class);

        $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Gaming Laptop',
            'sku' => 'LAPTOP-020',
            'price' => 1500,
        ]);
    }

    public function test_it_rejects_barcode_used_by_a_soft_deleted_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $existingProduct = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-021',
            'barcode' => '987654321',
            'price' => 1000,
            'status' => ProductStatus::Draft,
        ]);

        $existingProduct->delete();

        $this->expectException(ValidationException::class);

        $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Gaming Laptop',
            'sku' => 'LAPTOP-022',
            'barcode' => '987654321',
            'price' => 1500,
        ]);
    }

    public function test_it_rejects_manually_supplied_slug_that_cannot_be_normalized(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => '!!!',
            'sku' => 'LAPTOP-023',
            'price' => 1000,
        ]);
    }

    public function test_it_does_not_create_product_when_category_is_invalid(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => false,
        ]);

        try {
            $this->productService->create([
                'category_id' => $category->id,
                'name' => 'Laptop',
                'sku' => 'LAPTOP-024',
                'price' => 1000,
            ]);

            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('products', [
                'sku' => 'LAPTOP-024',
            ]);
        }
    }

    public function test_it_generates_a_new_slug_when_existing_slug_belongs_to_a_soft_deleted_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $existingProduct = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-025',
            'price' => 1000,
            'status' => ProductStatus::Draft,
        ]);

        $existingProduct->delete();

        $product = $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'sku' => 'LAPTOP-026',
            'price' => 1200,
        ]);

        $this->assertSame('laptop-2', $product->slug);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'slug' => 'laptop-2',
        ]);
    }

    public function test_it_updates_only_provided_fields(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-001',
            'price' => '500.00',
            'status' => ProductStatus::Active,
        ]);

        $updatedProduct = $this->productService->update($product, [
            'name' => 'Gaming Laptop',
        ]);

        $this->assertSame('Gaming Laptop', $updatedProduct->name);
        $this->assertSame('laptop', $updatedProduct->slug);
        $this->assertSame('LAPTOP-001', $updatedProduct->sku);
        $this->assertSame('500.00', $updatedProduct->price);
        $this->assertSame(ProductStatus::Active, $updatedProduct->status);
    }

    public function test_it_updates_multiple_fields(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-001',
            'price' => '500.00',
            'status' => ProductStatus::Draft,
        ]);

        $updatedProduct = $this->productService->update($product, [
            'name' => 'Gaming Laptop',
            'price' => '850.00',
            'status' => ProductStatus::Active,
            'is_featured' => true,
        ]);

        $this->assertSame('Gaming Laptop', $updatedProduct->name);
        $this->assertSame('laptop', $updatedProduct->slug);
        $this->assertSame('850.00', $updatedProduct->price);
        $this->assertSame(ProductStatus::Active, $updatedProduct->status);
        $this->assertTrue($updatedProduct->is_featured);
    }

    public function test_it_does_not_change_slug_when_name_changes(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-001',
            'price' => '500.00',
        ]);

        $updatedProduct = $this->productService->update($product, [
            'name' => 'New Laptop Name',
        ]);

        $this->assertSame('laptop', $updatedProduct->slug);
    }

    public function test_it_updates_slug_when_new_slug_is_provided(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-001',
            'price' => '500.00',
        ]);

        $updatedProduct = $this->productService->update($product, [
            'slug' => 'gaming-laptop',
        ]);

        $this->assertSame('gaming-laptop', $updatedProduct->slug);
    }

    public function test_it_allows_current_slug_when_updating_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-001',
            'price' => '500.00',
        ]);

        $updatedProduct = $this->productService->update($product, [
            'slug' => 'laptop',
        ]);

        $this->assertSame('laptop', $updatedProduct->slug);
    }

    public function test_it_rejects_slug_used_by_another_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $firstProduct = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-001',
            'price' => '500.00',
        ]);

        Product::create([
            'category_id' => $category->id,
            'name' => 'Phone',
            'slug' => 'phone',
            'sku' => 'PHONE-001',
            'price' => '300.00',
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->update($firstProduct, [
            'slug' => 'phone',
        ]);
    }

    public function test_it_rejects_slug_used_by_soft_deleted_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-001',
            'price' => '500.00',
        ]);

        $deletedProduct = Product::create([
            'category_id' => $category->id,
            'name' => 'Phone',
            'slug' => 'phone',
            'sku' => 'PHONE-001',
            'price' => '300.00',
        ]);

        $deletedProduct->delete();

        $this->expectException(ValidationException::class);

        $this->productService->update($product, [
            'slug' => 'phone',
        ]);
    }

    public function test_it_allows_removing_barcode(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-001',
            'barcode' => '111111',
            'price' => '500.00',
        ]);

        $updatedProduct = $this->productService->update($product, [
            'barcode' => null,
        ]);

        $this->assertNull($updatedProduct->barcode);
    }

    public function test_it_rejects_activating_product_with_zero_price(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-001',
            'price' => '0.00',
            'status' => ProductStatus::Draft,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->update($product, [
            'status' => ProductStatus::Active,
        ]);
    }

    public function test_it_rejects_inactive_category(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $inactiveCategory = Category::create([
            'name' => 'Inactive Category',
            'slug' => 'inactive-category',
            'is_active' => false,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-001',
            'price' => '500.00',
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->update($product, [
            'category_id' => $inactiveCategory->id,
        ]);
    }

    public function test_it_cannot_update_soft_deleted_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-001',
            'price' => '500.00',
        ]);

        $product->delete();

        $this->expectException(ModelNotFoundException::class);

        $this->productService->update($product, [
            'name' => 'Updated Laptop',
        ]);
    }

    public function test_it_soft_deletes_a_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Mouse',
            'slug' => 'mouse',
            'sku' => 'MOUSE-001',
            'price' => 25,
            'status' => ProductStatus::Active,
        ]);

        $this->productService->delete($product);

        $this->assertSoftDeleted('products', [
            'id' => $product->id,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'slug' => 'mouse',
            'sku' => 'MOUSE-001',
        ]);
    }

    public function test_it_cannot_delete_an_already_soft_deleted_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Mouse',
            'slug' => 'mouse',
            'sku' => 'MOUSE-001',
            'price' => 25,
            'status' => ProductStatus::Active,
        ]);

        $product->delete();

        $this->expectException(ModelNotFoundException::class);

        $this->productService->delete($product);
    }

    public function test_it_restores_a_soft_deleted_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Mouse',
            'slug' => 'mouse',
            'sku' => 'MOUSE-001',
            'price' => 25,
            'status' => ProductStatus::Active,
        ]);

        $product->delete();

        $restoredProduct = $this->productService->restore($product);

        $this->assertInstanceOf(Product::class, $restoredProduct);

        $this->assertSame($product->id, $restoredProduct->id);

        $this->assertNull($restoredProduct->deleted_at);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Mouse',
            'slug' => 'mouse',
            'sku' => 'MOUSE-001',
            'deleted_at' => null,
        ]);
    }

    public function test_it_cannot_restore_a_product_that_is_not_deleted(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Mouse',
            'slug' => 'mouse',
            'sku' => 'MOUSE-001',
            'price' => 25,
            'status' => ProductStatus::Active,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->restore($product);
    }

    public function test_it_force_deletes_a_product_and_its_images(): void
    {
        Storage::fake('public');

        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Mouse',
            'slug' => 'mouse',
            'sku' => 'MOUSE-001',
            'price' => 25,
            'status' => ProductStatus::Active,
        ]);

        Storage::disk('public')->put('products/mouse-1.jpg', 'image content');
        Storage::disk('public')->put('products/mouse-2.jpg', 'image content');

        $product->images()->createMany([
            [
                'path' => 'products/mouse-1.jpg',
                'sort_order' => 0,
                'is_primary' => true,
            ],
            [
                'path' => 'products/mouse-2.jpg',
                'sort_order' => 1,
                'is_primary' => false,
            ],
        ]);

        $this->productService->forceDelete($product);

        $this->assertDatabaseMissing('products', [
            'id' => $product->id,
        ]);

        $this->assertDatabaseMissing('product_images', [
            'product_id' => $product->id,
        ]);

        Storage::disk('public')->assertMissing('products/mouse-1.jpg');
        Storage::disk('public')->assertMissing('products/mouse-2.jpg');
    }

    public function test_it_force_deletes_a_soft_deleted_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Mouse',
            'slug' => 'mouse',
            'sku' => 'MOUSE-001',
            'price' => 25,
            'status' => ProductStatus::Active,
        ]);

        $product->delete();

        $this->productService->forceDelete($product);

        $this->assertDatabaseMissing('products', [
            'id' => $product->id,
        ]);
    }

    public function test_it_does_not_delete_image_files_when_database_transaction_fails(): void
    {
        Storage::fake('public');

        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Mouse',
            'slug' => 'mouse',
            'sku' => 'MOUSE-001',
            'price' => 25,
            'status' => ProductStatus::Active,
        ]);

        Storage::disk('public')->put('products/mouse.jpg', 'image content');

        $product->images()->create([
            'path' => 'products/mouse.jpg',
            'sort_order' => 0,
            'is_primary' => true,
        ]);

        DB::beforeExecuting(function (string $query) {
            if (str_contains(strtolower($query), 'delete from `products`')) {
                throw new QueryException(
                    'mysql',
                    $query,
                    [],
                    new \RuntimeException('Simulated database failure.')
                );
            }
        });

        try {
            $this->productService->forceDelete($product);

            $this->fail('Expected database exception was not thrown.');
        } catch (QueryException $exception) {
            $this->assertSame('Simulated database failure.', $exception->getPrevious()->getMessage());
        }

        Storage::disk('public')->assertExists('products/mouse.jpg');

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
        ]);

        $this->assertDatabaseHas('product_images', [
            'product_id' => $product->id,
            'path' => 'products/mouse.jpg',
        ]);
    }

    public function test_it_rejects_negative_product_price(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Mouse',
            'sku' => 'MOUSE-001',
            'price' => -10,
            'status' => ProductStatus::Draft,
        ]);
    }

    public function test_it_rejects_updating_product_with_negative_price(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Mouse',
            'slug' => 'mouse',
            'sku' => 'MOUSE-001',
            'price' => 25,
            'status' => ProductStatus::Draft,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->update($product, [
            'price' => -10,
        ]);
    }

    public function test_it_rejects_creating_product_under_category_with_inactive_ancestor(): void
    {
        $parent = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => false,
        ]);

        $child = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Laptops',
            'slug' => 'laptops',
            'is_active' => true,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->create([
            'category_id' => $child->id,
            'name' => 'Laptop',
            'sku' => 'LAPTOP-100',
            'price' => 1000,
        ]);
    }

    public function test_it_rejects_creating_product_under_category_with_soft_deleted_ancestor(): void
    {
        $parent = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $child = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Laptops',
            'slug' => 'laptops',
            'is_active' => true,
        ]);

        $parent->delete();

        $this->expectException(ValidationException::class);

        $this->productService->create([
            'category_id' => $child->id,
            'name' => 'Laptop',
            'sku' => 'LAPTOP-101',
            'price' => 1000,
        ]);
    }

    public function test_it_rejects_updating_product_to_category_with_inactive_ancestor(): void
    {
        $currentCategory = Category::create([
            'name' => 'Accessories',
            'slug' => 'accessories',
            'is_active' => true,
        ]);

        $parent = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => false,
        ]);

        $child = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Laptops',
            'slug' => 'laptops',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $currentCategory->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-102',
            'price' => 1000,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->update($product, [
            'category_id' => $child->id,
        ]);
    }

    public function test_it_rejects_updating_product_to_category_with_soft_deleted_ancestor(): void
    {
        $currentCategory = Category::create([
            'name' => 'Accessories',
            'slug' => 'accessories',
            'is_active' => true,
        ]);

        $parent = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $child = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Laptops',
            'slug' => 'laptops',
            'is_active' => true,
        ]);

        $parent->delete();

        $product = Product::create([
            'category_id' => $currentCategory->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-103',
            'price' => 1000,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->update($product, [
            'category_id' => $child->id,
        ]);
    }

    public function test_it_stores_empty_barcode_as_null_when_creating_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = $this->productService->create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'sku' => 'LAPTOP-104',
            'barcode' => '',
            'price' => 1000,
        ]);

        $this->assertNull($product->barcode);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'barcode' => null,
        ]);
    }

    public function test_it_stores_empty_barcode_as_null_when_updating_product(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-105',
            'barcode' => '123456789',
            'price' => 1000,
        ]);

        $updatedProduct = $this->productService->update($product, [
            'barcode' => '',
        ]);

        $this->assertNull($updatedProduct->barcode);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'barcode' => null,
        ]);
    }

    public function test_it_rejects_an_empty_update(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-106',
            'price' => 1000,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->update($product, []);
    }

    public function test_it_rejects_update_with_no_allowed_fields(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop',
            'sku' => 'LAPTOP-107',
            'price' => 1000,
        ]);

        $this->expectException(ValidationException::class);

        $this->productService->update($product, [
            'unknown_field' => 'some value',
        ]);
    }
}
