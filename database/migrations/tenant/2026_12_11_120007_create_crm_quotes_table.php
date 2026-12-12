<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quote — generated from its DocType definition.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_quotes', function (Blueprint $table): void {
            $table->id();
            $table->string('number')->unique();

            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->index()->constrained('contacts')->nullOnDelete();
            $table->foreignId('deal_id')->nullable()->index()->constrained('crm_deals')->nullOnDelete();
            $table->string('status')->default('draft')->index();
            $table->date('valid_until')->nullable();
            $table->string('currency')->nullable()->default('SAR');
            $table->decimal('discount_percent', 7, 4)->nullable()->default(0);
            $table->decimal('tax_rate', 7, 4)->nullable()->default(15);
            $table->decimal('subtotal', 18, 4)->nullable();
            $table->decimal('tax_amount', 18, 4)->nullable();
            $table->decimal('total', 18, 4)->nullable();
            $table->text('terms')->nullable();

            $table->foreignId('owner_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->jsonb('custom')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // GIN (JSON search) indexes exist on PostgreSQL only.
            if (Schema::getConnection()->getDriverName() === 'pgsql') {
                $table->index('custom', 'crm_quotes_custom_gin', 'gin');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_quotes');
    }
};
