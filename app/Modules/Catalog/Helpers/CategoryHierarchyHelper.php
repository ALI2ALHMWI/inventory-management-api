<?php

namespace App\\Modules\\Catalog\\Helpers;

use App\\Modules\\Catalog\\Models\\Category;
use Illuminate\\Validation\\ValidationException;

class CategoryHierarchyHelper
{
    /**
     * Lock the selected category and all its ancestors,
     * then ensure that the entire hierarchy is active.
     *
     * Must be called inside a database transaction.
     */
    public function lockAndEnsureActive(
        int $categoryId,
        string $errorField = 'category_id',
    ): Category {
        $ancestorIds = [];
        $currentId = $categoryId;

        // parent_id is immutable after category creation.
        // We only need the IDs here; current status is checked after locking.
        while ($currentId !== null) {
            $category = Category::withTrashed()->findOrFail($currentId);

            $ancestorIds[] = $category->id;
            $currentId = $category->parent_id;
        }

        // Lock the complete chain in a consistent ID order to reduce deadlock risk.
        $lockedCategories = Category::withTrashed()
            ->whereKey($ancestorIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($ancestorIds as $ancestorId) {
            $ancestor = $lockedCategories->get($ancestorId);

            if (
                ! $ancestor
                || $ancestor->trashed()
                || ! $ancestor->is_active
            ) {
                throw ValidationException::withMessages([
                    $errorField => 'The selected category and all its ancestors must be active and not deleted.',
                ]);
            }
        }

        return $lockedCategories->get($categoryId);
    }
}
