<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contact — generated from its DocType definition.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table): void {
            $table->id();
            $table->string('number')->unique();

            $table->string('full_name');
            $table->string('job_title')->nullable();
            $table->foreignId('organization_id')->nullable()->index()->constrained('organizations')->nullOnDelete();
            $table->string('mobile', 32)->nullable();
            $table->string('whatsapp', 32)->nullable();
            $table->string('email')->nullable();
            $table->text('notes')->nullable();

            $table->foreignId('owner_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->jsonb('custom')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // GIN (JSON search) indexes exist on PostgreSQL only.
            if (Schema::getConnection()->getDriverName() === 'pgsql') {
                $table->index('custom', 'contacts_custom_gin', 'gin');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
