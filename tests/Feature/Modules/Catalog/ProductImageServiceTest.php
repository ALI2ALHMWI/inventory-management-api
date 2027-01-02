<?php

namespace Tests\Feature\Modules\Catalog;

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductImage;
use App\Modules\Catalog\Services\ProductImageService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ProductImageServiceTest extends TestCase
{
    use RefreshDatabase;

    private ProductImageService $productImageService;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->productImageService = app(ProductImageService::class);
    }

    private function createProduct(string $sku = 'LAPTOP-001'): Product
    {
        $category = Category::firstOrCreate(
            ['slug' => 'electronics'],
            [
                'name' => 'Electronics',
                'is_active' => true,
            ],
        );

        return Product::create([
            'category_id' => $category->id,
            'name' => 'Laptop',
            'slug' => 'laptop-'.strtolower($sku),
            'sku' => $sku,
            'price' => 1000,
        ]);
    }

    private function addImage(
        Product $product,
        string $filename = 'image.jpg',
        bool $makePrimary = false,
    ): ProductImage {
        return $this->productImageService->add(
            $product,
            UploadedFile::fake()->create($filename, 100, 'image/jpeg'),
            'Product image',
            $makePrimary,
        );
    }

    public function test_it_adds_first_image_as_primary(): void
    {
        $product = $this->createProduct();

        $image = $this->addImage($product);

        $this->assertDatabaseHas('product_images', [
            'id' => $image->id,
            'product_id' => $product->id,
            'is_primary' => true,
            'sort_order' => 0,
        ]);

        Storage::disk('public')->assertExists($image->path);
    }

    public function test_it_adds_subsequent_images_as_non_primary_by_default(): void
    {
        $product = $this->createProduct();

        $firstImage = $this->addImage($product, 'first.jpg');
        $secondImage = $this->addImage($product, 'second.jpg');

        $this->assertTrue($firstImage->fresh()->is_primary);
        $this->assertFalse($secondImage->is_primary);

        $this->assertSame(0, $firstImage->sort_order);
        $this->assertSame(1, $secondImage->sort_order);
    }

    public function test_it_can_make_new_image_primary_when_adding_it(): void
    {
        $product = $this->createProduct();

        $firstImage = $this->addImage($product, 'first.jpg');

        $secondImage = $this->addImage(
            $product,
            'second.jpg',
            true,
        );

        $this->assertFalse($firstImage->fresh()->is_primary);
        $this->assertTrue($secondImage->fresh()->is_primary);
    }

    public function test_it_can_change_primary_image(): void
    {
        $product = $this->createProduct();

        $firstImage = $this->addImage($product, 'first.jpg');
        $secondImage = $this->addImage($product, 'second.jpg');

        $updatedImage = $this->productImageService->setPrimary(
            $product,
            $secondImage,
        );

        $this->assertFalse($firstImage->fresh()->is_primary);
        $this->assertTrue($updatedImage->is_primary);

        $this->assertDatabaseHas('product_images', [
            'id' => $secondImage->id,
            'is_primary' => true,
        ]);
    }

    public function test_it_can_reorder_product_images(): void
    {
        $product = $this->createProduct();

        $firstImage = $this->addImage($product, 'first.jpg');
        $secondImage = $this->addImage($product, 'second.jpg');
        $thirdImage = $this->addImage($product, 'third.jpg');

        $images = $this->productImageService->reorder(
            $product,
            [
                $thirdImage->id,
                $firstImage->id,
                $secondImage->id,
            ],
        );

        $this->assertSame(
            [
                $thirdImage->id,
                $firstImage->id,
                $secondImage->id,
            ],
            $images->pluck('id')->all(),
        );

        $this->assertSame(0, $thirdImage->fresh()->sort_order);
        $this->assertSame(1, $firstImage->fresh()->sort_order);
        $this->assertSame(2, $secondImage->fresh()->sort_order);
    }

    public function test_it_rejects_reordering_with_missing_image_ids(): void
    {
        $product = $this->createProduct();

        $firstImage = $this->addImage($product);
        $this->addImage($product, 'second.jpg');

        $this->expectException(RuntimeException::class);

        $this->productImageService->reorder(
            $product,
            [$firstImage->id],
        );
    }

    public function test_it_rejects_reordering_with_duplicate_image_ids(): void
    {
        $product = $this->createProduct();

        $firstImage = $this->addImage($product);
        $secondImage = $this->addImage($product, 'second.jpg');

        $this->expectException(RuntimeException::class);

        $this->productImageService->reorder(
            $product,
            [
                $firstImage->id,
                $firstImage->id,
            ],
        );
    }

    public function test_it_deletes_primary_image_and_promotes_next_image(): void
    {
        $product = $this->createProduct();

        $firstImage = $this->addImage($product, 'first.jpg');
        $secondImage = $this->addImage($product, 'second.jpg');
        $thirdImage = $this->addImage($product, 'third.jpg');

        $this->productImageService->delete($product, $firstImage);

        $this->assertDatabaseMissing('product_images', [
            'id' => $firstImage->id,
        ]);

        $this->assertTrue($secondImage->fresh()->is_primary);
        $this->assertFalse($thirdImage->fresh()->is_primary);

        Storage::disk('public')->assertMissing($firstImage->path);
        Storage::disk('public')->assertExists($secondImage->path);
    }

    public function test_it_deletes_non_primary_image_without_changing_primary_image(): void
    {
        $product = $this->createProduct();

        $firstImage = $this->addImage($product, 'first.jpg');
        $secondImage = $this->addImage($product, 'second.jpg');

        $this->productImageService->delete($product, $secondImage);

        $this->assertTrue($firstImage->fresh()->is_primary);

        $this->assertDatabaseMissing('product_images', [
            'id' => $secondImage->id,
        ]);

        Storage::disk('public')->assertMissing($secondImage->path);
    }

    public function test_it_allows_deleting_the_last_remaining_image(): void
    {
        $product = $this->createProduct();

        $image = $this->addImage($product);

        $this->productImageService->delete($product, $image);

        $this->assertDatabaseMissing('product_images', [
            'id' => $image->id,
        ]);

        $this->assertDatabaseMissing('product_images', [
            'product_id' => $product->id,
            'is_primary' => true,
        ]);

        Storage::disk('public')->assertMissing($image->path);
    }

    public function test_it_cannot_set_primary_image_belonging_to_another_product(): void
    {
        $firstProduct = $this->createProduct('LAPTOP-001');
        $secondProduct = $this->createProduct('LAPTOP-002');

        $image = $this->addImage($secondProduct);

        $this->expectException(ModelNotFoundException::class);

        $this->productImageService->setPrimary(
            $firstProduct,
            $image,
        );
    }

    public function test_it_cannot_delete_image_belonging_to_another_product(): void
    {
        $firstProduct = $this->createProduct('LAPTOP-001');
        $secondProduct = $this->createProduct('LAPTOP-002');

        $image = $this->addImage($secondProduct);

        $this->expectException(ModelNotFoundException::class);

        $this->productImageService->delete(
            $firstProduct,
            $image,
        );
    }
}
