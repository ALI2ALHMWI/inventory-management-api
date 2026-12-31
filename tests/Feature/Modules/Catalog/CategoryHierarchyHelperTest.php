<?php

namespace Tests\\Feature\\Modules\\Catalog;

use App\\Modules\\Catalog\\Helpers\\CategoryHierarchyHelper;
use App\\Modules\\Catalog\\Models\\Category;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\ValidationException;
use Tests\\TestCase;

class CategoryHierarchyHelperTest extends TestCase
{
    use RefreshDatabase;

    private CategoryHierarchyHelper $helper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->helper = app(CategoryHierarchyHelper::class);
    }

    public function test_it_accepts_a_category_when_all_ancestors_are_active(): void
    {
        $root = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $child = Category::create([
            'parent_id' => $root->id,
            'name' => 'Computers',
            'slug' => 'computers',
            'is_active' => true,
        ]);

        $category = Category::create([
            'parent_id' => $child->id,
            'name' => 'Laptops',
            'slug' => 'laptops',
            'is_active' => true,
        ]);

        $result = DB::transaction(
            fn () => $this->helper->lockAndEnsureActive($category->id)
        );

        $this->assertSame($category->id, $result->id);
    }

    public function test_it_rejects_a_category_with_an_inactive_ancestor(): void
    {
        $root = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => false,
        ]);

        $child = Category::create([
            'parent_id' => $root->id,
            'name' => 'Computers',
            'slug' => 'computers',
            'is_active' => true,
        ]);

        $category = Category::create([
            'parent_id' => $child->id,
            'name' => 'Laptops',
            'slug' => 'laptops',
            'is_active' => true,
        ]);

        $this->expectException(ValidationException::class);

        DB::transaction(
            fn () => $this->helper->lockAndEnsureActive($category->id)
        );
    }

    public function test_it_rejects_a_category_with_a_soft_deleted_ancestor(): void
    {
        $root = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $child = Category::create([
            'parent_id' => $root->id,
            'name' => 'Computers',
            'slug' => 'computers',
            'is_active' => true,
        ]);

        $category = Category::create([
            'parent_id' => $child->id,
            'name' => 'Laptops',
            'slug' => 'laptops',
            'is_active' => true,
        ]);

        $root->delete();

        $this->expectException(ValidationException::class);

        DB::transaction(
            fn () => $this->helper->lockAndEnsureActive($category->id)
        );
    }
}
