<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->string('label', 50)->nullable();

            $table->string('recipient_name');
            $table->string('phone', 30);

            $table->char('country', 2);
            $table->string('city');
            $table->string('state')->nullable();

            $table->string('street');
            $table->string('building')->nullable();
            $table->string('apartment')->nullable();
            $table->string('postal_code', 20)->nullable();

            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            $table->boolean('is_default')->default(false);

            // Allows only one default address per user.
            $table->unsignedBigInteger('default_user_id')
                ->nullable()
                ->storedAs(
                    'CASE WHEN is_default = 1 THEN user_id ELSE NULL END'
                );

            $table->unique('default_user_id');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_addresses');
    }
};
