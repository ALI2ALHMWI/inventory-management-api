<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')
                ->constrained('categories')
                ->restrictOnDelete();

            $table->string('name', 180);
            $table->string('slug', 200)->unique();
            $table->string('sku', 100)->unique();
            $table->string('barcode', 64)->nullable()->unique();

            $table->string('brand', 100)->nullable();
            $table->text('description')->nullable();

            $table->decimal('price', 12, 2);
            $table->decimal('cost', 12, 2)->nullable();

            $table->string('status', 20)->default('draft');
            $table->boolean('is_featured')->default(false);

            $table->string('meta_title', 255)->nullable();
            $table->text('meta_description')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['category_id', 'status']);
            $table->index('status');
        });
        DB::statement("
    ALTER TABLE products
    ADD CONSTRAINT products_status_check
    CHECK (status IN ('draft', 'active', 'inactive'))
");

        DB::statement("
    ALTER TABLE products
    ADD CONSTRAINT products_price_check
    CHECK (
        price >= 0
        AND (status <> 'active' OR price > 0)
    )
");

        DB::statement('
    ALTER TABLE products
    ADD CONSTRAINT products_cost_check
    CHECK (cost IS NULL OR cost >= 0)
');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
