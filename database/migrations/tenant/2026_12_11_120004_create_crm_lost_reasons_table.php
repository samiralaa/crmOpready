<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * LostReason — generated from its DocType definition.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_lost_reasons', function (Blueprint $table): void {
            $table->id();
            $table->string('number')->unique();

            $table->string('reason')->unique();
            $table->text('description')->nullable();

            $table->foreignId('owner_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->jsonb('custom')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // GIN (JSON search) indexes exist on PostgreSQL only.
            if (Schema::getConnection()->getDriverName() === 'pgsql') {
                $table->index('custom', 'crm_lost_reasons_custom_gin', 'gin');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_lost_reasons');
    }
};
