<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * QuoteItem — child rows of a quote (modules/CRM/DocTypes/quote_item.json).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_quote_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->constrained('crm_quotes')->cascadeOnDelete();
            $table->unsignedInteger('idx')->default(1);

            $table->foreignId('product_id')->nullable()->index()->constrained('products')->nullOnDelete();
            $table->string('description');
            $table->double('qty')->default(1);
            $table->decimal('rate', 18, 4);
            $table->decimal('amount', 18, 4)->nullable();

            $table->timestamps();

            $table->index(['parent_id', 'idx']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_quote_items');
    }
};
