<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Helpers\CategoryHierarchyHelper;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductImage;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductService
{
    private const MAX_AUTO_SLUG_ATTEMPTS = 5;

    public function create(array $data): Product
    {
        $slugWasGenerated = ! isset($data['slug']);

        for ($attempt = 1; $attempt <= self::MAX_AUTO_SLUG_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(function () use ($data) {
                    $category = app(CategoryHierarchyHelper::class)
                        ->lockAndEnsureActive((int) $data['category_id']);

                    $status = $data['status'] ?? ProductStatus::Draft;

                    if (is_string($status)) {
                        $status = ProductStatus::tryFrom($status);
                    }

                    if (! $status instanceof ProductStatus) {
                        throw ValidationException::withMessages([
                            'status' => 'The selected product status is invalid.',
                        ]);
                    }

                    if ($data['price'] < 0) {
                        throw ValidationException::withMessages([
                            'price' => 'Product price cannot be negative.',
                        ]);
                    }

                    if (
                        $status === ProductStatus::Active
                        && $data['price'] <= 0
                    ) {
                        throw ValidationException::withMessages([
                            'price' => 'Active products must have a price greater than zero.',
                        ]);
                    }

                    if (
                        isset($data['cost'])
                        && $data['cost'] < 0
                    ) {
                        throw ValidationException::withMessages([
                            'cost' => 'Product cost cannot be negative.',
                        ]);
                    }

                    $slug = isset($data['slug'])
                        ? $this->normalizeSlug($data['slug'])
                        : $this->generateUniqueSlug($data['name']);

                    $this->ensureSlugIsAvailable($slug);
                    $this->ensureSkuIsAvailable($data['sku']);

                    $barcode = $data['barcode'] ?? null;

                    if ($barcode === '') {
                        $barcode = null;
                    }

                    if ($barcode !== null) {
                        $this->ensureBarcodeIsAvailable($barcode);
                    }

                    return Product::create([
                        'category_id' => $category->id,
                        'name' => $data['name'],
                        'slug' => $slug,
                        'sku' => $data['sku'],
                        'barcode' => $barcode,
                        'brand' => $data['brand'] ?? null,
                        'description' => $data['description'] ?? null,
                        'price' => $data['price'],
                        'cost' => $data['cost'] ?? null,
                        'status' => $status,
                        'is_featured' => $data['is_featured'] ?? false,
                        'meta_title' => $data['meta_title'] ?? null,
                        'meta_description' => $data['meta_description'] ?? null,
                    ]);
                }, attempts: 3);
            } catch (QueryException $exception) {
                $field = $this->getUniqueConstraintField($exception);

                if ($field === null) {
                    throw $exception;
                }

                if ($field === 'slug' && $slugWasGenerated) {
                    if ($attempt < self::MAX_AUTO_SLUG_ATTEMPTS) {
                        continue;
                    }

                    throw ValidationException::withMessages([
                        'slug' => 'Unable to generate a unique slug. Please try again.',
                    ]);
                }

                throw ValidationException::withMessages([
                    $field => "The selected {$field} is already in use.",
                ]);
            }
        }

        throw ValidationException::withMessages([
            'slug' => 'Unable to generate a unique slug. Please try again.',
        ]);
    }

    public function update(Product $product, array $data): Product
    {
        $allowedFields = [
            'category_id',
            'name',
            'slug',
            'sku',
            'barcode',
            'brand',
            'description',
            'price',
            'cost',
            'status',
            'is_featured',
            'meta_title',
            'meta_description',
        ];

        $attributes = array_intersect_key(
            $data,
            array_flip($allowedFields)
        );

        if ($attributes === []) {
            throw ValidationException::withMessages([
                'product' => 'At least one updatable field must be provided.',
            ]);
        }

        try {
            return DB::transaction(function () use ($product, $attributes) {
                $product = Product::query()
                    ->lockForUpdate()
                    ->findOrFail($product->id);

                if (array_key_exists('category_id', $attributes)) {
                    app(CategoryHierarchyHelper::class)
                        ->lockAndEnsureActive((int) $attributes['category_id']);
                }

                $status = array_key_exists('status', $attributes)
                    ? $attributes['status']
                    : $product->status;

                if (is_string($status)) {
                    $status = ProductStatus::tryFrom($status);
                }

                if (! $status instanceof ProductStatus) {
                    throw ValidationException::withMessages([
                        'status' => 'The selected product status is invalid.',
                    ]);
                }

                $price = array_key_exists('price', $attributes)
                    ? $attributes['price']
                    : $product->price;

                if ($price < 0) {
                    throw ValidationException::withMessages([
                        'price' => 'Product price cannot be negative.',
                    ]);
                }

                if (
                    $status === ProductStatus::Active
                    && $price <= 0
                ) {
                    throw ValidationException::withMessages([
                        'price' => 'Active products must have a price greater than zero.',
                    ]);
                }

                $cost = array_key_exists('cost', $attributes)
                    ? $attributes['cost']
                    : $product->cost;

                if ($cost !== null && $cost < 0) {
                    throw ValidationException::withMessages([
                        'cost' => 'Product cost cannot be negative.',
                    ]);
                }

                if (array_key_exists('slug', $attributes)) {
                    $slug = $this->normalizeSlug($attributes['slug']);

                    $this->ensureSlugIsAvailable(
                        $slug,
                        $product->id
                    );

                    $attributes['slug'] = $slug;
                }

                if (array_key_exists('sku', $attributes)) {
                    $this->ensureSkuIsAvailable(
                        $attributes['sku'],
                        $product->id
                    );
                }

                if (array_key_exists('barcode', $attributes)) {
                    if ($attributes['barcode'] === '') {
                        $attributes['barcode'] = null;
                    }

                    if ($attributes['barcode'] !== null) {
                        $this->ensureBarcodeIsAvailable(
                            $attributes['barcode'],
                            $product->id
                        );
                    }
                }

                if (array_key_exists('status', $attributes)) {
                    $attributes['status'] = $status;
                }

                $product->fill($attributes);
                $product->save();

                return $product->refresh();
            }, attempts: 3);
        } catch (QueryException $exception) {
            $field = $this->getUniqueConstraintField($exception);

            if ($field === null) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                $field => "The selected {$field} is already in use.",
            ]);
        }
    }

    public function delete(Product $product): void
    {
        DB::transaction(function () use ($product) {
            $product = Product::query()
                ->lockForUpdate()
                ->findOrFail($product->id);

            $product->delete();
        }, attempts: 3);
    }

    public function restore(Product $product): Product
    {
        return DB::transaction(function () use ($product) {
            $product = Product::withTrashed()
                ->lockForUpdate()
                ->findOrFail($product->id);

            if (! $product->trashed()) {
                throw ValidationException::withMessages([
                    'product' => 'The product is not deleted.',
                ]);
            }

            $product->restore();

            return $product->refresh();
        }, attempts: 3);
    }

    public function forceDelete(Product $product): void
    {
        $imagePaths = DB::transaction(function () use ($product) {
            $product = Product::withTrashed()
                ->lockForUpdate()
                ->findOrFail($product->id);

            $images = $product->images()
                ->lockForUpdate()
                ->get(['id', 'path']);

            $imagePaths = $images->pluck('path')
                ->unique()
                ->values();

            ProductImage::query()
                ->where('product_id', $product->id)
                ->delete();

            $product->forceDelete();

            return $imagePaths;
        }, attempts: 3);

        foreach ($imagePaths as $path) {
            try {
                if (! Storage::disk('public')->delete($path)) {
                    Log::warning('Failed to delete product image file.', [
                        'product_id' => $product->id,
                        'path' => $path,
                    ]);
                }
            } catch (Throwable $exception) {
                Log::error('An exception occurred while deleting a product image file.', [
                    'product_id' => $product->id,
                    'path' => $path,
                    'exception' => $exception,
                ]);
            }
        }
    }

    private function normalizeSlug(string $value): string
    {
        $slug = Str::slug($value);

        if ($slug === '') {
            throw ValidationException::withMessages([
                'slug' => 'The provided slug is invalid.',
            ]);
        }

        return $slug;
    }

    private function generateUniqueSlug(string $value): string
    {
        $baseSlug = Str::slug($value);

        if ($baseSlug === '') {
            throw ValidationException::withMessages([
                'name' => 'Unable to generate a slug from the provided name.',
            ]);
        }

        $baseSlug = Str::limit($baseSlug, 200, '');

        $slug = $baseSlug;
        $counter = 2;

        while (
            Product::withTrashed()
                ->where('slug', $slug)
                ->exists()
        ) {
            $suffix = "-{$counter}";

            $slug = Str::limit(
                $baseSlug,
                200 - strlen($suffix),
                ''
            ).$suffix;

            $counter++;
        }

        return $slug;
    }

    private function ensureSlugIsAvailable(
        string $slug,
        ?int $exceptProductId = null
    ): void {
        $query = Product::withTrashed()
            ->where('slug', $slug);

        if ($exceptProductId !== null) {
            $query->where('id', '!=', $exceptProductId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'slug' => 'The selected slug is already in use.',
            ]);
        }
    }

    private function ensureSkuIsAvailable(
        string $sku,
        ?int $exceptProductId = null
    ): void {
        $query = Product::withTrashed()
            ->where('sku', $sku);

        if ($exceptProductId !== null) {
            $query->where('id', '!=', $exceptProductId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'sku' => 'The selected SKU is already in use.',
            ]);
        }
    }

    private function ensureBarcodeIsAvailable(
        string $barcode,
        ?int $exceptProductId = null
    ): void {
        $query = Product::withTrashed()
            ->where('barcode', $barcode);

        if ($exceptProductId !== null) {
            $query->where('id', '!=', $exceptProductId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'barcode' => 'The selected barcode is already in use.',
            ]);
        }
    }

    private function getUniqueConstraintField(
        QueryException $exception
    ): ?string {
        $errorInfo = $exception->errorInfo;

        if (
            ($errorInfo[0] ?? null) !== '23000'
            || (int) ($errorInfo[1] ?? 0) !== 1062
        ) {
            return null;
        }

        $message = $exception->getMessage();

        $constraints = [
            'products_slug_unique' => 'slug',
            'products_sku_unique' => 'sku',
            'products_barcode_unique' => 'barcode',
        ];

        foreach ($constraints as $constraint => $field) {
            if (str_contains($message, $constraint)) {
                return $field;
            }
        }

        return null;
    }
}
