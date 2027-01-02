<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductImage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProductImageService
{
    private const DISK = 'public';

    public function add(
        Product $product,
        UploadedFile $file,
        ?string $altText = null,
        bool $makePrimary = false,
    ): ProductImage {
        $path = $file->store(
            "products/{$product->id}",
            self::DISK,
        );

        if (! $path) {
            throw new RuntimeException('Failed to store product image.');
        }

        try {
            return DB::transaction(function () use (
                $product,
                $path,
                $altText,
                $makePrimary,
            ): ProductImage {
                $lockedProduct = Product::query()
                    ->lockForUpdate()
                    ->findOrFail($product->id);

                $images = $lockedProduct->images()
                    ->lockForUpdate()
                    ->get();

                $isFirstImage = $images->isEmpty();
                $isPrimary = $isFirstImage || $makePrimary;

                if ($isPrimary) {
                    $lockedProduct->images()
                        ->where('is_primary', true)
                        ->update(['is_primary' => false]);
                }

                $sortOrder = $images->isEmpty()
                    ? 0
                    : $images->max('sort_order') + 1;

                return $lockedProduct->images()->create([
                    'path' => $path,
                    'alt_text' => $altText,
                    'sort_order' => $sortOrder,
                    'is_primary' => $isPrimary,
                ]);
            }, 3);
        } catch (Throwable $exception) {
            $this->deleteFileSafely($path);

            throw $exception;
        }
    }

    public function setPrimary(
        Product $product,
        ProductImage $image,
    ): ProductImage {
        return DB::transaction(function () use ($product, $image): ProductImage {
            $lockedProduct = Product::query()
                ->lockForUpdate()
                ->findOrFail($product->id);

            $selectedImage = $lockedProduct->images()
                ->lockForUpdate()
                ->findOrFail($image->id);

            if ($selectedImage->is_primary) {
                return $selectedImage;
            }

            $lockedProduct->images()
                ->where('is_primary', true)
                ->update(['is_primary' => false]);

            $selectedImage->is_primary = true;
            $selectedImage->save();

            return $selectedImage->refresh();
        }, 3);
    }

    /**
     * @param  array<int, int>  $orderedImageIds
     */
    public function reorder(
        Product $product,
        array $orderedImageIds,
    ): Collection {
        return DB::transaction(function () use (
            $product,
            $orderedImageIds,
        ): Collection {
            $lockedProduct = Product::query()
                ->lockForUpdate()
                ->findOrFail($product->id);

            $images = $lockedProduct->images()
                ->lockForUpdate()
                ->get();

            $orderedImageIds = array_values($orderedImageIds);

            if (
                count($orderedImageIds) !== $images->count()
                || count(array_unique($orderedImageIds)) !== count($orderedImageIds)
                || $images->pluck('id')->diff($orderedImageIds)->isNotEmpty()
            ) {
                throw new RuntimeException(
                    'The supplied image IDs must contain every product image exactly once.',
                );
            }

            $imagesById = $images->keyBy('id');

            foreach ($orderedImageIds as $sortOrder => $imageId) {
                $imagesById[$imageId]->update([
                    'sort_order' => $sortOrder,
                ]);
            }

            return $lockedProduct->images()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
        }, 3);
    }

    public function delete(
        Product $product,
        ProductImage $image,
    ): void {
        $path = DB::transaction(function () use ($product, $image): string {
            $lockedProduct = Product::query()
                ->lockForUpdate()
                ->findOrFail($product->id);

            $selectedImage = $lockedProduct->images()
                ->lockForUpdate()
                ->findOrFail($image->id);

            $path = $selectedImage->path;
            $wasPrimary = $selectedImage->is_primary;

            $selectedImage->delete();

            if ($wasPrimary) {
                $replacement = $lockedProduct->images()
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();

                if ($replacement) {
                    $replacement->is_primary = true;
                    $replacement->save();
                }
            }

            return $path;
        }, 3);

        $this->deleteFileSafely($path);
    }

    private function deleteFileSafely(string $path): void
    {
        try {
            $deleted = Storage::disk(self::DISK)->delete($path);

            if (! $deleted) {
                Log::warning('Failed to delete product image file.', [
                    'path' => $path,
                ]);
            }
        } catch (Throwable $exception) {
            Log::error('An error occurred while deleting product image file.', [
                'path' => $path,
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
