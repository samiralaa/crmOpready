<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product — generated from its DocType definition.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('number')->unique();

            $table->string('name');
            $table->string('code', 64)->nullable()->unique();
            $table->string('unit')->nullable()->default('unit')->index();
            $table->decimal('price', 18, 4)->nullable();
            $table->decimal('tax_rate', 7, 4)->nullable()->default(15);
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();

            $table->foreignId('owner_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->jsonb('custom')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // GIN (JSON search) indexes exist on PostgreSQL only.
            if (Schema::getConnection()->getDriverName() === 'pgsql') {
                $table->index('custom', 'products_custom_gin', 'gin');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
