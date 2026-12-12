<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deal — generated from its DocType definition.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_deals', function (Blueprint $table): void {
            $table->id();
            $table->string('number')->unique();

            $table->string('title');
            $table->foreignId('organization_id')->nullable()->index()->constrained('organizations')->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->index()->constrained('contacts')->nullOnDelete();
            $table->string('stage')->default('new')->index();
            $table->decimal('amount', 18, 4)->nullable();
            $table->string('currency')->nullable()->default('SAR');
            $table->decimal('probability', 7, 4)->nullable();
            $table->date('expected_close')->nullable();
            $table->foreignId('lost_reason_id')->nullable()->index()->constrained('crm_lost_reasons')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->index()->constrained('crm_leads')->nullOnDelete();
            $table->text('notes')->nullable();

            $table->foreignId('owner_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->jsonb('custom')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // GIN (JSON search) indexes exist on PostgreSQL only.
            if (Schema::getConnection()->getDriverName() === 'pgsql') {
                $table->index('custom', 'crm_deals_custom_gin', 'gin');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_deals');
    }
};
