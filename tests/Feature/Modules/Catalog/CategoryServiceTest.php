<?php

namespace Tests\Feature\Modules\Catalog;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\CategoryService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class CategoryServiceTest extends TestCase
{
    use RefreshDatabase;

    private CategoryService $categoryService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->categoryService = new CategoryService;
    }

    public function test_it_converts_a_slug_unique_constraint_race_into_validation_error(): void
    {
        $triggered = false;

        DB::beforeExecuting(function (string $query) use (&$triggered): void {
            if (
                $triggered
                || ! str_starts_with(strtolower(ltrim($query)), 'insert into `categories`')
            ) {
                return;
            }

            $triggered = true;

            $exception = new QueryException(
                'mysql',
                $query,
                [],
                new RuntimeException('Simulated duplicate slug constraint violation.'),
            );

            $exception->errorInfo = [
                '23000',
                1062,
                'Duplicate entry for key categories_slug_unique',
            ];

            throw $exception;
        });

        try {
            $this->categoryService->create([
                'name' => 'Electronics',
                'slug' => 'electronics',
            ]);

            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertTrue($triggered);
            $this->assertArrayHasKey('slug', $exception->errors());
        }
    }

    public function test_it_creates_a_root_category(): void
    {
        $category = $this->categoryService->create([
            'name' => 'Electronics',
        ]);

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Electronics',
            'slug' => 'electronics',
            'parent_id' => null,
            'is_active' => true,
        ]);
    }

    public function test_it_creates_a_child_category_under_an_active_parent(): void
    {
        $parent = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $child = $this->categoryService->create([
            'name' => 'Mobile Phones',
            'parent_id' => $parent->id,
        ]);

        $this->assertSame($parent->id, $child->parent_id);

        $this->assertDatabaseHas('categories', [
            'id' => $child->id,
            'parent_id' => $parent->id,
            'slug' => 'mobile-phones',
        ]);
    }

    public function test_it_rejects_an_inactive_parent_category(): void
    {
        $parent = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => false,
        ]);

        $this->expectException(ValidationException::class);

        $this->categoryService->create([
            'name' => 'Mobile Phones',
            'parent_id' => $parent->id,
        ]);
    }

    public function test_it_rejects_a_soft_deleted_parent_category(): void
    {
        $parent = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $parent->delete();

        $this->expectException(ValidationException::class);

        $this->categoryService->create([
            'name' => 'Mobile Phones',
            'parent_id' => $parent->id,
        ]);
    }

    public function test_it_generates_a_unique_slug_when_name_already_exists(): void
    {
        Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics-2',
        ]);

        $category = $this->categoryService->create([
            'name' => 'Electronics',
        ]);

        $this->assertSame('electronics-3', $category->slug);
    }

    public function test_it_does_not_reuse_slug_of_a_soft_deleted_category(): void
    {
        $existingCategory = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $existingCategory->delete();

        $category = $this->categoryService->create([
            'name' => 'Electronics',
        ]);

        $this->assertSame('electronics-2', $category->slug);
    }

    public function test_it_rejects_a_manually_supplied_duplicate_slug(): void
    {
        Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $this->expectException(ValidationException::class);

        $this->categoryService->create([
            'name' => 'Consumer Electronics',
            'slug' => 'electronics',
        ]);
    }

    public function test_it_accepts_a_manually_supplied_unique_slug(): void
    {
        $category = $this->categoryService->create([
            'name' => 'Mobile Phones',
            'slug' => 'smartphones',
        ]);

        $this->assertSame('smartphones', $category->slug);
    }

    public function test_it_rejects_a_name_that_cannot_generate_a_slug(): void
    {
        $this->expectException(ValidationException::class);

        $this->categoryService->create([
            'name' => '!!!',
        ]);
    }

    public function test_it_updates_category_name_without_changing_slug(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $updatedCategory = $this->categoryService->update($category, [
            'name' => 'Consumer Electronics',
        ]);

        $this->assertSame('Consumer Electronics', $updatedCategory->name);
        $this->assertSame('electronics', $updatedCategory->slug);
    }

    public function test_it_updates_category_slug(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $updatedCategory = $this->categoryService->update($category, [
            'slug' => 'consumer-electronics',
        ]);

        $this->assertSame('consumer-electronics', $updatedCategory->slug);
    }

    public function test_it_allows_category_to_keep_its_current_slug(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $updatedCategory = $this->categoryService->update($category, [
            'slug' => 'electronics',
        ]);

        $this->assertSame('electronics', $updatedCategory->slug);
    }

    public function test_it_rejects_slug_used_by_another_category(): void
    {
        Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $category = Category::create([
            'name' => 'Home Appliances',
            'slug' => 'home-appliances',
        ]);

        $this->expectException(ValidationException::class);

        $this->categoryService->update($category, [
            'slug' => 'electronics',
        ]);
    }

    public function test_it_rejects_slug_used_by_a_soft_deleted_category(): void
    {
        $deletedCategory = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $deletedCategory->delete();

        $category = Category::create([
            'name' => 'Home Appliances',
            'slug' => 'home-appliances',
        ]);

        $this->expectException(ValidationException::class);

        $this->categoryService->update($category, [
            'slug' => 'electronics',
        ]);
    }

    public function test_it_rejects_parent_id_change(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $this->expectException(ValidationException::class);

        $this->categoryService->update($category, [
            'parent_id' => null,
        ]);
    }

    public function test_it_rejects_updating_a_soft_deleted_category(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $category->delete();

        $this->expectException(ValidationException::class);

        $this->categoryService->update($category, [
            'name' => 'Consumer Electronics',
        ]);
    }

    public function test_it_updates_category_active_status(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $updatedCategory = $this->categoryService->update($category, [
            'is_active' => false,
        ]);

        $this->assertFalse($updatedCategory->is_active);
    }

    public function test_it_updates_name_and_slug_together(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $updatedCategory = $this->categoryService->update($category, [
            'name' => 'Consumer Electronics',
            'slug' => 'consumer-electronics',
        ]);

        $this->assertSame('Consumer Electronics', $updatedCategory->name);
        $this->assertSame('consumer-electronics', $updatedCategory->slug);
    }

    public function test_it_rejects_an_empty_update(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $this->expectException(ValidationException::class);

        $this->categoryService->update($category, []);
    }

    public function test_it_soft_deletes_a_category_without_products_or_children(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $this->categoryService->delete($category);

        $this->assertSoftDeleted('categories', [
            'id' => $category->id,
        ]);
    }

    public function test_it_rejects_deleting_a_category_with_products(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $category->products()->create([
            'name' => 'Mobile Phone',
            'slug' => 'mobile-phone',
            'sku' => 'PHONE-001',
            'price' => 100,
            'status' => 'draft',
        ]);

        $this->expectException(ValidationException::class);

        $this->categoryService->delete($category);
    }

    public function test_it_rejects_deleting_a_category_with_soft_deleted_products(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $product = $category->products()->create([
            'name' => 'Mobile Phone',
            'slug' => 'mobile-phone',
            'sku' => 'PHONE-001',
            'price' => 100,
            'status' => 'draft',
        ]);

        $product->delete();

        $this->expectException(ValidationException::class);

        $this->categoryService->delete($category);
    }

    public function test_it_rejects_deleting_a_category_with_children(): void
    {
        $parent = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        Category::create([
            'parent_id' => $parent->id,
            'name' => 'Mobile Phones',
            'slug' => 'mobile-phones',
        ]);

        $this->expectException(ValidationException::class);

        $this->categoryService->delete($parent);
    }

    public function test_it_rejects_deleting_a_category_with_soft_deleted_children(): void
    {
        $parent = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $child = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Mobile Phones',
            'slug' => 'mobile-phones',
        ]);

        $child->delete();

        $this->expectException(ValidationException::class);

        $this->categoryService->delete($parent);
    }

    public function test_it_rejects_deleting_an_already_deleted_category(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $category->delete();

        $this->expectException(ValidationException::class);

        $this->categoryService->delete($category);
    }

    public function test_it_restores_a_deleted_root_category(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $category->delete();

        $restoredCategory = $this->categoryService->restore($category);

        $this->assertFalse($restoredCategory->trashed());

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'deleted_at' => null,
        ]);
    }

    public function test_it_restores_a_deleted_child_under_an_active_parent(): void
    {
        $parent = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $child = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Mobile Phones',
            'slug' => 'mobile-phones',
        ]);

        $child->delete();

        $restoredCategory = $this->categoryService->restore($child);

        $this->assertFalse($restoredCategory->trashed());

        $this->assertSame($parent->id, $restoredCategory->parent_id);
    }

    public function test_it_rejects_restoring_a_category_that_is_not_deleted(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $this->expectException(ValidationException::class);

        $this->categoryService->restore($category);
    }

    public function test_it_rejects_restoring_a_category_with_a_deleted_parent(): void
    {
        $parent = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $child = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Mobile Phones',
            'slug' => 'mobile-phones',
        ]);

        $parent->delete();
        $child->delete();

        $this->expectException(ValidationException::class);

        $this->categoryService->restore($child);
    }

    public function test_it_rejects_restoring_a_category_with_an_inactive_parent(): void
    {
        $parent = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => false,
        ]);

        $child = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Mobile Phones',
            'slug' => 'mobile-phones',
        ]);

        $child->delete();

        $this->expectException(ValidationException::class);

        $this->categoryService->restore($child);
    }

    public function test_restoring_a_parent_does_not_restore_its_children(): void
    {
        $parent = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $child = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Mobile Phones',
            'slug' => 'mobile-phones',
        ]);

        $child->delete();
        $parent->delete();

        $this->categoryService->restore($parent);

        $this->assertDatabaseHas('categories', [
            'id' => $parent->id,
            'deleted_at' => null,
        ]);

        $this->assertSoftDeleted('categories', [
            'id' => $child->id,
        ]);
    }

    public function test_it_permanently_deletes_a_soft_deleted_category(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $category->delete();

        $this->categoryService->forceDelete($category);

        $this->assertDatabaseMissing('categories', [
            'id' => $category->id,
        ]);
    }

    public function test_it_rejects_permanently_deleting_an_active_category(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        try {
            $this->categoryService->forceDelete($category);

            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('categories', [
                'id' => $category->id,
                'deleted_at' => null,
            ]);
        }
    }

    public function test_it_rejects_permanently_deleting_a_category_with_active_products(): void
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
            'price' => 1500.00,
            'status' => ProductStatus::Draft,
        ]);

        $category->delete();

        try {
            $this->categoryService->forceDelete($category);

            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException) {
            $this->assertSoftDeleted('categories', [
                'id' => $category->id,
            ]);

            $this->assertDatabaseHas('products', [
                'id' => $product->id,
                'deleted_at' => null,
            ]);
        }
    }

    public function test_it_rejects_permanently_deleting_a_category_with_soft_deleted_products(): void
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
            'price' => 1500.00,
            'status' => ProductStatus::Draft,
        ]);

        $product->delete();
        $category->delete();

        try {
            $this->categoryService->forceDelete($category);

            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException) {
            $this->assertSoftDeleted('categories', [
                'id' => $category->id,
            ]);

            $this->assertSoftDeleted('products', [
                'id' => $product->id,
            ]);
        }
    }

    public function test_it_rejects_permanently_deleting_a_category_with_active_children(): void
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

        try {
            $this->categoryService->forceDelete($parent);

            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException) {
            $this->assertSoftDeleted('categories', [
                'id' => $parent->id,
            ]);

            $this->assertDatabaseHas('categories', [
                'id' => $child->id,
                'deleted_at' => null,
            ]);
        }
    }

    public function test_it_rejects_permanently_deleting_a_category_with_soft_deleted_children(): void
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

        $child->delete();
        $parent->delete();

        try {
            $this->categoryService->forceDelete($parent);

            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException) {
            $this->assertSoftDeleted('categories', [
                'id' => $parent->id,
            ]);

            $this->assertSoftDeleted('categories', [
                'id' => $child->id,
            ]);
        }
    }

    public function test_it_allows_reusing_slug_after_permanent_deletion(): void
    {
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $category->delete();

        $this->categoryService->forceDelete($category);

        $newCategory = $this->categoryService->create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $this->assertSame('electronics', $newCategory->slug);

        $this->assertDatabaseHas('categories', [
            'id' => $newCategory->id,
            'slug' => 'electronics',
        ]);
    }
}
