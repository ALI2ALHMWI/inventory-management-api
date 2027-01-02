<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Helpers\CategoryHierarchyHelper;
use App\Modules\Catalog\Models\Category;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoryService
{
    private const MAX_AUTO_SLUG_ATTEMPTS = 5;

    public function create(array $data): Category
    {
        $slugWasGenerated = empty($data['slug']);

        for ($attempt = 1; $attempt <= self::MAX_AUTO_SLUG_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(function () use ($data, $slugWasGenerated) {
                    if (! empty($data['parent_id'])) {
                        app(CategoryHierarchyHelper::class)
                            ->lockAndEnsureActive(
                                categoryId: (int) $data['parent_id'],
                                errorField: 'parent_id',
                            );
                    }

                    $slug = $slugWasGenerated
                        ? $this->generateUniqueSlug($data['name'])
                        : Str::slug($data['slug']);

                    $this->ensureSlugIsAvailable($slug);

                    return Category::create([
                        'parent_id' => $data['parent_id'] ?? null,
                        'name' => $data['name'],
                        'slug' => $slug,
                        'is_active' => $data['is_active'] ?? true,
                    ]);
                }, attempts: 3);
            } catch (QueryException $exception) {
                if (! $this->isSlugUniqueConstraintViolation($exception)) {
                    throw $exception;
                }

                if ($slugWasGenerated && $attempt < self::MAX_AUTO_SLUG_ATTEMPTS) {
                    continue;
                }

                throw ValidationException::withMessages([
                    'slug' => $slugWasGenerated
                        ? 'Unable to generate a unique slug. Please try again.'
                        : 'The selected slug is already in use.',
                ]);
            }
        }

        throw ValidationException::withMessages([
            'slug' => 'Unable to generate a unique slug. Please try again.',
        ]);
    }

    public function update(Category $category, array $data): Category
    {
        return DB::transaction(function () use ($category, $data) {

            $lockedCategory = Category::withTrashed()
                ->lockForUpdate()
                ->findOrFail($category->id);

            if ($lockedCategory->trashed()) {
                throw ValidationException::withMessages([
                    'category' => 'Cannot update a deleted category.',
                ]);
            }
            $allowedFields = ['name', 'slug', 'is_active'];

            $hasUpdatableField = collect($allowedFields)
                ->contains(fn (string $field) => array_key_exists($field, $data));

            if (! $hasUpdatableField) {
                throw ValidationException::withMessages([
                    'category' => 'At least one updatable field must be provided.',
                ]);
            }

            if (array_key_exists('parent_id', $data)) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Parent category cannot be changed.',
                ]);
            }

            $attributes = [];

            if (array_key_exists('name', $data)) {
                $attributes['name'] = $data['name'];
            }

            if (array_key_exists('is_active', $data)) {
                $attributes['is_active'] = $data['is_active'];
            }

            if (array_key_exists('slug', $data)) {
                $slug = Str::slug($data['slug']);

                if ($slug === '') {
                    throw ValidationException::withMessages([
                        'slug' => 'The provided slug is invalid.',
                    ]);
                }

                $this->ensureSlugIsAvailable(
                    slug: $slug,
                    exceptId: $lockedCategory->id,
                );

                $attributes['slug'] = $slug;
            }

            $lockedCategory->fill($attributes);
            $lockedCategory->save();

            return $lockedCategory->refresh();
        }, attempts: 3);
    }

    public function delete(Category $category): void
    {
        DB::transaction(function () use ($category) {

            $lockedCategory = Category::withTrashed()
                ->lockForUpdate()
                ->findOrFail($category->id);

            if ($lockedCategory->trashed()) {
                throw ValidationException::withMessages([
                    'category' => 'Category has already been deleted.',
                ]);
            }

            $hasProducts = $lockedCategory->products()
                ->withTrashed()
                ->exists();

            if ($hasProducts) {
                throw ValidationException::withMessages([
                    'category' => 'Cannot delete a category that has products.',
                ]);
            }

            $hasChildren = $lockedCategory->children()
                ->withTrashed()
                ->exists();

            if ($hasChildren) {
                throw ValidationException::withMessages([
                    'category' => 'Cannot delete a category that has child categories.',
                ]);
            }

            $lockedCategory->delete();

        }, attempts: 3);
    }

    public function restore(Category $category): Category
    {
        return DB::transaction(function () use ($category) {

            $lockedCategory = Category::withTrashed()
                ->lockForUpdate()
                ->findOrFail($category->id);

            if (! $lockedCategory->trashed()) {
                throw ValidationException::withMessages([
                    'category' => 'Category is not deleted.',
                ]);
            }

            if ($lockedCategory->parent_id !== null) {
                app(CategoryHierarchyHelper::class)
                    ->lockAndEnsureActive(
                        categoryId: $lockedCategory->parent_id,
                        errorField: 'parent_id',
                    );
            }

            $lockedCategory->restore();

            return $lockedCategory->refresh();

        }, attempts: 3);
    }

    public function forceDelete(Category $category): void
    {
        DB::transaction(function () use ($category) {
            $lockedCategory = Category::withTrashed()
                ->lockForUpdate()
                ->findOrFail($category->id);

            if (! $lockedCategory->trashed()) {
                throw ValidationException::withMessages([
                    'category' => 'Only deleted categories can be permanently deleted.',
                ]);
            }

            $hasProducts = $lockedCategory->products()
                ->withTrashed()
                ->exists();

            if ($hasProducts) {
                throw ValidationException::withMessages([
                    'category' => 'Cannot permanently delete a category that has products.',
                ]);
            }

            $hasChildren = $lockedCategory->children()
                ->withTrashed()
                ->exists();

            if ($hasChildren) {
                throw ValidationException::withMessages([
                    'category' => 'Cannot permanently delete a category that has child categories.',
                ]);
            }

            $lockedCategory->forceDelete();
        }, attempts: 3);
    }

    private function isSlugUniqueConstraintViolation(QueryException $exception): bool
    {
        $errorInfo = $exception->errorInfo;

        $errorMessage = $errorInfo[2] ?? $exception->getMessage();

        return ($errorInfo[0] ?? null) === '23000'
            && (int) ($errorInfo[1] ?? 0) === 1062
            && str_contains($errorMessage, 'categories_slug_unique');
    }

    private function generateUniqueSlug(string $value): string
    {
        $baseSlug = Str::slug($value);

        if ($baseSlug === '') {
            throw ValidationException::withMessages([
                'name' => 'Unable to generate a slug from the provided name.',
            ]);
        }

        $baseSlug = Str::limit($baseSlug, 180, '');

        $slug = $baseSlug;
        $counter = 2;

        while (
            Category::withTrashed()
                ->where('slug', $slug)
                ->exists()
        ) {
            $suffix = "-{$counter}";

            $slug = Str::limit(
                $baseSlug,
                180 - strlen($suffix),
                ''
            ).$suffix;

            $counter++;
        }

        return $slug;
    }

    private function ensureSlugIsAvailable(
        string $slug,
        ?int $exceptId = null
    ): void {
        $query = Category::withTrashed()
            ->where('slug', $slug);

        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }

        if ($slug === '' || $query->exists()) {
            throw ValidationException::withMessages([
                'slug' => 'The selected slug is invalid or already in use.',
            ]);
        }
    }
}
